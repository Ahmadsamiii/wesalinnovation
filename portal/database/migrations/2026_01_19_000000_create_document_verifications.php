<?php

// نشر بلا إغلاق: جدول جديد لا يقرؤه الإصدار السابق.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // رمز التحقق الذي يحمله رمز QR في كل وثيقة تخرج من البوابة. لكل وثيقة رمز واحد لا يتغير.
        Schema::create('document_verifications', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 11)->unique();
            $table->string('kind', 20);
            $table->unsignedBigInteger('subject_id');
            $table->timestamps();

            $table->unique(['kind', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_verifications');
    }
};
