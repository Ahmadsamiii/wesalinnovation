<?php

// نشر بلا إغلاق: جداول جديدة لا يقرؤها الإصدار السابق، وفراغ بيانات الشركة فيها يعني ألا يُحسب أي موعد.

use App\Support\Duties\DutySeed;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // بيانات الشركة التي تُبنى عليها المواعيد. يدخلها مدير النظام، وتبدأ فارغة.
        Schema::create('duty_facts', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->string('value', 40)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->createRules();
        $this->createOccurrences();

        // القواعد الأولى من config/duty_rules.php. مواعيدها مقترحة وغير مراجعة، فلا يُرسل بها تذكير حتى يراجعها المختص.
        DutySeed::run();
    }

    private function createRules(): void
    {
        // قاعدة الالتزام: ما هو، ومن يتولاه، وكيف يُحسب موعده. القاعدة بيانات يعدّلها مدير النظام ويراجعها المختص.
        Schema::create('duty_rules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('kind', 12);
            $table->string('owner', 12);
            $table->string('frequency', 10);
            $table->string('name');
            $table->string('name_en');
            $table->string('authority');
            $table->string('authority_en');
            $table->json('steps');
            // month_day أو year_anchor أو event_days، وفارغ: لا قاعدة موعد بعد.
            $table->string('due_kind', 12)->nullable();
            $table->string('anchor', 40)->nullable();
            $table->unsignedTinyInteger('due_day')->nullable();
            $table->smallInteger('offset_months')->default(0);
            $table->smallInteger('offset_days')->default(0);
            $table->string('needs', 40)->nullable();
            $table->boolean('active')->default(true);
            $table->date('checked_on')->nullable();
            $table->date('reviewed_on')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });
    }

    private function createOccurrences(): void
    {
        Schema::create('duty_occurrences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('duty_rule_id')->constrained()->cascadeOnDelete();
            // الشهر أو السنة التي يخصها الموعد. فارغ في الحدث الذي يُسجَّل يدويًا.
            $table->string('period', 8)->nullable();
            $table->date('event_on')->nullable();
            $table->date('due_on')->nullable()->index();
            $table->json('steps_done')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->unique(['duty_rule_id', 'period']);
        });

        // الإثبات يُحفظ خارج مجلد الموقع كملفات المشاريع، ولا يُنزَّل إلا من مسار يتحقق من الصلاحية.
        Schema::create('duty_proofs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('duty_occurrence_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_name', 200);
            $table->string('path');
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at')->nullable();
        });

        // تذكير واحد لكل موعد وكل مرحلة: القيد الفريد هو ما يمنع تكراره.
        Schema::create('duty_reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('duty_occurrence_id')->constrained()->cascadeOnDelete();
            $table->string('stage', 8);
            $table->timestamp('created_at')->nullable();
            $table->unique(['duty_occurrence_id', 'stage']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duty_reminders');
        Schema::dropIfExists('duty_proofs');
        Schema::dropIfExists('duty_occurrences');
        Schema::dropIfExists('duty_rules');
        Schema::dropIfExists('duty_facts');
    }
};
