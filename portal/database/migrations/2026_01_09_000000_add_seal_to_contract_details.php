<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contract_details', function (Blueprint $table): void {
            $table->string('seal_path')->nullable()->after('auth_name');
        });
    }

    public function down(): void
    {
        Schema::table('contract_details', function (Blueprint $table): void {
            $table->dropColumn('seal_path');
        });
    }
};
