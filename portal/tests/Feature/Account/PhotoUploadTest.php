<?php

namespace Tests\Feature\Account;

use App\Mail\ProfilePhotoMail;
use App\Models\Notice;
use App\Models\ProfilePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class PhotoUploadTest extends PhotoTestCase
{
    public function test_an_upload_waits_for_approval_and_does_not_show_yet(): void
    {
        $this->upload($this->person, $this->png())->assertRedirect(route('account'))->assertSessionHas('notice');

        $photo = $this->pending($this->person);
        $this->assertNull($this->person->fresh()->photo);
        Storage::disk('local')->assertExists($photo->path);
        $this->signedIn($this->person)->get(route('account'))->assertOk()->assertSee(__('photos.state.pending'));
    }

    public function test_the_hidden_data_in_the_photo_is_removed_before_it_is_kept(): void
    {
        foreach ([$this->png(), $this->jpeg()] as $file) {
            $this->upload($this->person, $file);
            $photo = $this->pending($this->person);
            $this->assertStringNotContainsString(self::SECRET, Storage::disk('local')->get($photo->path));
            $photo->delete();
        }
    }

    public function test_the_hr_officer_gets_the_request_and_the_admin_only_when_there_is_no_officer(): void
    {
        $this->upload($this->person, $this->png());
        Mail::assertSent(ProfilePhotoMail::class, fn (ProfilePhotoMail $mail): bool => $mail->hasTo($this->admin->inbox()) && $mail->audience === 'staff');
        $this->assertSame(1, Notice::where('user_id', $this->admin->id)->count());

        Mail::fake();
        $officer = $this->hrOfficer();
        $this->pending($this->person)->delete();
        $this->upload($this->person, $this->png());
        Mail::assertSent(ProfilePhotoMail::class, fn (ProfilePhotoMail $mail): bool => $mail->hasTo($officer->inbox()));
        Mail::assertNotSent(ProfilePhotoMail::class, fn (ProfilePhotoMail $mail): bool => $mail->hasTo($this->admin->inbox()));
    }

    public function test_only_a_small_real_photo_of_an_allowed_type_is_accepted(): void
    {
        $this->upload($this->person, UploadedFile::fake()->createWithContent('face.jpg', 'not an image at all'))->assertSessionHasErrors('photo');
        $this->upload($this->person, UploadedFile::fake()->createWithContent('face.png', str_repeat('a', 3 * 1024 * 1024)))->assertSessionHasErrors('photo');
        $this->upload($this->person, $this->png(100))->assertSessionHasErrors('photo');
        $this->upload($this->person, UploadedFile::fake()->createWithContent('face.gif', "GIF89a\x90\x01\x90\x01\0\0\0;"))->assertSessionHasErrors('photo');

        $this->assertSame(0, ProfilePhoto::count());
    }

    public function test_a_truncated_image_is_refused(): void
    {
        $whole = $this->png();
        $bytes = substr((string) file_get_contents($whole->getRealPath()), 0, 60);

        $this->upload($this->person, UploadedFile::fake()->createWithContent('face.png', $bytes))->assertSessionHasErrors('photo');
        $this->assertSame(0, ProfilePhoto::count());
    }

    public function test_a_second_photo_cannot_be_sent_while_one_is_waiting(): void
    {
        $this->upload($this->person, $this->png());
        $this->upload($this->person, $this->png())->assertSessionHas('error');

        $this->assertSame(1, ProfilePhoto::count());
    }

    public function test_after_an_approved_photo_the_next_change_opens_after_six_months(): void
    {
        $this->approved($this->person, now()->subMonths(5)->toDateTimeString());
        $this->upload($this->person, $this->png())->assertSessionHas('error');
        $this->signedIn($this->person)->get(route('account'))->assertOk()->assertDontSee('name="photo"', false);

        $this->travel(2)->months();
        $this->upload($this->person, $this->png())->assertRedirect(route('account'));
        $this->assertSame(1, ProfilePhoto::where('status', 'pending')->count());
    }

    public function test_the_owner_can_withdraw_a_waiting_photo_and_send_another_at_once(): void
    {
        $this->upload($this->person, $this->png());
        $path = $this->pending($this->person)->path;

        $this->signedIn($this->person)->delete(route('account.photo.withdraw'))->assertRedirect(route('account'));
        Storage::disk('local')->assertMissing($path);
        $this->upload($this->person, $this->png())->assertRedirect(route('account'));
    }

    public function test_the_requirements_are_written_on_the_account_page_in_both_languages(): void
    {
        $page = $this->signedIn($this->person)->get(route('account'))->assertOk();
        $this->assertStringContainsString(e(__('photos.rules.items.0', [], 'ar')), $page->getContent());

        foreach (['ar', 'en'] as $locale) {
            foreach (__('photos.rules.items', [], $locale) as $rule) {
                $this->assertNotSame('', $rule);
            }
        }
    }

    public function test_the_file_is_served_only_to_its_owner_and_the_reviewers(): void
    {
        $this->upload($this->person, $this->png());
        $photo = $this->pending($this->person);
        $other = User::factory()->create();

        $this->signedIn($this->person)->get(route('account.photo.show', $photo))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->signedIn($this->admin)->get(route('account.photo.show', $photo))->assertOk();
        $this->signedIn($other)->get(route('account.photo.show', $photo))->assertNotFound();
    }
}
