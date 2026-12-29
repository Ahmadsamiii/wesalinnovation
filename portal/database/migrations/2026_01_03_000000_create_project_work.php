<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // الإجازات الرسمية تُستثنى من أيام العمل، ويشترك فيها نظام الحضور.
        Schema::create('holidays', function (Blueprint $table): void {
            $table->date('date')->primary();
            $table->string('name');
        });

        $this->extend();
        $this->records();
    }

    /** أعمدة المهل والدعوة على الجداول القائمة. */
    private function extend(): void
    {
        Schema::table('project_gates', function (Blueprint $table): void {
            // المرحلة التي تُقفلها النقطة، فلا تبدأ التي بعدها قبل اعتمادها.
            $table->unsignedSmallInteger('phase_position')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->date('due_on')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            // متى وصل المالكَ تنبيهُ الفتح، ومنه تبدأ المهلة. وما لم يصل لا يُعتمد ضمنًا.
            $table->timestamp('notified_at')->nullable();
            $table->json('notified_to')->nullable();
            $table->boolean('notice_pending')->default(false);
        });

        Schema::table('project_payments', function (Blueprint $table): void {
            $table->string('gate_code', 8)->nullable();
        });

        Schema::table('project_members', function (Blueprint $table): void {
            $table->foreignId('invited_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('stopped_by')->nullable()->constrained('users')->restrictOnDelete();
            // الاسم الذي كتبه الداعي، فلا تكشف الدعوة اسم صاحب حساب قائم.
            $table->string('invited_name', 100)->nullable();
        });

        Schema::table('offer_approvals', function (Blueprint $table): void {
            // «approved» أو «second» أو «company_email» أو «suspended_account».
            $table->string('outcome', 20)->default('approved');
            $table->timestamp('mail_claimed_at')->nullable();
            $table->timestamp('manager_notified_at')->nullable();
            $table->timestamp('failure_notified_at')->nullable();
        });
    }

    /** ملفات المشروع وتعليقاته. */
    private function records(): void
    {
        Schema::create('project_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_deliverable_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_need_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('category', 16);
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('original_name');
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at');
        });

        Schema::create('project_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_deliverable_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('project_task_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            // الداخلي لا يخرج إلى العميل أبدًا.
            $table->boolean('internal')->default(true);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comments');
        Schema::dropIfExists('project_files');

        Schema::table('offer_approvals', fn (Blueprint $table) => $table->dropColumn(
            ['outcome', 'mail_claimed_at', 'manager_notified_at', 'failure_notified_at'],
        ));

        Schema::table('project_members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('invited_by');
            $table->dropConstrainedForeignId('stopped_by');
            $table->dropColumn('invited_name');
        });

        Schema::table('project_payments', fn (Blueprint $table) => $table->dropColumn('gate_code'));
        Schema::table('project_gates', fn (Blueprint $table) => $table->dropColumn(
            ['phase_position', 'opened_at', 'due_on', 'decided_at', 'reminded_at', 'notified_at', 'notified_to', 'notice_pending'],
        ));
        Schema::dropIfExists('holidays');
    }
};
