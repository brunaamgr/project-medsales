<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Precificação (ADR 0021). Legado: as tabelas precificacao_* e os catálogos operacao_* que só ela usa.
 * Um registro por linha do legado, com o conteúdo cifrado: tem salário, custo e nome de paciente nas propostas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('precificacao_registros', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('tabela', 60);
            $table->string('chave', 80);
            $table->longText('dados');
            $table->timestamps();
            $table->unique(['tenant_id', 'tabela', 'chave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('precificacao_registros');
    }
};
