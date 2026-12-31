<?php

namespace Tests\Unit\Pdf;

use App\Support\Pdf\ContractPdf;
use App\Support\Pdf\UnsupportedText;
use Illuminate\Support\Facades\Exceptions;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ContractPdfTest extends TestCase
{
    #[DataProvider('locales')]
    public function test_every_object_is_where_the_table_says(string $locale): void
    {
        $pdf = ContractPdf::make(ContractFixture::document($locale));

        $this->assertStringStartsWith('%PDF-1.7', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        preg_match('/startxref\n(\d+)/', $pdf, $start);
        $table = substr($pdf, (int) $start[1]);
        $this->assertStringStartsWith('xref', $table);
        preg_match_all('/^(\d{10}) 00000 n $/m', $table, $offsets);
        $this->assertNotEmpty($offsets[1]);

        foreach ($offsets[1] as $i => $offset) {
            $this->assertStringStartsWith(($i + 1).' 0 obj', substr($pdf, (int) $offset, 12));
        }
    }

    public function test_arabic_text_can_be_found_with_its_marks(): void
    {
        $text = implode("\n", PdfReader::pages(ContractPdf::make(ContractFixture::document('ar'))));

        foreach (['عقد تطوير منصة رقمية', 'بيانات العقد', 'المادة', 'أُبرم', 'ويُسلَّم', 'تاريخ إصدار العقد', 'توقيع الطرفين'] as $phrase) {
            $this->assertStringContainsString(PdfReader::reversed($phrase), $text, $phrase);
        }

        $this->assertStringContainsString('client@example.sa', $text);
        $this->assertStringContainsString('+966 55 000 0000', $text);
        $this->assertStringNotContainsString('{{', $text);
    }

    public function test_english_text_is_written_in_order(): void
    {
        $text = implode("\n", PdfReader::pages(ContractPdf::make(ContractFixture::document('en'))));

        $this->assertStringContainsString('Article 12', $text);
        $this->assertStringContainsString('(MIT, Apache 2.0)', $text);
        $this->assertStringContainsString(PdfReader::reversed('جهة تجريبية'), $text);
    }

    public function test_the_watermark_is_drawn_last_on_every_page(): void
    {
        $document = ContractFixture::document('en');
        $pdf = ContractPdf::make($document, ['watermark' => 'Draft']);
        $pages = PdfReader::pages($pdf);
        $ends = preg_match_all('/\/M gs\n\/I\d+ Do\nQ\nQ\nEMC\n(?=\n|\z)/', PdfReader::streams($pdf));

        $this->assertSame(count($pages), $ends);
        $this->assertStringContainsString('/M <</BM /Multiply>>', $pdf);
        $this->assertSame(1, substr_count($pdf, '/Subtype /Form'));
        $this->assertStringNotContainsString('/M gs', PdfReader::streams(ContractPdf::make($document)));

        foreach ($pages as $i => $page) {
            $this->assertStringContainsString('Page '.($i + 1).' of '.count($pages), $page);
        }
    }

    public function test_the_table_head_repeats_and_a_heading_never_ends_a_page(): void
    {
        $pages = PdfReader::pages(ContractPdf::make(ContractFixture::document('en')));
        $scope = array_filter($pages, fn (string $page) => str_contains($page, 'Sample item'));

        $this->assertGreaterThan(3, count($scope));

        foreach ($scope as $page) {
            $this->assertMatchesRegularExpression('/^(Description|Details)$/m', $page);
        }

        foreach ($pages as $page) {
            $body = trim(strstr($page, 'Abha', true));
            $this->assertDoesNotMatchRegularExpression('/(Sample article number \d+|Phase \d+\n12,000|Outside the scope)$/', $body);
        }
    }

    public function test_signatures_and_seal_appear_only_when_both_signed(): void
    {
        $seal = tempnam(sys_get_temp_dir(), 'seal');
        file_put_contents($seal, PictureTest::png([1, 1, 8, 6], "\0abcd"));
        $signatures = ContractFixture::signatures('ar');
        $document = ContractFixture::document('ar', 1);

        $both = ContractPdf::make($document, ['signatures' => $signatures, 'seal' => $seal, 'number' => 'WI-C-2027-0001']);
        unset($signatures['company']['strokes']);
        $one = ContractPdf::make($document, ['signatures' => $signatures, 'seal' => $seal]);
        unlink($seal);

        $this->assertSame(1, substr_count($both, '/Width 1 /Height 1 /ColorSpace /DeviceRGB'));
        $this->assertStringNotContainsString('/Width 1 /Height 1', $one);
        $pen = '0.102 0.227 0.749 RG';
        $this->assertSame(2, substr_count(PdfReader::streams($both), $pen));
        $this->assertSame(1, substr_count(PdfReader::streams($one), $pen));
        $this->assertStringContainsString('WI-C-2027-0001', PdfReader::pages($both)[0]);
    }

    public function test_an_uploaded_signature_is_printed_in_place_of_a_drawing(): void
    {
        $signatures = ContractFixture::signatures('ar');
        $image = PictureTest::png([3, 1, 8, 6], "\0".str_repeat('abcd', 3));
        $signatures['client']['strokes'] = ['w' => 3, 'h' => 1, 'image' => base64_encode($image)];
        $pdf = ContractPdf::make(ContractFixture::document('ar', 1), ['signatures' => $signatures]);

        $this->assertSame(1, substr_count($pdf, '/Width 3 /Height 1 /ColorSpace /DeviceRGB'));
        $this->assertSame(1, substr_count(PdfReader::streams($pdf), '0.102 0.227 0.749 RG'));
    }

    public function test_each_party_has_a_named_place_for_the_signature_and_the_seal(): void
    {
        $seals = array_map(fn (array $size): string => $this->sealFile($size), [[1, 1], [2, 1]]);
        $signatures = ContractFixture::signatures('en');
        $options = ['signatures' => $signatures, 'seal' => $seals[0], 'client_seal' => $seals[1]];
        $both = ContractPdf::make(ContractFixture::document('en', 1), $options);
        unset($options['signatures']['company']['strokes']);
        $one = ContractPdf::make(ContractFixture::document('en', 1), $options);
        array_map(unlink(...), $seals);

        foreach ([$both, $one] as $pdf) {
            $text = implode("\n", PdfReader::pages($pdf));
            $this->assertSame([2, 2], [preg_match_all('/^Signature$/m', $text), preg_match_all('/^Seal$/m', $text)]);
        }

        $this->assertStringContainsString('/Width 1 /Height 1 /ColorSpace /DeviceRGB', $both);
        $this->assertStringContainsString('/Width 2 /Height 1 /ColorSpace /DeviceRGB', $both);
        $this->assertStringNotContainsString('/Height 1 /ColorSpace', $one);
    }

    /** @param array{int, int} $size */
    private function sealFile(array $size): string
    {
        $path = tempnam(sys_get_temp_dir(), 'seal');
        file_put_contents($path, PictureTest::png([...$size, 8, 6], str_repeat("\0".str_repeat('abcd', $size[0]), $size[1])));

        return $path;
    }

    public function test_a_broken_seal_does_not_stop_a_signed_contract(): void
    {
        Exceptions::fake();
        $options = ['signatures' => ContractFixture::signatures('en'), 'seal' => '/missing/seal.png'];

        $this->assertStringStartsWith('%PDF', ContractPdf::make(ContractFixture::document('en', 1), $options));
        Exceptions::assertReported(InvalidArgumentException::class);
    }

    /** @param array<string, mixed> $options */
    #[DataProvider('drafts_and_signed')]
    public function test_a_character_that_cannot_be_drawn_stops_the_contract(array $options): void
    {
        $document = ContractFixture::document('ar', 1);
        $document['parts'][0]['blocks'][0]['text'] .= ' 漢';

        $this->expectException(UnsupportedText::class);
        ContractPdf::make($document, $options);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function drafts_and_signed(): array
    {
        return ['draft' => [['watermark' => 'مسودة']], 'signed' => [['signatures' => ContractFixture::signatures('ar')]]];
    }

    public function test_symbols_and_eastern_digits_reach_the_file(): void
    {
        $document = ContractFixture::document('en', 1);
        $document['parts'][0]['blocks'] = [
            ['type' => 'text', 'text' => 'Uptime ≥ 99%, area ≤ 50 m², A → B, № ۰۱۲ and ٣٤٥٫٦'],
            ['type' => 'table', 'head' => ['A', 'B'], 'rows' => [['0', '✓'], ['Band', '1', 'third cell']], 'bands' => [1]],
        ];
        $text = PdfReader::pages(ContractPdf::make($document))[0];

        $this->assertStringContainsString('Uptime ≥ 99%, area ≤ 50 m², A → B, № 012 and 345.6', $text);
        $this->assertMatchesRegularExpression('/^0$/m', $text);
        $this->assertStringContainsString('✓', $text);
        $this->assertStringContainsString('third cell', $text);
    }

    public function test_the_same_contract_gives_the_same_file(): void
    {
        $document = ContractFixture::document('ar', 2);

        $this->assertSame(ContractPdf::make($document), ContractPdf::make($document));
    }

    public function test_an_almost_empty_document_still_prints(): void
    {
        $pdf = ContractPdf::make(['locale' => 'ar', 'parts' => [
            ['kind' => 'annex', 'number' => 1, 'title' => '', 'blocks' => [['type' => 'table', 'head' => [], 'rows' => [[], ['']]]]],
        ]]);

        $this->assertCount(2, PdfReader::pages($pdf));
    }

    #[TestWith(['ar'])]
    #[TestWith(['en'])]
    public function test_a_long_contract_is_quick_and_light(string $locale): void
    {
        $document = ContractFixture::document($locale, 24);
        $before = memory_get_usage();
        memory_reset_peak_usage();
        $started = hrtime(true);
        $pdf = ContractPdf::make($document, ['signatures' => ContractFixture::signatures($locale)]);

        $this->assertGreaterThanOrEqual(12, count(PdfReader::pages($pdf)));
        $this->assertLessThan(2, (hrtime(true) - $started) / 1e9);
        $this->assertLessThan(64 * 1024 * 1024, memory_get_peak_usage() - $before);
    }

    /** @return list<array{string}> */
    public static function locales(): array
    {
        return [['ar'], ['en']];
    }
}
