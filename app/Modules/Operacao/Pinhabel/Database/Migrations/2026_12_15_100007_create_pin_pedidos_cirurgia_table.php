<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB09 (ADR 0015): pedidos de cirurgia da Pinhabel (legado: pedidos_cirurgia), feitos pela
 * consultora no Painel cirúrgico e acompanhados no Painel Central. Código PC sequencial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_pedidos_cirurgia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->date('data_pedido')->nullable();
            $table->string('paciente');
            $table->string('convenio', 120)->nullable();
            $table->string('status', 60)->default('Aguardando aprovação');
            $table->string('consultora')->nullable();
            $table->text('observacoes')->nullable();
            // Histórico da paciente, só acrescentado pela tela.
            $table->text('historico')->nullable();
            // Finalizado pela consultora.
            $table->boolean('concluido')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data_pedido']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_pedidos_cirurgia');
    }
};
