<?php

namespace Tests\Feature\Contracts;

use App\Mail\ContractMail;
use App\Models\Contract;
use App\Models\ContractSignature;
use App\Models\User;
use App\Support\Contracts\SignatureImage;
use App\Support\Pdf\Picture;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Unit\Pdf\PictureTest;

/** التوقيع برفع صورته بدل رسمه. */
class SignatureImageTest extends ContractTestCase
{
    public function test_an_uploaded_signature_signs_for_both_parties(): void
    {
        $this->reach('client_sign');
        $this->upload($this->signer())->assertRedirect($this->to('code'));
        $this->get($this->to('code'))->assertOk()->assertSee('data:image/png;base64,'.self::picture(), false)->assertSee('خالد التجريبي');
        $this->post($this->to('code.confirm'), $this->boxes($this->sentCode()))->assertSessionHasNoErrors();
        $this->assertSame('ceo_sign', $this->contract()->step);

        $signature = ContractSignature::where('party', 'client')->sole();
        $this->assertSame(['w' => 60, 'h' => 20, 'image' => self::picture()], $signature->strokes);
        $this->assertStringNotContainsString(self::picture(), (string) $signature->getRawOriginal('strokes'));

        $this->on($this->ceo)->get($this->to('sign'))->assertOk()->assertSee('data:image/png;base64,'.self::picture(), false);
        $this->upload($this->ceo)->assertRedirect($this->to('code'));
        $this->post($this->to('code.confirm'), $this->boxes($this->sentCode()))->assertSessionHasNoErrors();

        $contract = $this->contract();
        $this->assertTrue($contract->isDone());
        $this->assertSame(2, substr_count(Storage::disk('local')->get($contract->signed_path), '/Width 60 /Height 20 /ColorSpace /DeviceRGB'));
    }

    public function test_a_picture_without_a_signature_is_refused(): void
    {
        $this->reach('client_sign');
        $bad = [
            'not a picture' => base64_encode('GIF89a'), 'not base64' => '***', 'empty' => self::picture(ink: 0), 'full' => self::picture(ink: 60),
            'too narrow' => self::picture(width: 20, ink: 5), 'too wide' => self::picture(width: 1200), 'too heavy' => str_repeat('A', 400_004),
            'no transparency' => base64_encode(PictureTest::png([60, 20, 8, 2], str_repeat("\0".str_repeat('rgb', 60), 20))),
        ];

        foreach ($bad as $case => $image) {
            $this->assertNull(SignatureImage::read($image), $case);
        }

        $this->upload($this->signer(), $bad['empty'])->assertSessionHasErrors(['image' => __('contracts.server.invalid.signature')]);
        $this->assertNull(session()->getOldInput('image'));
        $this->get($this->to('code'))->assertRedirect($this->to('sign'));
        $this->assertSame(0, ContractSignature::count());
    }

    public function test_an_ink_too_light_to_read_is_refused(): void
    {
        $this->reach('client_sign');
        $this->upload($this->signer(), self::picture(color: "\xff\xff\xff"))->assertSessionHasErrors('image');
        $this->assertNull(SignatureImage::read(self::picture(color: "\xe0\xe8\xff")));
        $this->assertSame(0, ContractSignature::count());
    }

    public function test_only_the_picture_is_kept_and_nothing_attached_to_it(): void
    {
        $png = base64_decode(self::picture());
        $text = "Comment\0GPS 24.7,46.6";
        $chunk = pack('N', strlen($text)).'tEXt'.$text.pack('N', crc32('tEXt'.$text));
        $kept = base64_decode(SignatureImage::read(base64_encode(substr($png, 0, 33).$chunk.substr($png, 33).'after the end'))['image']);

        $this->assertStringNotContainsString('GPS', $kept);
        $this->assertStringEndsWith('IEND'.pack('N', crc32('IEND')), $kept);
        $this->assertSame(Picture::planes($png), Picture::planes($kept));
    }

    public function test_the_signing_page_offers_both_ways(): void
    {
        $this->reach('client_sign');
        $this->on($this->signer())->get($this->to('sign'))->assertOk()
            ->assertSee('value="draw" checked', false)->assertSee('value="upload"', false)
            ->assertSee(__('contracts.ui.sign.upload'))->assertSee('type="file"', false);
    }

    public function test_the_ceo_is_addressed_by_gender_and_the_client_by_name(): void
    {
        $contract = $this->reach('ceo_sign');
        $expected = [
            'male' => 'تم توقيع العقد من قبل جهة تجريبية على عقد مشروع منصة تجريبية، ويلزم توقيعك كمدير تنفيذي ليصبح نافذًا.',
            'female' => 'تم توقيع العقد من قبل جهة تجريبية على عقد مشروع منصة تجريبية، ويلزم توقيعك كمديرة تنفيذية ليصبح نافذًا.',
        ];

        foreach ($expected as $gender => $line) {
            $this->ceo->update(['gender' => $gender]);
            $this->assertStringContainsString($line, $this->words($contract, 'ceo_sign'));
            $this->on($this->ceo)->get($this->to('sign'))->assertSee('تم توقيع العقد من قبل جهة تجريبية على عقد مشروع منصة تجريبية، ويلزم توقيعك '.($gender === 'male' ? 'كمدير تنفيذي' : 'كمديرة تنفيذية').' ليصبح نافذًا.');
        }

        $this->assertStringContainsString('وبتوقيعك كمديرة تنفيذية يصبح نافذًا.', $this->words($contract, 'r_ceo_sign'));
        app()->setLocale('en');
        $this->assertStringContainsString('Sample organisation has signed the contract for Sample platform. Your signature as CEO is needed', $this->words($contract, 'ceo_sign'));
        $contract->project->client->update(['name_en' => null]);
        $this->assertStringContainsString('The client has signed the contract for Sample platform.', $this->mail($contract->fresh(), 'ceo_sign'));
    }

    /** كلام الرسالة بلا وسومها، فالكلمات المهمة فيها بخط عريض. */
    private function words(Contract $contract, string $key): string
    {
        return html_entity_decode(strip_tags($this->mail($contract, $key)), ENT_QUOTES);
    }

    private function mail(Contract $contract, string $key): string
    {
        return (new ContractMail($contract, $key, 'https://example.sa'))->greet($this->ceo)->render();
    }

    private function upload(User $user, ?string $image = null): TestResponse
    {
        $contract = $this->contract();

        return $this->on($user)->post($this->to('sign.store'), [
            'step' => $contract->step, 'version' => $contract->shared_version_id, 'consent' => '1', 'image' => $image ?? self::picture(),
        ]);
    }

    /** صورة شفافة فيها خط من الحبر عرضه $ink بكسل في كل سطر. */
    private static function picture(int $width = 60, int $ink = 12, string $color = "\x1a\x3a\xbf"): string
    {
        $row = "\0".str_repeat($color."\xff", $ink).str_repeat("\0\0\0\0", $width - $ink);

        return base64_encode(PictureTest::png([$width, 20, 8, 6], str_repeat($row, 20)));
    }
}
