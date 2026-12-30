<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['project_id', 'project_deliverable_id', 'project_need_id', 'uploaded_by', 'category', 'version', 'original_name', 'path', 'size'])]
class ProjectFile extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** العقد الموقّع يظهر اسمه بلغة الصفحة، وما عداه باسمه الذي رُفع به. */
    public function displayName(): string
    {
        return $this->category === 'contract' && preg_match('/WI-C-\d{4}-\d{4}/', $this->original_name, $number) === 1
            // الوصلة غير المرئية تمنع انقسام رقم العقد على سطرين.
            ? __('contracts.server.text.signed_file', ['number' => str_replace('-', "\u{2060}-\u{2060}", $number[0])])
            : $this->original_name;
    }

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
