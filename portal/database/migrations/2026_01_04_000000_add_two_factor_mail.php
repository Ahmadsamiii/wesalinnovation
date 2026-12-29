<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** يختار صاحب الحساب البريد أو التطبيق أو كليهما. من أعدّ حسابه قبل هذا أعدّهما معًا. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('two_factor_mail')->default(true)->after('two_factor_primary');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('two_factor_mail');
        });
    }
};
