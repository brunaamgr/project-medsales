<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cópia do Acompanhamento (ADR 0013, card AC01): as tabelas que a tela Início lê, com os mesmos
 * campos das nutri_* do legado. O uuid virou ULID (texto) e o cliente_id virou tenant_id, que entra
 * nas FKs compostas como o cliente_id entrava. As colunas que apontam para tabelas de cards seguintes
 * (versao_id, tipo_id, consulta_id, plano_id) ganham a FK quando a tabela delas chegar.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Legado: nutri_pacientes (01, 27). E-mail, WhatsApp e nascimento cifrados; email_hash para achar e não repetir.
        Schema::create('ac_pacientes', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome');
            $table->text('email');
            $table->string('email_hash', 64);
            $table->text('whatsapp')->nullable();
            $table->text('nascimento')->nullable();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->boolean('arquivada')->default(false);
            $table->boolean('app_liberado')->default(true);
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'email_hash']);
        });

        // Legado: nutri_acompanhamentos (01, 06, 08, 09). Atendimento: consulta (um dia) ou acompanhamento (período).
        Schema::create('ac_acompanhamentos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->date('inicio');
            $table->date('fim');
            $table->string('status', 20)->default('ativo');
            $table->string('modalidade', 20)->default('acompanhamento');
            $table->ulid('tipo_id')->nullable();
            $table->ulid('tipo_atendimento_id')->nullable();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'id', 'paciente_id']);
            $table->index(['tenant_id', 'paciente_id']);
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_acompanhamentos_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
        });

        // Legado: nutri_tipos_acompanhamento e nutri_atendimento_tipos_acomp (09).
        Schema::create('ac_tipos_acompanhamento', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome');
            $table->boolean('arquivado')->default(false);
            $table->integer('ordem')->nullable();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('ac_atendimento_tipos_acomp', function (Blueprint $table) {
            $table->ulid('acompanhamento_id');
            $table->ulid('tipo_id');
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->primary(['acompanhamento_id', 'tipo_id']);
            $table->foreign(['tenant_id', 'acompanhamento_id', 'paciente_id'], 'ac_atendimento_tipos_acomp_acompanhamentos_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_acompanhamentos')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'tipo_id'], 'ac_atendimento_tipos_acomp_tipos_acompanhamento_fk')->references(['tenant_id', 'id'])->on('ac_tipos_acompanhamento');
        });

        // Legado: nutri_atend_formularios (09). Foto do formulário da paciente em cada atendimento.
        Schema::create('ac_atend_formularios', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('acompanhamento_id');
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('versao_id');
            $table->json('form');
            $table->date('desde');
            $table->date('ate')->nullable();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'id', 'paciente_id']);
            $table->foreign(['tenant_id', 'acompanhamento_id', 'paciente_id'], 'ac_atend_formularios_acompanhamentos_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_acompanhamentos')->cascadeOnDelete();
        });

        // Legado: nutri_plano_itens (09, 10, 19). Rotinas e abas do plano de um atendimento.
        Schema::create('ac_plano_itens', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('acompanhamento_id');
            $table->string('tipo', 10);
            $table->string('aba_id', 80)->nullable();
            $table->string('categoria', 20)->nullable();
            $table->text('titulo')->nullable();
            $table->text('detalhe')->nullable();
            $table->string('frequencia', 10);
            $table->unsignedTinyInteger('vezes_semana')->nullable();
            $table->time('horario')->nullable();
            $table->boolean('ativo')->default(true);
            $table->integer('ordem')->nullable();
            $table->string('duracao', 120)->default('Até o fim do programa');
            $table->ulid('plano_id')->nullable();
            $table->ulid('consulta_id')->nullable();
            $table->unique(['tenant_id', 'id', 'paciente_id']);
            $table->index(['tenant_id', 'acompanhamento_id']);
            $table->foreign(['tenant_id', 'acompanhamento_id', 'paciente_id'], 'ac_plano_itens_acompanhamentos_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_acompanhamentos')->cascadeOnDelete();
        });

        // Legado: nutri_plano_registros (09). Marcação de uma rotina num período.
        Schema::create('ac_plano_registros', function (Blueprint $table) {
            $table->ulid('item_id');
            $table->date('periodo');
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->boolean('feito');
            $table->timestamp('registrado_em')->useCurrent();
            $table->primary(['item_id', 'periodo']);
            $table->index(['tenant_id', 'registrado_em']);
            $table->foreign(['tenant_id', 'item_id', 'paciente_id'], 'ac_plano_registros_plano_itens_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_plano_itens')->cascadeOnDelete();
        });

        // Legado: nutri_respostas_abas (09, 25: vários registros no mesmo dia).
        Schema::create('ac_respostas_abas', function (Blueprint $table) {
            $table->ulid('atend_formulario_id');
            $table->string('aba_id', 80);
            $table->date('periodo');
            $table->unsignedSmallInteger('registro')->default(0);
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('versao_id');
            $table->json('respostas');
            $table->timestamp('enviada_em')->useCurrent();
            $table->primary(['atend_formulario_id', 'aba_id', 'periodo', 'registro']);
            $table->index(['tenant_id', 'enviada_em']);
            $table->foreign(['tenant_id', 'atend_formulario_id', 'paciente_id'], 'ac_respostas_abas_atend_formularios_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_atend_formularios')->cascadeOnDelete();
        });

        // Legado: nutri_exames (02). O arquivo fica em disco privado (AC06).
        Schema::create('ac_exames', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->text('arquivo_path');
            $table->string('tipo', 20)->default('laboratorial');
            $table->string('enviado_por', 10);
            $table->text('titulo')->nullable();
            $table->text('laboratorio')->nullable();
            $table->date('data_coleta')->nullable();
            $table->string('status', 12)->default('lendo');
            $table->text('erro_leitura')->nullable();
            $table->text('resumo_leitura')->nullable();
            $table->text('obs_gerais')->nullable();
            $table->timestamp('analisado_em')->nullable();
            $table->text('analisado_por')->nullable();
            $table->timestamp('visto_em')->nullable();
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'id', 'paciente_id']);
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_exames_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
        });

        // Legado: nutri_proximos_passos (01). consulta_id ganha FK com as consultas (AC05).
        Schema::create('ac_proximos_passos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('consulta_id')->nullable();
            $table->text('descricao');
            $table->date('prazo')->nullable();
            $table->string('tipo', 10)->nullable();
            $table->timestamp('concluido_em')->nullable();
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_proximos_passos_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
        });

        // Legado: nutri_mensagens (21). Só o que a clínica mudou; o padrão fica no código das telas.
        Schema::create('ac_mensagens', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('chave', 40);
            $table->boolean('ativo')->default(true);
            $table->string('titulo', 120)->nullable();
            $table->string('corpo', 1000)->nullable();
            $table->time('horario')->nullable();
            $table->timestamp('atualizado_em')->useCurrent();
            $table->text('atualizado_por')->nullable();
            $table->primary(['tenant_id', 'chave']);
        });

        // Legado: nutri_molde_tipos e nutri_molde_faixas (31). Marca d'água da agenda.
        Schema::create('ac_molde_tipos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 60);
            $table->string('cor', 7)->default('#9b514c');
            $table->integer('ordem')->default(0);
            $table->timestamp('atualizado_em')->useCurrent();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('ac_molde_faixas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('dia_semana');
            $table->string('hora_inicio', 5);
            $table->string('hora_fim', 5);
            $table->ulid('tipo_id');
            $table->timestamp('atualizado_em')->useCurrent();
            $table->foreign(['tenant_id', 'tipo_id'], 'ac_molde_faixas_molde_tipos_fk')->references(['tenant_id', 'id'])->on('ac_molde_tipos')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_molde_faixas');
        Schema::dropIfExists('ac_molde_tipos');
        Schema::dropIfExists('ac_mensagens');
        Schema::dropIfExists('ac_proximos_passos');
        Schema::dropIfExists('ac_exames');
        Schema::dropIfExists('ac_respostas_abas');
        Schema::dropIfExists('ac_plano_registros');
        Schema::dropIfExists('ac_plano_itens');
        Schema::dropIfExists('ac_atend_formularios');
        Schema::dropIfExists('ac_atendimento_tipos_acomp');
        Schema::dropIfExists('ac_tipos_acompanhamento');
        Schema::dropIfExists('ac_acompanhamentos');
        Schema::dropIfExists('ac_pacientes');
    }
};
