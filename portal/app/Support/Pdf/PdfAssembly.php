<?php

namespace App\Support\Pdf;

/** يجمع الصفحات والخطوط والفهرس وخصائص الملف في بنية PDF. */
class PdfAssembly
{
    private const POINTS = 72 / 25.4;

    public function __construct(private PdfFile $file, private Resources $resources, private Typesetter $type) {}

    /**
     * @param  list<Canvas>  $pages
     * @param  list<array{string, int, float}>  $outline
     * @param  array{title: string, author: string, locale: string}  $properties
     */
    public function build(array $pages, array $outline, array $properties): string
    {
        $text = $this->type->shaper()->text();
        $fonts = array_map(fn (Font $font) => $font->embed($this->file, $text), $this->type->fonts());
        $this->resources->write($fonts);
        $tree = $this->file->reserve();
        $size = sprintf('[0 0 %.2F %.2F]', Canvas::WIDTH * self::POINTS, Canvas::HEIGHT * self::POINTS);

        $ids = array_map(fn (Canvas $page) => $this->file->add(sprintf(
            '<</Type /Page /Parent %d 0 R /MediaBox %s /Resources %d 0 R /Contents %d 0 R>>',
            $tree, $size, $this->resources->id, $this->file->stream('', $page->output()),
        )), $pages);

        $kids = implode(' ', array_map(fn (int $id) => "{$id} 0 R", $ids));
        $this->file->set($tree, '<</Type /Pages /Count '.count($ids)." /Kids [{$kids}]>>");

        $catalog = $this->file->add(sprintf(
            '<</Type /Catalog /Pages %d 0 R /Outlines %d 0 R /Lang (%s) /ViewerPreferences <</DisplayDocTitle true>>>>',
            $tree, $this->outline($outline, $ids), $properties['locale'],
        ));
        $info = $this->file->add('<</Title '.PdfFile::text($properties['title']).' /Author '.PdfFile::text($properties['author']).'>>');

        return $this->file->output($catalog, $info);
    }

    /** فهرس جانبي بعناوين المواد والملاحق. */
    private function outline(array $entries, array $pages): int
    {
        $root = $this->file->reserve();
        $ids = array_map(fn () => $this->file->reserve(), $entries);

        foreach ($entries as $i => [$title, $page, $y]) {
            $this->file->set($ids[$i], sprintf('<</Title %s /Parent %d 0 R /Dest [%d 0 R /XYZ 0 %.2F null]%s%s>>',
                PdfFile::text($title), $root, $pages[$page], (Canvas::HEIGHT - $y + 4) * self::POINTS,
                isset($ids[$i - 1]) ? " /Prev {$ids[$i - 1]} 0 R" : '',
                isset($ids[$i + 1]) ? " /Next {$ids[$i + 1]} 0 R" : '',
            ));
        }

        $links = $ids === [] ? '' : sprintf(' /First %d 0 R /Last %d 0 R', $ids[0], end($ids));
        $this->file->set($root, '<</Type /Outlines /Count '.count($ids).$links.'>>');

        return $root;
    }
}
