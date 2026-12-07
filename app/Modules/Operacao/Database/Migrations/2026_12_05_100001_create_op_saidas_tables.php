<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MC05 (ADR 0012): saídas, despesas fixas e beneficiários da cópia da Operação
 * (legado: operacao_saidas, despesas_fixas, beneficiarios).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_despesas_fixas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            $table->decimal('valor_padrao', 12, 2)->nullable();
            $table->text('observacao')->nullable();
            $table->string('categoria')->nullable();
            $table->string('subcategoria')->nullable();
            $table->string('forma_pagamento', 80)->nullable();
            $table->string('recorrencia', 20)->default('mensal');
            $table->unsignedTinyInteger('dia_vencimento')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('op_saidas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20)->nullable();
            $table->date('data')->nullable();
            $table->string('descricao');
            $table->text('observacao')->nullable();
            $table->string('categoria')->nullable();
            $table->string('subcategoria')->nullable();
            $table->string('beneficiario')->nullable();
            $table->date('mes_competencia')->nullable();
            $table->date('data_vencimento')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('forma_pagamento', 80)->nullable();
            $table->unsignedSmallInteger('parcelas')->default(1);
            // Cartão: a 1ª parcela cai na fatura deste mês (senão, na do mês seguinte).
            $table->boolean('parcela1_este_mes')->default(false);
            $table->string('cartao', 80)->nullable();
            $table->date('data_compra')->nullable();
            $table->date('fatura_mes')->nullable();
            $table->string('status', 40)->nullable();
            $table->string('operador', 120)->nullable();
            $table->unsignedBigInteger('despesa_fixa_id')->nullable();
            $table->boolean('pendente_confirmacao')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'data']);
            $table->index(['tenant_id', 'despesa_fixa_id', 'data']);
            $table->foreign(['tenant_id', 'despesa_fixa_id'])->references(['tenant_id', 'id'])->on('op_despesas_fixas')->restrictOnDelete();
        });

        Schema::create('op_beneficiarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            $table->string('categoria_padrao')->nullable();
            $table->string('subcategoria_padrao')->nullable();
            $table->boolean('sem_padrao')->default(false);
            $table->timestamps();
            $table->index(['tenant_id', 'nome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_beneficiarios');
        Schema::dropIfExists('op_saidas');
        Schema::dropIfExists('op_despesas_fixas');
    }
};
