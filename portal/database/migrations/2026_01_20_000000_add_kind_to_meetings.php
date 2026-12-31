<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table): void {
            // «meeting» اجتماع العرض، و«kickoff» اجتماع انطلاق المشروع. لكل عرض موعد قائم من كل نوع.
            $table->string('kind', 10)->default('meeting')->after('offer');
            $table->dropUnique(['holder']);
            $table->unique(['holder', 'kind']);
            // مدعوون يحضرون الاجتماع (اسم وبريد لكل منهم)، ووقت إرسال كل من تذكيريه.
            $table->json('guests')->nullable()->after('contact_phone');
            $table->timestamp('remind_morning_at')->nullable();
            $table->timestamp('remind_hour_at')->nullable();
        });
    }

    public function down(): void
    {
        // اجتماعات الانطلاق تُحذف: لا يتسع لها فهرس الرمز الفريد القديم.
        DB::table('meetings')->where('kind', 'kickoff')->delete();

        Schema::table('meetings', function (Blueprint $table): void {
            $table->dropUnique(['holder', 'kind']);
            $table->unique('holder');
            $table->dropColumn(['kind', 'guests', 'remind_morning_at', 'remind_hour_at']);
        });
    }
};
