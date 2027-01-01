<?php

namespace Tests\Feature\Contracts;

use App\Enums\MemberRole;
use App\Models\ProjectFile;
use App\Support\Contracts\ClientSeal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Unit\Pdf\PdfReader;
use Tests\Unit\Pdf\PictureTest;

/** ختم الجهة الرقمي: من يرفعه، ومتى، وأين يظهر. الصور هنا مخترعة. */
class ClientSealTest extends ContractTestCase
{
    private function seal(string $color = 'abcd', string $name = 'seal.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, PictureTest::png([1, 1, 8, 6], "\0".$color));
    }

    private function path(): ?string
    {
        return $this->contract()->details?->seal_path;
    }

    public function test_the_owner_sends_the_seal_with_the_details(): void
    {
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertSee(__('contracts.ui.seal.step'))->assertDontSee('data:image/png', false);
        $this->post($this->to('details'), $this->details(['seal' => $this->seal()]))->assertSessionHasNoErrors();
        Storage::disk('local')->assertExists($this->path());
        $this->assertSame(['contract_details_sent', 'contract_seal_added'], $this->logged());
        $this->get($this->to('show'))->assertOk()->assertViewIs('contracts.details-sent')->assertSee('data:image/png', false)->assertSee(__('contracts.ui.seal.remove'));
    }

    public function test_removing_the_seal_in_the_form_keeps_what_was_typed(): void
    {
        $this->on($this->owner)->post($this->to('details'), ['intent' => 'save', 'step' => 'details', 'entity_name' => 'جهة أولى', 'seal' => $this->seal()])->assertSessionHasNoErrors();
        $old = $this->path();
        $this->post($this->to('details'), ['intent' => 'unseal', 'step' => 'details', 'entity_name' => 'جهة ثانية'])->assertSessionHas('notice', __('contracts.server.notice.seal_removed'));
        Storage::disk('local')->assertMissing($old);
        $this->assertSame([null, 'جهة ثانية', 'details'], [$this->path(), $this->contract()->details->entity_name, $this->contract()->step]);
    }

    public function test_the_seal_is_replaced_and_deleted_until_the_company_signs(): void
    {
        $this->reach('client_sign');
        $this->on($this->owner)->from($this->to('show'))->post($this->to('seal'), ['seal' => $this->seal()])->assertRedirect($this->to('show'))->assertSessionHas('notice');
        $first = $this->path();
        $this->reach('ceo_sign');
        $this->on($this->owner)->post($this->to('seal'), ['seal' => $this->seal('efgh')])->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($first)->assertExists($second = $this->path());
        $this->post($this->to('seal.remove'))->assertSessionHas('notice');
        Storage::disk('local')->assertMissing($second);
        $this->assertNull($this->path());
        $this->assertSame(['contract_seal_added', 'contract_seal_replaced', 'contract_seal_removed'], array_values(array_filter($this->logged(), fn (string $type): bool => str_contains($type, 'seal'))));
        $this->on($this->pm)->get($this->to('show'))->assertSee(__('contracts.server.log.seal_replaced'));

        $this->reach('done');
        $this->on($this->owner)->post($this->to('seal'), ['seal' => $this->seal()])->assertSessionHas('error', __('contracts.server.stale'));
        $this->assertNull($this->path());
        $this->assertCount(2, Storage::disk('local')->allFiles('contracts/'.$this->contract()->id));
        $this->get($this->to('show'))->assertDontSee(__('contracts.ui.seal.save'));
    }

    public function test_only_the_owner_changes_it_and_the_team_sees_it(): void
    {
        $viewer = $this->client('viewer@example.sa');
        $this->project->members()->create(['user_id' => $viewer->id, 'role' => MemberRole::Viewer, 'invited_by' => $this->owner->id]);
        $this->on($this->owner)->post($this->to('details'), $this->details(['seal' => $this->seal()]));
        $path = $this->path();

        foreach ([$this->pm, $this->lawyer, $this->ceo, $viewer] as $user) {
            $this->on($user)->post($this->to('seal'), ['seal' => $this->seal()])->assertForbidden();
            $this->on($user)->post($this->to('seal.remove'))->assertForbidden();
        }

        $this->on($this->client('stranger@example.sa'))->post($this->to('seal'), ['seal' => $this->seal()])->assertNotFound();
        $this->assertSame($path, $this->path());
        $this->on($this->pm)->get($this->to('show'))->assertSee('data:image/png', false)->assertDontSee(__('contracts.ui.seal.remove'));
        $this->on($viewer)->get($this->to('show'))->assertOk()->assertDontSee('data:image/png', false);
        $this->reach('client_sign');
        $this->on($this->signer())->get($this->to('sign'))->assertOk()->assertDontSee('data:image/png', false);
        $this->reach('ceo_sign');
        $this->on($this->ceo)->get($this->to('sign'))->assertOk()->assertSee('data:image/png', false);
    }

    public function test_an_owner_who_signs_can_add_it_on_the_signing_page(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['same_person' => '1']))->assertSessionHasNoErrors();
        $this->reach('client_sign');
        $this->on($this->owner)->withUnencryptedCookie('portal_locale', 'en')->get($this->to('sign'))->assertOk()->assertSee('Save the seal')->assertSee('Entity seal');
        $this->post($this->to('seal'), ['seal' => $this->seal()])->assertSessionHasNoErrors();
        $this->get($this->to('sign'))->assertOk()->assertSee('data:image/png', false)->assertSee('Delete the seal');
    }

    public function test_saving_after_a_download_returns_to_the_page_and_not_to_the_file(): void
    {
        $this->reach('client_sign');
        $this->on($this->owner)->get($this->to('show'))->assertOk();
        $this->get($this->to('pdf'))->assertDownload();
        $this->post($this->to('seal'), ['seal' => $this->seal()])->assertRedirect($this->to('show'))->assertSessionHas('notice');
    }

    public function test_the_ceo_does_not_sign_over_a_seal_changed_after_the_page_opened(): void
    {
        $this->reach('ceo_sign');
        $this->on($this->ceo)->get($this->to('sign'))->assertOk()->assertSee('name="seal"', false);
        $this->travel(2)->minutes();
        $this->drawn($this->ceo)->assertRedirect($this->to('code'));
        $code = $this->sentCode();
        ClientSeal::store($this->contract(), $this->owner, $this->seal());

        $this->post($this->to('code.confirm'), $this->boxes($code))->assertSessionHas('error', __('contracts.server.stale'));
        $this->assertSame('ceo_sign', $this->contract()->step);
        $data = ['step' => 'ceo_sign', 'version' => $this->contract()->shared_version_id, 'seal' => '', 'consent' => '1', 'strokes' => $this->strokes()];
        $this->post($this->to('sign.store'), $data)->assertSessionHas('error', __('contracts.server.stale'));
    }

    #[DataProvider('refused')]
    public function test_a_wrong_picture_is_refused(string $name, string $data): void
    {
        $this->reach('request');
        $file = UploadedFile::fake()->createWithContent($name, $data);
        $this->on($this->owner)->post($this->to('seal'), ['seal' => $file])->assertSessionHasErrors(['seal' => __('contracts.server.invalid.seal')]);
        $this->assertNull($this->path());
    }

    /** @return array<string, array{string, string}> */
    public static function refused(): array
    {
        return [
            'not a picture' => ['seal.png', '%PDF-1.7'],
            'wrong name' => ['seal.php', PictureTest::png([1, 1, 8, 6], "\0abcd")],
            'cut short' => ['seal.png', PictureTest::png([2, 2, 8, 6], "\0abcd")],
            'too large' => ['seal.png', PictureTest::png([5000, 5000, 8, 6], "\0abcd")],
        ];
    }

    public function test_the_signed_contract_carries_the_seal(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['seal' => $this->seal()]));
        $this->reach('done');
        $this->assertStringContainsString('/Width 1 /Height 1 /ColorSpace /DeviceRGB', $this->signedFile());
    }

    public function test_a_damaged_or_missing_seal_does_not_stop_the_signing(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['seal' => $this->seal()]));
        $this->reach('ceo_sign');
        Storage::disk('local')->delete($this->path());
        Log::spy();
        $this->sign($this->ceo);
        $this->assertSame('done', $this->contract()->step);
        $this->assertStringNotContainsString('/Width 1 /Height 1', $this->signedFile());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $text): bool => $text === 'Client seal is missing')->once();
    }

    private function signedFile(): string
    {
        $file = ProjectFile::where('category', 'contract')->sole();
        $this->assertNotSame([], PdfReader::pages($pdf = Storage::disk('local')->get($file->path)));

        return $pdf;
    }
}
