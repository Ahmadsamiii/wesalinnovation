<?php

// نشر بلا إغلاق: عمودان جديدان لا يقرؤهما الإصدار السابق.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_members', function (Blueprint $table): void {
            // مدة عقد مقدم الخدمة: يُفتح له المشروع بينهما. وممثل العميل لا مدة له.
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
        });
    }

    public function down(): void
    {
        // الإصدار السابق لا يعرف دور الفريق، ولا مدة له بعد حذف العمودين.
        DB::table('project_members')->where('role', 'team')->delete();
        Schema::table('project_members', function (Blueprint $table): void {
            $table->dropColumn(['starts_on', 'ends_on']);
        });
    }
};
