<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->contracts();
        $this->details();
        $this->versions();
        $this->notes();
        $this->templates();
        $this->signatures();
        $this->existing();
    }

    public function down(): void
    {
        Schema::table('contracts', fn (Blueprint $table) => $table->dropConstrainedForeignId('shared_version_id'));

        foreach (['contract_templates', 'contract_signatures', 'contract_notes', 'contract_versions', 'contract_details', 'contracts'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function contracts(): void
    {
        Schema::create('contracts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->unique()->constrained()->restrictOnDelete();
            $table->string('number', 24)->nullable()->unique();
            $table->string('step', 16)->default('details')->index();
            $table->timestamp('step_since')->nullable();
            $table->string('kind', 16)->nullable();
            $table->string('locale', 2)->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('request_note')->nullable();
            $table->foreignId('drafter_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('signatory_id')->nullable()->constrained('users')->restrictOnDelete();
            // دخل المشروع للتوقيع وحده، فيتوقف وصوله إن أُعيد العقد من التوقيع.
            $table->boolean('signatory_added')->default(false);
            $table->timestamp('effective_at')->nullable();
            $table->string('signed_path')->nullable();
            $table->char('signed_hash', 64)->nullable();
            // يبدأ العد من جديد مع كل خطوة.
            $table->unsignedSmallInteger('reminders_sent')->default(0);
            $table->date('reminded_on')->nullable();
            $table->timestamp('late_notified_at')->nullable();
            $table->timestamps();
        });
    }

    /** ما يرسله العميل عن جهته والمفوّض بالتوقيع. */
    private function details(): void
    {
        Schema::create('contract_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->unique()->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('draft');

            foreach (['entity_name' => 200, 'license' => 60, 'address' => 300, 'signatory_name' => 100, 'signatory_title' => 100,
                'signatory_email' => 255, 'signatory_phone' => 20, 'auth_type' => 16, 'auth_number' => 60] as $column => $length) {
                $table->string($column, $length)->nullable();
            }

            $table->date('auth_date')->nullable();
            // السند خارج مجلد الموقع باسم عشوائي، والاسم الأصلي للعرض وحده.
            $table->string('auth_path')->nullable();
            $table->string('auth_name')->nullable();
            $table->boolean('same_person')->default(false);
            $table->string('rep_name', 100)->nullable();
            $table->string('rep_email')->nullable();
            $table->string('rep_phone', 20)->nullable();
            $table->text('note')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    private function versions(): void
    {
        Schema::create('contract_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('number');
            $table->json('document');
            $table->json('values');
            // النصوص التي نُقلت إليها بيانات الجهة، كما كانت في الصيغة قبل تعبئتها.
            $table->json('slots')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['contract_id', 'number']);
        });

        Schema::table('contracts', function (Blueprint $table): void {
            $table->foreignId('shared_version_id')->nullable()->constrained('contract_versions')->restrictOnDelete();
        });
    }

    private function notes(): void
    {
        Schema::create('contract_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
            $table->foreignId('contract_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('author_role', 8);
            $table->string('kind', 8);
            $table->json('segments');
            $table->text('body');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('resolution', 8)->nullable();
            $table->timestamps();
        });
    }

    /** الصيغ المعدّلة والمضافة. */
    private function templates(): void
    {
        Schema::create('contract_templates', function (Blueprint $table): void {
            $table->id();
            // اسم الصيغة الأصلية إن كانت تعديلًا لها، ومعرّف جديد إن كانت مضافة.
            $table->string('slug', 40);
            $table->string('kind', 16);
            $table->string('locale', 2);
            $table->string('name');
            $table->json('document');
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['slug', 'locale']);
        });
    }

    private function signatures(): void
    {
        Schema::create('contract_signatures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contract_id')->constrained()->restrictOnDelete();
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
            $table->unique(['contract_id', 'party']);
        });
    }

    /** المشاريع التي تنتظر عقدها قبل هذا التحديث يبدأ مسارها الآن. */
    private function existing(): void
    {
        foreach (DB::table('projects')->where('status', 'awaiting_contract')->pluck('id') as $id) {
            DB::table('contracts')->insert([
                'project_id' => $id, 'step' => 'details', 'step_since' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
};
