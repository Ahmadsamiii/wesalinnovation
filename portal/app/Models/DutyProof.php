<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** ملف إثبات لموعد: إيصال أو إشعار أو نسخة مقدَّمة. يُحفظ خارج مجلد الموقع كملفات المشاريع. */
#[Fillable(['duty_occurrence_id', 'uploaded_by', 'original_name', 'path', 'size'])]
class DutyProof extends Model
{
    public const UPDATED_AT = null;

    /** امتداد الملف للعرض: PDF مثلًا. */
    public function kind(): string
    {
        return mb_strtoupper(mb_substr(pathinfo($this->original_name, PATHINFO_EXTENSION), 0, 4)) ?: '...';
    }

    public function sizeText(): string
    {
        [$unit, $by] = match (true) {
            $this->size >= 1048576 => ['mb', 1048576],
            $this->size >= 1024 => ['kb', 1024],
            default => ['b', 1],
        };

        return __('projects.files.size.'.$unit, ['n' => number_format($this->size / $by, $unit === 'mb' ? 1 : 0)]);
    }
}
