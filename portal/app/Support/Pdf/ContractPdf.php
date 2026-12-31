<?php

namespace App\Support\Pdf;

/** عقد بصيغة PDF من بيانات الوثيقة، بالعربية أو الإنجليزية. يعمل دون مكتبات خارجية. */
class ContractPdf
{
    /**
     * @param  array<string, mixed>  $document  بيانات الوثيقة كما تُحفظ في نسخة العقد.
     * @param  array{watermark?: ?string, number?: ?string, date?: ?string, signatures?: array<string, ?array>, seal?: ?string, mark?: array{url: string, number: string, date: string}}  $options
     */
    public static function make(array $document, array $options = []): string
    {
        $locale = ($document['locale'] ?? 'ar') === 'en' ? 'en' : 'ar';
        $file = new PdfFile;
        $resources = new Resources($file);
        $type = new Typesetter($locale === 'ar');
        $frame = new PageFrame($resources, $type, $locale, [
            'number' => $options['number'] ?? $document['number'] ?? null,
            'date' => $options['date'] ?? $document['date'] ?? null,
            'watermark' => $options['watermark'] ?? null,
        ]);

        $flow = new Flow($frame, $frame->column());
        $blocks = (new DocumentBlocks($locale, new Layout($type, $frame->column()->width)))->from($document, $options);
        $pages = $flow->lay($blocks);

        foreach ($pages as $i => $page) {
            $frame->close($page, $i + 1, count($pages));
        }

        return (new PdfAssembly($file, $resources, $type))->build($pages, $flow->outline(), [
            'title' => implode(': ', array_filter([$document['name'] ?? '', $document['project'] ?? ''])),
            'author' => config("company.{$locale}.name"),
            'locale' => $locale,
        ]);
    }
}
