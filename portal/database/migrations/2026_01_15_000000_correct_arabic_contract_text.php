<?php

// نشر بلا إغلاق: تصحيح نصوص محفوظة، ولا يتغير شكل الجداول.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * اسم من يمثل وصال، ورموز المهام في العقد العربي: «م 26» بدل «T26».
 * المسودة وحدها تُصحَّح. ما اعتُمد أو وُقّع أو كُتبت عليه ملاحظة يبقى كما قرأه أصحابه.
 */
return new class extends Migration
{
    private const OPEN = ['request', 'drafting', 'pm_review'];

    public function up(): void
    {
        DB::transaction(function (): void {
            // الأقفال كلها قبل القراءة: من يحفظ مسودة الآن يُنتظر، ثم يُصحَّح ما حفظه هو.
            $contracts = DB::table('contracts')->whereIn('step', self::OPEN)->where('locale', 'ar')->lockForUpdate()->pluck('id');
            $noted = DB::table('contract_notes')->whereIn('contract_id', $contracts)->lockForUpdate()->pluck('contract_id');
            $drafts = DB::table('contract_versions')->whereIn('contract_id', $contracts->diff($noted))->whereNull('shared_at')->lockForUpdate();

            foreach ($drafts->pluck('document', 'id') as $id => $document) {
                DB::table('contract_versions')->where('id', $id)->update(['document' => $this->corrected($document)]);
            }

            foreach (DB::table('contract_templates')->where('locale', 'ar')->lockForUpdate()->pluck('document', 'id') as $id => $document) {
                DB::table('contract_templates')->where('id', $id)->update(['document' => $this->corrected($document)]);
            }
        });
    }

    public function down(): void
    {
        // تصحيح لا يُرجع عنه.
    }

    private function corrected(string $json): string
    {
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        array_walk_recursive($document, function (mixed &$text): void {
            if (is_string($text)) {
                $text = str_replace('لمياء بن علي', 'لمياء بنت علي', $text);
                $text = preg_replace('/^T0*(\d{1,3})$/D', 'م $1', $text);
            }
        });

        return json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }
};
