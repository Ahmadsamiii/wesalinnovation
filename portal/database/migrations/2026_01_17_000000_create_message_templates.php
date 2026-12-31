<?php

// نشر بلا إغلاق: جداول جديدة لا يقرؤها الإصدار السابق، وفراغها يعني النصوص الأصلية.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // المنشور. يبقى السطر بعد استعادة الأصل ليبقى رقم نسخته، فلا يُنشر فوقه ما بُني على نسخة أقدم.
        Schema::create('message_texts', function (Blueprint $table): void {
            $table->id();
            $this->place($table);
            $table->json('content')->nullable();
            $table->unsignedInteger('version');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['channel', 'template', 'variant']);
        });

        // لكل مدير نظام مسودته.
        Schema::create('message_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $this->place($table);
            $table->json('content');
            $table->unsignedInteger('base_version');
            $table->timestamps();
            $table->unique(['user_id', 'channel', 'template', 'variant']);
        });

        $this->createLog();
    }

    private function createLog(): void
    {
        Schema::create('message_changes', function (Blueprint $table): void {
            $table->id();
            $this->place($table);
            $table->string('action', 16);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->unsignedInteger('version')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['channel', 'template']);
        });

        Schema::create('message_switches', function (Blueprint $table): void {
            $table->id();
            $table->string('channel', 16);
            // «*» لمفتاح القناة كلها.
            $table->string('template', 80);
            $table->boolean('is_on');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['channel', 'template']);
        });
    }

    private function place(Blueprint $table): void
    {
        $table->string('channel', 16);
        $table->string('template', 80);
        $table->string('variant', 8);
    }

    public function down(): void
    {
        foreach (['message_switches', 'message_changes', 'message_drafts', 'message_texts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
