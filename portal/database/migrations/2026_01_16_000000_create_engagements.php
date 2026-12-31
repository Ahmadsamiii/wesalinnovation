<?php

// نشر بلا إغلاق: جداول جديدة لا يقرؤها الإصدار السابق.

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** عقود مقدمي الخدمات: لكل مشروع ما يلزمه منها، ولا صلة لها بعقد العميل. */
return new class extends Migration
{
    public function up(): void
    {
        $this->engagements();
        $this->versions();
        $this->signatures();
        $this->notes();
    }

    public function down(): void
    {
        // الإصدار السابق لا يعرف هذا النوع من الحسابات، فتتعطل صفحاته حين يقرؤه.
        DB::table('users')->where('kind', 'provider')->update(['kind' => 'client', 'status' => 'suspended']);
        Schema::table('engagements', fn (Blueprint $table) => $table->dropConstrainedForeignId('current_version_id'));

        foreach (['engagement_notes', 'engagement_signatures', 'engagement_versions', 'engagements'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function engagements(): void
    {
        Schema::create('engagements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('number', 24)->nullable()->unique();
            $table->string('step', 16)->default('draft')->index();
            $table->timestamp('step_since')->nullable();
            $table->string('locale', 2)->default('ar');
            $table->string('party', 8)->default('person');

            // المسودة تُحفظ ناقصة، والإرسال وحده يشترط اكتمالها.
            foreach (['name' => 200, 'name_en' => 200, 'email' => 255, 'phone' => 20, 'service' => 120] as $column => $length) {
                $table->string($column, $length)->nullable();
            }

            $table->date('starts_on')->nullable();
            $table->unsignedSmallInteger('days')->nullable();
            $table->unsignedSmallInteger('support_months')->nullable();
            $table->date('launched_on')->nullable();
            $table->date('ends_on')->nullable()->index();
            $table->unsignedBigInteger('amount_halalas')->default(0);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            // حساب مقدم الخدمة، ويُربط حين يصل إليه العقد أول مرة.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            // كل حقول النموذج مشفّرة، ففيها رقم الهوية والعنوان.
            $table->longText('input');
            $table->string('proof_path')->nullable();
            $table->string('proof_name')->nullable();
            $this->outcome($table);
            $table->timestamps();
        });
    }

    /** نفاذ العقد ونهايته وعدّ التذكير. يبدأ العد من جديد مع كل خطوة. */
    private function outcome(Blueprint $table): void
    {
        $table->timestamp('effective_at')->nullable();
        $table->string('signed_path')->nullable();
        $table->char('signed_hash', 64)->nullable();
        $table->timestamp('ended_at')->nullable();
        $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->text('end_reason')->nullable();
        $table->text('cancelled_reason')->nullable();
        $table->unsignedSmallInteger('reminders_sent')->default(0);
        $table->date('reminded_on')->nullable();
        $table->timestamp('late_notified_at')->nullable();
    }

    private function versions(): void
    {
        Schema::create('engagement_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->longText('document');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['engagement_id', 'number']);
        });

        Schema::table('engagements', function (Blueprint $table): void {
            $table->foreignId('current_version_id')->nullable()->constrained('engagement_versions')->restrictOnDelete();
        });
    }

    private function signatures(): void
    {
        Schema::create('engagement_signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->restrictOnDelete();
            $table->foreignId('engagement_version_id')->constrained()->restrictOnDelete();
            $table->string('party', 8);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('name', 300);
            $table->string('title', 300);
            $table->string('entity', 300);
            $table->longText('strokes');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->char('document_hash', 64);
            $table->timestamp('signed_at');
            // التوقيع لنسخته وحدها: النسخة الجديدة تُوقَّع من جديد.
            $table->unique(['engagement_version_id', 'party']);
        });
    }

    private function notes(): void
    {
        Schema::create('engagement_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engagement_id')->constrained()->restrictOnDelete();
            $table->foreignId('engagement_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('role', 8);
            $table->string('kind', 8);
            $table->text('body');
            $table->timestamp('created_at')->nullable();
        });
    }
};
