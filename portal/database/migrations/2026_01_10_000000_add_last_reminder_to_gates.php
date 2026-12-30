<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** تذكير صباح آخر يوم في مهلة الرد، غير تذكير اليوم الذي قبله. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_gates', function (Blueprint $table) {
            $table->timestamp('last_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('project_gates', function (Blueprint $table) {
            $table->dropColumn('last_reminded_at');
        });
    }
};
