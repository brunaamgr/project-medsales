<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB05 (ADR 0015): vendas de produto (legado: vendas_produtos), vendas de protocolo
 * (legado: vendas_servicos) e estoque de produtos em modelo razão (legado: estoque_movimentos
 * e estoque_movimentos_log). Saldo = soma das entradas - soma das saídas por produto e numeração.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_vendas_produtos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->date('data')->nullable();
            $table->string('paciente')->nullable();
            $table->string('consultora')->nullable();
            $table->string('produto')->nullable();
            $table->string('numeracao', 60)->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('forma_pagamento')->nullable();
            $table->decimal('comissao', 12, 2)->default(0);
            // "Em aberto" = orçamento (não lança pagamento nem baixa estoque); "Fechado" = venda.
            $table->string('orcamento', 20)->default('Fechado');
            $table->string('status', 30)->default('Ativa');
            $table->string('nf_solicitada', 10)->nullable();
            $table->string('status_nf', 20)->nullable();
            $table->decimal('valor_nf', 12, 2)->nullable();
            $table->date('data_envio_nf')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data']);
            $table->index(['tenant_id', 'produto']);
        });

        Schema::create('pin_vendas_protocolos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->date('data')->nullable();
            $table->string('paciente')->nullable();
            $table->string('consultora')->nullable();
            // A tela chama de protocolo; o legado guarda em "servico".
            $table->string('servico')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('forma_pagamento')->nullable();
            $table->decimal('comissao', 12, 2)->default(0);
            $table->string('status', 30)->default('Ativa');
            $table->string('nf_solicitada', 10)->nullable();
            $table->string('status_nf', 20)->nullable();
            $table->decimal('valor_nf', 12, 2)->nullable();
            $table->date('data_envio_nf')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data']);
        });

        Schema::create('pin_estoque_movimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('chave', 20);
            $table->string('produto');
            $table->string('numeracao', 60)->default('');
            // Entrada (compra, estorno) ou Saida (venda).
            $table->string('tipo', 10);
            $table->unsignedInteger('quantidade');
            $table->date('data');
            // Compra, "Venda PR0001"...
            $table->string('origem', 120)->nullable();
            $table->text('observacao')->nullable();
            $table->string('operador')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'chave']);
            $table->index(['tenant_id', 'produto', 'numeracao']);
            $table->index(['tenant_id', 'tipo', 'data']);
        });

        // Uma linha por campo alterado numa compra (e a exclusão). Sem FK para o movimento:
        // o rastro fica mesmo depois que a compra é excluída.
        Schema::create('pin_estoque_movimentos_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('movimento_id');
            $table->string('campo', 40);
            $table->text('valor_antigo')->nullable();
            $table->text('valor_novo')->nullable();
            $table->string('operador')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'movimento_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_estoque_movimentos_log');
        Schema::dropIfExists('pin_estoque_movimentos');
        Schema::dropIfExists('pin_vendas_protocolos');
        Schema::dropIfExists('pin_vendas_produtos');
    }
};
