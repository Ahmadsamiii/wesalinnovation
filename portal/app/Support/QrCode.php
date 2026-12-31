<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;

class QrCode
{
    /** رمز QR بصيغة SVG يُرسم على خادمنا، فلا يخرج المفتاح إلى أي جهة. */
    public static function svg(string $text): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        return '<svg'.Str::after($writer->writeString($text), '<svg');
    }

    /**
     * مربعات الرمز بلا حافة بيضاء، صفًا صفًا: true للمربع الداكن. يُرسم في ملفات PDF بلا أي صورة.
     *
     * @return list<list<bool>>
     */
    public static function matrix(string $text): array
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M(), 'ISO-8859-1')->getMatrix();
        $rows = [];

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            $row = [];

            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                $row[] = $matrix->get($x, $y) === 1;
            }

            $rows[] = $row;
        }

        return $rows;
    }
}
