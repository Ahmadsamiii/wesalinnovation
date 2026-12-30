<?php

// نشر بلا إغلاق: عمود جديد لا يقرؤه الإصدار السابق.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // الجولات التعريفية التي ظهرت لصاحب الحساب.
            $table->json('tours')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('tours');
        });
    }
};
