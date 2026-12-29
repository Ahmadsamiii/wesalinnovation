<?php

namespace App\Support\Pdf;

/** بنية ملف PDF: كائنات مرقمة، ثم جدول مواضعها. لا يعرف شيئًا عن المحتوى. */
class PdfFile
{
    private const HEADER = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";

    /** @var array<int, string> */
    private array $objects = [];

    /** يحجز رقمًا لكائن يُكتب لاحقًا، لأن كائنات قبله تشير إليه. */
    public function reserve(): int
    {
        $this->objects[] = '';

        return count($this->objects);
    }

    public function set(int $id, string $body): void
    {
        $this->objects[$id - 1] = $body;
    }

    public function add(string $body): int
    {
        $id = $this->reserve();
        $this->set($id, $body);

        return $id;
    }

    public function stream(string $entries, string $data): int
    {
        return $this->rawStream(trim($entries.' /Filter /FlateDecode'), gzcompress($data, 6));
    }

    /** بيانات مضغوطة من قبل، ووصف ضغطها في $entries. */
    public function rawStream(string $entries, string $data): int
    {
        return $this->add("<<{$entries} /Length ".strlen($data).">>\nstream\n{$data}\nendstream");
    }

    /** نص في خصائص الملف بترميز UTF-16. */
    public static function text(string $value): string
    {
        return '<FEFF'.strtoupper(bin2hex(mb_convert_encoding($value, 'UTF-16BE', 'UTF-8'))).'>';
    }

    public function output(int $catalog, int $info): string
    {
        $body = self::HEADER;
        $table = "0000000000 65535 f \n";

        foreach ($this->objects as $i => $object) {
            $table .= sprintf("%010d 00000 n \n", strlen($body));
            $body .= ($i + 1)." 0 obj\n{$object}\nendobj\n";
        }

        $count = count($this->objects) + 1;
        $id = strtoupper(md5($body));

        return $body."xref\n0 {$count}\n{$table}trailer\n<</Size {$count} /Root {$catalog} 0 R /Info {$info} 0 R /ID [<{$id}> <{$id}>]>>\n"
            .'startxref'."\n".strlen($body)."\n%%EOF\n";
    }
}
