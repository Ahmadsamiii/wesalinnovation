<?php

namespace App\Support;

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
}
