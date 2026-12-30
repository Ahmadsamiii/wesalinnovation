<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 16);
            $table->text('title');
            $table->text('title_en');
            $table->text('place')->nullable();
            $table->text('place_en')->nullable();
            $table->string('action');
            $table->string('action_en');
            $table->string('path');
            // الحدث الذي قد تُعاد رسالته: يُكتب إشعاره مرة واحدة لكل شخص.
            $table->string('once', 80)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->nullable()->index();
            $table->unique(['user_id', 'once']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notices');
    }
};
