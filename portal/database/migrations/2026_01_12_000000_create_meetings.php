<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('manager_id')->constrained('users')->cascadeOnDelete();
            $table->string('offer', 20)->index();
            $table->string('organisation');
            $table->string('organisation_en')->nullable();
            $table->string('project');
            $table->string('project_en')->nullable();
            $table->string('contact_name', 100);
            $table->string('contact_email');
            $table->string('contact_phone', 20)->nullable();
            $table->string('locale', 5)->default('ar');
            $table->dateTime('starts_at');
            // للموعد القائم وحده: موعد واحد لكل عرض، واجتماع واحد للمدير في الساعة. يُفرغان عند الإلغاء.
            $table->string('holder', 20)->nullable()->unique();
            $table->string('slot', 40)->nullable()->unique();
            $table->dateTime('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['manager_id', 'starts_at']);
        });

        Schema::create('meeting_hours', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // تاريخ يوم بعينه، أو «all» للأوقات المعتادة في كل الأيام.
            $table->string('day', 10);
            // فارغ لليوم الذي يتبع الأوقات المعتادة، و«closed» ما أُغلق منه مع إلغاء موعد.
            $table->json('hours')->nullable();
            $table->json('closed')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_hours');
        Schema::dropIfExists('meetings');
    }
};
