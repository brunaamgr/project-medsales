<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cópia do Acompanhamento (ADR 0013, card AC02b): o que o Novo atendimento grava além do
 * atendimento, com os mesmos campos das nutri_* do legado. O uuid virou ULID e o cliente_id virou
 * tenant_id, que entra nas FKs compostas como o cliente_id entrava. As respostas da anamnese e as
 * anotações ficam como no ac_respostas_abas (JSON e texto); o convite guarda só o hash do token.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Legado: nutri_atend_anamnese (09). Foto da anamnese da doutora no atendimento e as respostas dela (só a equipe lê).
        Schema::create('ac_atend_anamnese', function (Blueprint $table) {
            $table->ulid('acompanhamento_id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('versao_id');
            $table->json('form');
            $table->json('respostas');
            $table->timestamp('atualizado_em')->nullable();
            $table->string('atualizado_por', 120)->nullable();
            $table->index(['tenant_id', 'paciente_id']);
            $table->foreign(['tenant_id', 'acompanhamento_id', 'paciente_id'], 'ac_atend_anamnese_acompanhamentos_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_acompanhamentos')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'versao_id'], 'ac_atend_anamnese_anamnese_versoes_fk')->references(['tenant_id', 'id'])->on('ac_anamnese_versoes');
        });

        // Legado: nutri_queixas (10, 23, 28). Só a equipe vê; a evolução por consulta chega no AC05.
        Schema::create('ac_queixas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->string('texto', 500);
            $table->boolean('ativa')->default(true);
            $table->timestamp('criada_em')->useCurrent();
            $table->string('medida', 12)->default('intensidade');
            $table->string('unidade', 20)->nullable();
            $table->decimal('inicial', 12, 3)->nullable();
            $table->date('inicial_em')->nullable();
            $table->unique(['tenant_id', 'id', 'paciente_id']);
            $table->index(['tenant_id', 'paciente_id']);
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_queixas_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
        });

        // Legado: nutri_anotacoes (10). Anotações clínicas privadas da ficha (a paciente nunca vê).
        Schema::create('ac_anotacoes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->text('texto');
            $table->timestamp('criada_em')->useCurrent();
            $table->string('autora', 120)->nullable();
            $table->index(['tenant_id', 'paciente_id']);
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_anotacoes_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
        });

        // Legado: nutri_agendamentos (10). Próximas consultas e tecnologias de um atendimento (a paciente vê no app).
        Schema::create('ac_agendamentos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('acompanhamento_id');
            $table->string('tipo', 12);
            $table->string('profissional', 120)->nullable();
            $table->string('descricao', 500)->nullable();
            $table->date('data_prevista')->nullable();
            $table->boolean('feito')->default(false);
            $table->integer('ordem')->nullable();
            $table->index(['tenant_id', 'acompanhamento_id']);
            $table->index(['tenant_id', 'paciente_id']);
            $table->foreign(['tenant_id', 'acompanhamento_id', 'paciente_id'], 'ac_agendamentos_acompanhamentos_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_acompanhamentos')->cascadeOnDelete();
        });

        // Legado: nutri_convites (01). Link de acesso da paciente (14 dias); a geração chega no AC04/AC07.
        Schema::create('ac_convites', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expira_em');
            $table->timestamp('usado_em')->nullable();
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['tenant_id', 'paciente_id']);
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_convites_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_convites');
        Schema::dropIfExists('ac_agendamentos');
        Schema::dropIfExists('ac_anotacoes');
        Schema::dropIfExists('ac_queixas');
        Schema::dropIfExists('ac_atend_anamnese');
    }
};
