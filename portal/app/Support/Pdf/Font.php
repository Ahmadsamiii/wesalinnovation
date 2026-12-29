<?php

namespace App\Support\Pdf;

/** وزن واحد من خط ثمانية: قياساته، وتضمينه في الملف بالرسوم المستعملة وحدها. */
class Font
{
    /** الصاعد والنازل كما يعرّفهما الخط، لكل 1000 وحدة. */
    public const ASCENT = 1000;

    public const DESCENT = 250;

    /** رسم فارغ يحل محل ما لم يُستعمل، فتبقى أرقام الرسوم كما هي. */
    private const EMPTY_GLYPH = "\x0e";

    /** التشكيل المرئي بلا نص، فنصه في رسم فارغ داخل الكلمة. بعض البرامج تكتب رقم الرسم إن تُرك بلا مقابل. */
    private const NO_TEXT = "\u{200B}";

    private array $data;

    /** @var array<int, true> */
    private array $used = [0 => true];

    public function __construct(public readonly int $weight)
    {
        $this->data = require resource_path("pdf/thmanyah-{$weight}.php");
    }

    public function width(int $glyph): int
    {
        return $this->data['widths'][$glyph];
    }

    public function use(int $glyph): void
    {
        $this->used[$glyph] = true;
    }

    /** @return list<array{string, bool, array}> */
    public function adjustments(): array
    {
        return array_map(fn (int $lookup) => $this->data['lookups'][$lookup], $this->data['adjust']);
    }

    /** @return array{int, int, int} */
    public function singleAdjustment(int $lookup, int $glyph): array
    {
        return $this->data['lookups'][$lookup][2][$glyph] ?? [0, 0, 0];
    }

    /**
     * إزاحة العلامة $mark حتى تقع نقطتها على نقطة $target.
     *
     * @return ?array{int, int}
     */
    public function anchor(string $kind, int $mark, int $target): ?array
    {
        $found = null;

        foreach ($this->data['attach'] as $lookup) {
            [$type, , $tables] = $this->data['lookups'][$lookup];

            foreach ($type === $kind ? $tables : [] as [$marks, $bases]) {
                [$class, $x, $y] = $marks[$mark] ?? [null, 0, 0];
                $anchor = $bases[$target][$class] ?? null;
                // الجدول اللاحق في الخط يغلب السابق.
                $found = $anchor === null ? $found : [$anchor[0] - $x, $anchor[1] - $y];
            }
        }

        return $found;
    }

    /** @param array<int, string> $text نص كل رسم. */
    public function embed(PdfFile $file, array $text): int
    {
        ksort($this->used);
        $name = 'WESALP+'.$this->data['name'];
        $program = $file->stream('/Subtype /CIDFontType0C', $this->program());
        $descriptor = $file->add(sprintf(
            '<</Type /FontDescriptor /FontName /%s /Flags 4 /FontBBox [%s] /ItalicAngle 0 /Ascent %d /Descent -%d /CapHeight %d /StemV %d /FontFile3 %d 0 R>>',
            $name, implode(' ', $this->data['bbox']), self::ASCENT, self::DESCENT, $this->data['capHeight'], $this->weight / 5, $program,
        ));
        $descendant = $file->add(sprintf(
            '<</Type /Font /Subtype /CIDFontType0 /BaseFont /%s /CIDSystemInfo <</Registry (Adobe) /Ordering (Identity) /Supplement 0>> /FontDescriptor %d 0 R /DW 0 /W [%s]>>',
            $name, $descriptor, $this->widthTable(),
        ));

        return $file->add(sprintf(
            '<</Type /Font /Subtype /Type0 /BaseFont /%s-Identity-H /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R>>',
            $name, $descendant, $file->stream('', $this->unicodeMap($text)),
        ));
    }

    private function widthTable(): string
    {
        return implode(' ', array_map(fn (int $glyph) => "{$glyph} [{$this->width($glyph)}]", array_keys($this->used)));
    }

    private function program(): string
    {
        $program = file_get_contents(resource_path("pdf/thmanyah-{$this->weight}.cff"));
        $start = $this->data['charstrings'];
        $count = unpack('n', $program, $start)[1];
        $offsets = array_values(unpack('N'.($count + 1), $program, $start + 3));
        $base = $start + 3 + 4 * ($count + 1) - 1;
        $index = $glyphs = '';
        $position = 1;

        foreach (array_slice($offsets, 0, $count) as $glyph => $offset) {
            $body = isset($this->used[$glyph]) ? substr($program, $base + $offset, $offsets[$glyph + 1] - $offset) : self::EMPTY_GLYPH;
            $index .= pack('N', $position);
            $position += strlen($body);
            $glyphs .= $body;
        }

        return substr($program, 0, $start).pack('nC', $count, 4).$index.pack('N', $position).$glyphs;
    }

    private function unicodeMap(array $text): string
    {
        $lines = [];

        foreach (array_keys($this->used) as $glyph) {
            $lines[] = sprintf('<%04X> <%s>', $glyph, strtoupper(bin2hex(mb_convert_encoding($text[$glyph] ?? self::NO_TEXT, 'UTF-16BE', 'UTF-8'))));
        }

        $blocks = array_map(
            fn (array $part) => count($part)." beginbfchar\n".implode("\n", $part)."\nendbfchar\n",
            array_chunk($lines, 100),
        );

        return "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n"
            ."/CIDSystemInfo <</Registry (Adobe) /Ordering (UCS) /Supplement 0>> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n"
            ."1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n".implode('', $blocks)
            ."endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
    }
}
