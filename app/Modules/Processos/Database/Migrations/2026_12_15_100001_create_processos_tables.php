<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Processos e Rotinas (ADR 0021). Legado: pops, rotinas, jornada e rotinas_checks.
 * O id do legado é um texto criado pela tela: aqui ele é o "codigo", único por cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('processos_pops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('codigo', 64);
            $table->string('titulo', 200);
            $table->string('categoria', 40);
            $table->text('resumo');
            $table->json('passos');
            $table->text('observacoes');
            $table->json('responsaveis');
            $table->string('status', 20);
            $table->string('criado_por', 150);
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('processos_rotinas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('codigo', 64);
            $table->string('pessoa', 150);
            $table->string('cargo', 150);
            $table->json('itens');
            $table->unique(['tenant_id', 'codigo']);
        });

        Schema::create('processos_jornada', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('codigo', 64);
            $table->unsignedInteger('ordem');
            $table->string('fase', 40);
            $table->string('titulo', 200);
            $table->string('responsavel', 200);
            $table->text('quando');
            $table->json('acoes');
            $table->text('observacoes');
            $table->json('ferramentas');
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'ordem']);
        });

        // Histórico: sobrevive à exclusão da rotina, por isso guarda o código e o nome, sem chave estrangeira.
        Schema::create('processos_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('rotina_codigo', 64);
            $table->string('pessoa', 150);
            $table->string('item_texto', 500);
            $table->char('item_hash', 64);
            $table->date('data');
            $table->foreignId('marcado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('feito_em')->useCurrent();
            // Um check por tarefa e por dia, mesmo com clique duplo ou duas pessoas ao mesmo tempo.
            $table->unique(['tenant_id', 'rotina_codigo', 'item_hash', 'data'], 'processos_checks_unico');
            $table->index(['tenant_id', 'data']);
        });
    }

    public function down(): void
    {
        foreach (['processos_checks', 'processos_jornada', 'processos_rotinas', 'processos_pops'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
