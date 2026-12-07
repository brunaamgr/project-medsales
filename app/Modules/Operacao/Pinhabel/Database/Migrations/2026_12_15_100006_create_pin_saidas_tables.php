<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB08 (ADR 0015): saídas do caixa da Pinhabel, como o lib/financeiro.mjs e o lib/despesas.mjs
 * do legado (legado: saidas, despesas_fixas, beneficiarios). A saída guarda o id da despesa fixa
 * que a gerou sem FK: remover o modelo mantém as saídas já lançadas, como no legado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_despesas_fixas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            $table->decimal('valor_padrao', 12, 2)->nullable();
            $table->text('observacao')->nullable();
            $table->string('categoria')->nullable();
            $table->string('subcategoria')->nullable();
            $table->string('forma_pagamento', 60)->nullable();
            // mensal, semanal, semestral ou anual.
            $table->string('recorrencia', 20)->default('mensal');
            // Dia do mês (1 a 31) ou, na semanal, dia da semana (0 = domingo).
            $table->unsignedTinyInteger('dia_vencimento')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->index(['tenant_id', 'ativo']);
        });

        Schema::create('pin_saidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('chave', 20);
            $table->date('data')->nullable();
            // Formato antigo do legado (descrição + subcategoria); o novo usa beneficiário e categoria.
            $table->string('descricao')->nullable();
            $table->string('categoria')->nullable();
            $table->string('subcategoria')->nullable();
            $table->string('beneficiario')->nullable();
            $table->text('observacao')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('forma_pagamento', 60)->nullable();
            $table->unsignedSmallInteger('parcelas')->default(1);
            $table->date('mes_competencia')->nullable();
            $table->date('data_vencimento')->nullable();
            $table->unsignedBigInteger('despesa_fixa_id')->nullable();
            $table->boolean('pendente_confirmacao')->default(false);
            $table->string('status', 20)->default('Ativa');
            $table->timestamps();
            $table->unique(['tenant_id', 'chave']);
            $table->index(['tenant_id', 'data']);
            $table->index(['tenant_id', 'despesa_fixa_id', 'data']);
        });

        Schema::create('pin_beneficiarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            // Nome em minúsculas: um beneficiário por nome, sem diferenciar maiúsculas (índice lower(nome) do legado).
            $table->string('nome_busca');
            $table->string('categoria_padrao')->nullable();
            $table->string('subcategoria_padrao')->nullable();
            // "Várias categorias": não grava padrão.
            $table->boolean('sem_padrao')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'nome_busca']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_beneficiarios');
        Schema::dropIfExists('pin_saidas');
        Schema::dropIfExists('pin_despesas_fixas');
    }
};
