<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Simulador de bonificação (ADR 0021). Legado: simulador_bonificacao_estado e simulador_bonificacao_backup. */
return new class extends Migration
{
    public function up(): void
    {
        // Um estado por cliente, cifrado (nomes, metas e valores da equipe). A revisão impede uma aba de apagar a outra.
        Schema::create('bonificacoes_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->longText('estado');
            $table->unsignedInteger('versao');
            $table->unsignedInteger('revisao');
            $table->timestamp('atualizado_em')->useCurrent();
        });

        Schema::create('bonificacoes_copias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->longText('estado');
            $table->unsignedInteger('versao');
            $table->string('motivo', 32);
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['tenant_id', 'criado_em']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bonificacoes_copias');
        Schema::dropIfExists('bonificacoes_estados');
    }
};
