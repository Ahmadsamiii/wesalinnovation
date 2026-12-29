<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->accounts();
        $this->plan();
        $this->outputs();
        $this->people();
    }

    /** نوع الحساب، والجهات، والمشاريع. */
    private function accounts(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // «staff» موظف وصال، و«client» خارجي لا يرى إلا مشاريعه.
            $table->string('kind', 8)->default('staff')->index();
            $table->string('phone', 20)->nullable();
            $table->string('gender', 8)->nullable()->change();
        });

        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('name_en')->nullable();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->restrictOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('offer_code', 20)->unique();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('status', 24)->default('awaiting_contract');
            $table->string('manager_name', 100);
            $table->string('manager_name_en', 100)->nullable();
            $table->string('manager_phone', 20);
            $table->unsignedBigInteger('total_halalas');
            $table->unsignedSmallInteger('duration_days');
            $table->date('kickoff_date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['project_events', 'offer_approvals', 'project_members', 'project_needs', 'project_payments',
            'project_deliverables', 'project_gates', 'project_tasks', 'project_phases', 'projects', 'clients'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'phone']);
        });
    }

    /** خطة المشروع: المراحل ومهامها ونقاط الاعتماد. */
    private function plan(): void
    {
        Schema::create('project_phases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('schedule', 100);
            $table->string('schedule_en', 100)->nullable();
            $table->unsignedBigInteger('amount_halalas');
            $table->unique(['project_id', 'position']);
        });

        Schema::create('project_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_phase_id')->constrained()->restrictOnDelete();
            $table->string('code', 8);
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->text('description');
            $table->text('description_en')->nullable();
            $table->unsignedBigInteger('amount_halalas');
            $table->string('status', 16)->default('todo');
            $table->timestamps();
            $table->unique(['project_id', 'code']);
        });

        Schema::create('project_gates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('code', 8);
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->unsignedSmallInteger('working_day');
            $table->string('criteria', 500);
            $table->string('criteria_en', 500)->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamps();
            $table->unique(['project_id', 'code']);
        });
    }

    /** المخرجات والدفعات والمطلوب من العميل. */
    private function outputs(): void
    {
        Schema::create('project_deliverables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('project_phase_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamps();
        });

        Schema::create('project_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('amount_halalas');
            $table->string('condition', 500);
            $table->string('condition_en', 500)->nullable();
            $table->string('status', 16)->default('not_due');
            $table->timestamps();
        });

        Schema::create('project_needs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });
    }

    /** أعضاء المشروع من خارج وصال، وطلبات الاعتماد الواردة، وسجل المشروع. */
    private function people(): void
    {
        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('role', 8);
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('offer_approvals', function (Blueprint $table): void {
            $table->id();
            $table->string('ref', 24)->unique();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('approver_name', 100);
            $table->string('approver_phone', 20);
            $table->string('approver_email');
            $table->unsignedBigInteger('total_halalas');
            $table->timestamp('approved_at');
            $table->string('document_url', 500)->nullable();
            $table->json('documents')->nullable();
            $table->timestamp('mail_sent_at')->nullable();
            $table->unsignedTinyInteger('mail_attempts')->default(0);
            $table->timestamps();
        });

        Schema::create('project_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('type', 40);
            $table->json('meta')->nullable();
            $table->timestamp('created_at');
        });
    }
};
