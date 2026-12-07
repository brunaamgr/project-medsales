<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // ADR 0017: vínculo de suporte da MedSales, criado pela plataforma e fora do alcance da clínica.
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->boolean('support')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn('support');
        });
    }
};
