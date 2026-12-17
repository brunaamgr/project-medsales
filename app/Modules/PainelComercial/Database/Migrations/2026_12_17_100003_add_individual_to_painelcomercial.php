<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Painel individual (GE4, ADR 0021): de quem é cada vendedora e o plano de desenvolvimento dela. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('painelcomercial_vendedoras', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('nome')->constrained()->nullOnDelete();
            $table->unique(['tenant_id', 'user_id']);
        });
        Schema::create('painelcomercial_pdis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendedora_id')->unique()->constrained('painelcomercial_vendedoras')->cascadeOnDelete();
            // Cifrado: é avaliação de uma pessoa da equipe.
            $table->longText('pontos');
            $table->unsignedInteger('revisao')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('painelcomercial_pdis');
        Schema::table('painelcomercial_vendedoras', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->dropUnique(['tenant_id', 'user_id']);
            $table->dropColumn('user_id');
        });
    }
};
