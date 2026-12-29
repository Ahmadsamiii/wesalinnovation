<?php

namespace App\Models\Concerns;

/** محتوى المشروع بلغة الصفحة: الإنجليزي إن وُجد، وإلا الأصل. */
trait Localized
{
    public function text(string $field): string
    {
        $english = app()->getLocale() === 'en' ? $this->getAttribute($field.'_en') : null;

        return (string) ($english ?: $this->getAttribute($field));
    }
}
