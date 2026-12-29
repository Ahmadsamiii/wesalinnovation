<?php

namespace Tests\Feature\Intake;

use App\Mail\OwnerApprovedMail;
use Illuminate\Mail\Attachment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class ApprovalDocumentTest extends IntakeTestCase
{
    private const URL = 'https://bina.wesalinnovation.sa/doc/1';

    public function test_the_owner_mail_carries_the_document_named_by_its_title_and_number(): void
    {
        Http::fake([self::URL => Http::response('%PDF-1.7 sample')]);
        $mail = $this->ownerMail();

        foreach (['ar' => 'وثيقة معلومات المشروع - AP-TEST0001.pdf', 'en' => 'Project information document - AP-TEST0001.pdf'] as $locale => $name) {
            app()->setLocale($locale);
            $expected = Attachment::fromData(fn () => '%PDF-1.7 sample', $name)->withMime('application/pdf');

            $this->assertCount(1, $mail->attachments());
            $this->assertTrue($mail->attachments()[0]->isEquivalent($expected), $locale);
        }
    }

    public function test_the_mail_still_goes_without_an_attachment_when_the_document_is_not_a_pdf(): void
    {
        // العنوان المحوَّل إليه يرد بملف صالح، فلا ينجح الاختبار إلا إن لم يُتبع التحويل.
        Http::fake([self::URL => Http::sequence()->push('<html>error</html>')->push('gone', 404)
            ->push('', 302, ['Location' => 'https://evil.example/x.pdf']),
            'https://evil.example/x.pdf' => Http::response('%PDF-1.7 other')]);
        $mail = $this->ownerMail();

        $this->assertSame([], $mail->attachments());
        $this->assertSame([], $mail->attachments());
        $this->assertSame([], $mail->attachments());
        $this->assertStringContainsString(self::URL, $mail->locale('ar')->render());
    }

    private function ownerMail(): OwnerApprovedMail
    {
        Mail::fake();
        $this->deliver($this->payload(['document_url' => self::URL]))->assertCreated();

        return Mail::sent(OwnerApprovedMail::class)->sole();
    }
}
