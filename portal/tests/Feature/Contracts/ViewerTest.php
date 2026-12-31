<?php

namespace Tests\Feature\Contracts;

use App\Http\Middleware\SecurityHeaders;
use ReflectionClassConstant;

/** معاينة العقد بصيغة PDF: الملف في إطار فيه أزرار المعاينة والحفظ والطباعة. */
class ViewerTest extends ContractTestCase
{
    public function test_the_read_page_shows_the_file_in_a_frame_with_three_buttons(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $page = $this->on($this->lawyer)->get($this->to('read'))->assertOk();
        $page->assertSee('id="contract-file"', false)->assertSee($this->to('file'), false)->assertSee('data-print', false);
        $page->assertSee(__('contracts.ui.pdf_open'))->assertSee(__('contracts.ui.pdf_save'))->assertSee(__('contracts.ui.pdf_print'));
        $page->assertSee('js/contract-pdf.js', false);
    }

    public function test_the_page_is_in_english_too(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $this->on($this->lawyer)->withUnencryptedCookie('portal_locale', 'en')->get($this->to('read'))->assertOk()->assertSee('Preview')->assertSee('Save')->assertSee('Print');
    }

    public function test_the_file_opens_in_the_page_and_the_download_stays_a_download(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $file = $this->on($this->lawyer)->get($this->to('file'))->assertOk();
        $this->assertStringContainsString('inline', (string) $file->headers->get('Content-Disposition'));
        $this->assertSame('application/pdf', $file->headers->get('Content-Type'));
        $this->assertSame('SAMEORIGIN', $file->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $file->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString("object-src 'none'", (string) $file->headers->get('Content-Security-Policy'));

        $download = $this->get($this->to('pdf'))->assertOk();
        $this->assertStringContainsString('attachment', (string) $download->headers->get('Content-Disposition'));
        $this->assertSame('DENY', $download->headers->get('X-Frame-Options'));
    }

    public function test_the_other_pages_still_refuse_to_be_framed(): void
    {
        $this->reach('drafting');
        $this->draft($this->lawyer);

        $page = $this->on($this->lawyer)->get($this->to('read'))->assertOk();
        $this->assertSame('DENY', $page->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("object-src 'none'", (string) $page->headers->get('Content-Security-Policy'));
    }

    public function test_the_signed_contract_opens_in_the_frame_too(): void
    {
        $this->reach('done');

        $file = $this->on($this->owner)->get($this->to('file'))->assertOk();
        $this->assertStringContainsString('inline', (string) $file->headers->get('Content-Disposition'));
    }

    /** الخادم يكتب الترويسات نفسها بعد البوابة، فلولا الاستثناء نفسه لمُنع الإطار بعد النشر. */
    public function test_the_server_file_frees_the_contract_file_for_the_frame_and_nothing_else(): void
    {
        $file = file_get_contents(public_path('.htaccess'));
        $policy = (new ReflectionClassConstant(SecurityHeaders::class, 'FILE'))->getValue();

        $this->assertStringContainsString('Content-Security-Policy "'.$policy.'" env=PORTAL_FILE', $file);
        $this->assertStringContainsString('X-Frame-Options "SAMEORIGIN" env=PORTAL_FILE', $file);
        $this->assertSame(1, preg_match('/THE_REQUEST} (\S+)\s+RewriteRule \^ - \[E=PORTAL_FILE:1]/', $file, $rule));
        $line = fn (string $path): string => 'GET '.$path.' HTTP/1.1';

        $this->assertMatchesRegularExpression('#'.$rule[1].'#', $line(parse_url(route('contract.file', 12), PHP_URL_PATH)));
        $this->assertMatchesRegularExpression('#'.$rule[1].'#', $line('/projects/12/contract/file?x=1'));
        $this->assertDoesNotMatchRegularExpression('#'.$rule[1].'#', $line('/projects/12/contract/pdf'));
        $this->assertDoesNotMatchRegularExpression('#'.$rule[1].'#', $line('/projects/12/contract/read'));
        $this->assertDoesNotMatchRegularExpression('#'.$rule[1].'#', 'GET /login?/projects/12/contract/file HTTP/1.1');
    }
}
