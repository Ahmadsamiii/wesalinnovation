<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_backups', function (Blueprint $table): void {
            $table->id();
            $table->string('system', 30);
            $table->string('role', 40);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['system', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_backups');
    }
};
