<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pré-anamnese copiada da Mychelle (ADR 0014, card PN01).
 * Legado: preconsulta_config, preconsulta_respostas e o bucket preconsulta-arquivos.
 * O uuid virou ULID e o cliente_id virou tenant_id.
 * Diferenças do legado:
 * - as perguntas ganham versões e cada resposta guarda a dela;
 * - CPF e respostas ficam cifrados, com índice cego do CPF;
 * - cada anexo tem uma linha, ligada à resposta só no envio.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Legado: preconsulta_config (uma linha por cliente, sobrescrita a cada "Salvar").
        Schema::create('op_preanamnese_versoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('numero');
            $table->json('dados');
            $table->foreignId('criado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'numero']);
        });

        // Legado: preconsulta_respostas (v2).
        Schema::create('op_preanamnese_respostas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 200);
            $table->string('nome_busca', 200);
            $table->text('cpf');
            $table->char('cpf_hash', 64);
            $table->longText('respostas');
            $table->unsignedInteger('versao')->nullable();
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'criado_em']);
            $table->index(['tenant_id', 'nome_busca']);
            $table->index(['tenant_id', 'cpf_hash']);
        });

        // Legado: objetos do bucket preconsulta-arquivos ({cliente}/{envio}/{categoria}/{nome}).
        Schema::create('op_preanamnese_arquivos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->char('envio', 26);
            $table->ulid('resposta_id')->nullable();
            $table->string('categoria', 80);
            $table->string('nome', 255);
            $table->string('tipo', 120);
            $table->unsignedBigInteger('tamanho');
            $table->string('caminho', 255);
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['tenant_id', 'envio']);
            $table->index(['tenant_id', 'resposta_id']);
            $table->index(['tenant_id', 'criado_em']);
            $table->foreign(['tenant_id', 'resposta_id'], 'op_preanamnese_arquivos_resposta_fk')->references(['tenant_id', 'id'])->on('op_preanamnese_respostas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_preanamnese_arquivos');
        Schema::dropIfExists('op_preanamnese_respostas');
        Schema::dropIfExists('op_preanamnese_versoes');
    }
};
