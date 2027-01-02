<?php

namespace Tests\Feature\Account;

use App\Mail\ProfilePhotoMail;
use App\Models\ProfilePhoto;
use App\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class PhotoReviewTest extends PhotoTestCase
{
    private function waiting(?User $owner = null): ProfilePhoto
    {
        $owner ??= $this->person;
        $this->upload($owner, $this->png());

        return $this->pending($owner);
    }

    public function test_approval_shows_the_photo_and_tells_its_owner(): void
    {
        $photo = $this->waiting();
        Mail::fake();

        $this->signedIn($this->admin)->post(route('admin.photos.approve', $photo))->assertSessionHas('notice');

        $this->assertSame($photo->id, $this->person->fresh()->photo->id);
        Mail::assertSent(ProfilePhotoMail::class, fn (ProfilePhotoMail $mail): bool => $mail->audience === 'owner' && $mail->event === 'approved' && $mail->hasTo($this->person->inbox()));
        // نسخة جديدة من الحساب، كما يقرؤه الطلب التالي في الواقع.
        $this->signedIn($this->person->fresh())->get(route('account'))->assertOk()->assertSee('/account/photo/'.$photo->id, false);
    }

    public function test_a_new_approved_photo_replaces_the_old_one_and_removes_its_file(): void
    {
        $old = $this->approved($this->person, now()->subMonths(7)->toDateTimeString());
        $photo = $this->waiting();

        $this->signedIn($this->admin)->post(route('admin.photos.approve', $photo));

        $this->assertSame($photo->id, $this->person->fresh()->photo->id);
        $this->assertNull(ProfilePhoto::find($old->id));
        Storage::disk('local')->assertMissing($old->path);
    }

    public function test_while_the_new_photo_waits_the_old_one_stays(): void
    {
        $old = $this->approved($this->person, now()->subMonths(7)->toDateTimeString());
        $this->waiting();

        $this->assertSame($old->id, $this->person->fresh()->photo->id);
    }

    public function test_rejection_needs_a_reason_and_it_does_not_count_toward_the_six_months(): void
    {
        $photo = $this->waiting();

        $this->signedIn($this->admin)->post(route('admin.photos.reject', $photo), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertTrue($photo->fresh()->isPending());

        Mail::fake();
        $this->signedIn($this->admin)->post(route('admin.photos.reject', $photo), ['reason' => 'الصورة غير واضحة'])->assertSessionHas('notice');
        Storage::disk('local')->assertMissing($photo->path);
        Mail::assertSent(ProfilePhotoMail::class, fn (ProfilePhotoMail $mail): bool => $mail->event === 'rejected' && $mail->hasTo($this->person->inbox()));
        $this->signedIn($this->person)->get(route('account'))->assertSee('الصورة غير واضحة');

        $this->upload($this->person, $this->png())->assertRedirect(route('account'));
    }

    public function test_only_the_hr_officer_and_the_admin_reach_the_review_screen(): void
    {
        $photo = $this->waiting();
        $officer = $this->hrOfficer();

        $this->signedIn($this->person)->get(route('admin.photos'))->assertNotFound();
        $this->signedIn($this->person)->post(route('admin.photos.approve', $photo))->assertNotFound();
        $this->signedIn($officer)->get(route('admin.photos'))->assertOk()->assertSee($this->person->name)->assertSee(__('photos.rules.items.0'));
        $this->signedIn($this->admin)->get(route('admin.photos'))->assertOk();
        $this->signedIn($officer)->post(route('admin.photos.approve', $photo))->assertSessionHas('notice');
    }

    public function test_nobody_approves_their_own_photo_unless_the_admin_is_the_only_one_left(): void
    {
        $officer = $this->hrOfficer();
        $mine = $this->waiting($officer);

        $this->signedIn($officer)->post(route('admin.photos.approve', $mine))->assertNotFound();
        $this->signedIn($this->admin)->post(route('admin.photos.approve', $mine))->assertSessionHas('notice');

        RoleAssignment::where('user_id', $officer->id)->delete();
        $alone = $this->waiting($this->admin);
        $this->signedIn($this->admin)->post(route('admin.photos.approve', $alone))->assertSessionHas('notice');
    }

    public function test_the_review_entry_is_in_the_side_menu_of_those_who_review(): void
    {
        $officer = $this->hrOfficer();

        $this->signedIn($officer)->get(route('home'))->assertSee(route('admin.photos', [], false), false);
        $this->signedIn($this->person)->get(route('home'))->assertDontSee(route('admin.photos', [], false), false);
    }

    public function test_the_approved_photo_replaces_the_letter_in_the_header(): void
    {
        $photo = $this->approved($this->person);

        $this->signedIn($this->person)->get(route('support.index'))->assertOk()->assertSee('/account/photo/'.$photo->id, false);
    }
}
