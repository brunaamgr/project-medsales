<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MC03 (ADR 0012): orçamentos e os pacotes que o fechamento cria, nos mesmos destinos do legado
 * (operacao_orcamentos, operacao_fechamentos, vendas_servicos, fechamento_cirurgia).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_orcamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo_servico', 20);
            $table->string('paciente_codigo', 20)->nullable();
            $table->string('paciente')->nullable();
            $table->string('categoria', 40)->nullable();
            $table->string('tipo')->nullable();
            $table->decimal('tempo_meses', 6, 1)->nullable();
            $table->date('data')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('status', 40)->nullable();
            $table->string('operador', 120)->nullable();
            $table->text('observacao')->nullable();
            $table->unsignedSmallInteger('sessoes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo_servico']);
            $table->index(['tenant_id', 'status', 'data']);
        });

        // Acompanhamento e Procedimento.
        Schema::create('op_fechamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('categoria', 40)->nullable();
            $table->string('tipo')->nullable();
            $table->string('paciente')->nullable();
            $table->string('paciente_codigo', 20)->nullable();
            $table->decimal('tempo_meses', 6, 1)->nullable();
            $table->date('data_fechamento')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('status', 40)->nullable();
            $table->string('operador', 120)->nullable();
            $table->text('observacao')->nullable();
            $table->string('forma_pagamento', 80)->nullable();
            $table->json('entregaveis')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'categoria', 'data_fechamento']);
        });

        // Protocolo (no legado, vendas_servicos: "data" e "servico" no lugar de data_fechamento e tipo).
        Schema::create('op_vendas_servicos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->date('data')->nullable();
            $table->string('paciente')->nullable();
            $table->string('paciente_codigo', 20)->nullable();
            $table->string('consultora', 120)->nullable();
            $table->string('servico')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('forma_pagamento', 80)->nullable();
            $table->decimal('comissao', 12, 2)->nullable();
            $table->decimal('comissao_percentual', 6, 2)->nullable();
            $table->decimal('comissao_valor', 12, 2)->nullable();
            $table->string('status', 40)->nullable();
            $table->decimal('tempo_meses', 6, 1)->nullable();
            $table->string('operador', 120)->nullable();
            $table->text('observacao')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data']);
        });

        Schema::create('op_fechamentos_cirurgia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('paciente')->nullable();
            $table->string('paciente_codigo', 20)->nullable();
            $table->string('consultora', 120)->nullable();
            $table->string('tipo')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->date('data_fechamento')->nullable();
            $table->string('data_cirurgia', 40)->nullable();
            $table->string('status', 40)->nullable();
            $table->string('operador', 120)->nullable();
            $table->text('observacao')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data_fechamento']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_fechamentos_cirurgia');
        Schema::dropIfExists('op_vendas_servicos');
        Schema::dropIfExists('op_fechamentos');
        Schema::dropIfExists('op_orcamentos');
    }
};
