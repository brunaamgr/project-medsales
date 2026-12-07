<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MC02 (ADR 0012): pacientes, consultas e entradas da cópia da Operação, com as colunas do legado
 * (cadastro_pacientes, consultas e operacao_entradas) e tenant_id no lugar do cliente_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_pacientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('nome');
            // Nome sem acento e em minúsculas: acha a mesma paciente escrita de outro jeito.
            $table->string('nome_busca');
            // Dados pessoais criptografados; o CPF tem índice cego para não repetir.
            $table->text('email')->nullable();
            $table->text('nascimento')->nullable();
            $table->string('genero', 40)->nullable();
            $table->text('celular')->nullable();
            $table->text('cpf')->nullable();
            $table->string('cpf_hash', 64)->nullable();
            $table->text('rg')->nullable();
            $table->text('cep')->nullable();
            $table->text('endereco')->nullable();
            $table->text('numero')->nullable();
            $table->text('complemento')->nullable();
            $table->text('bairro')->nullable();
            $table->string('cidade_uf', 120)->nullable();
            $table->string('convenio', 120)->nullable();
            $table->string('quark_id', 60)->nullable();
            $table->string('quark_status', 60)->nullable();
            $table->boolean('cadastro_finalizado')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'nome_busca']);
            $table->index(['tenant_id', 'cpf_hash']);
        });

        Schema::create('op_consultas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('paciente')->nullable();
            $table->string('paciente_codigo', 20)->nullable();
            $table->date('data_agendamento')->nullable();
            $table->date('data_consulta')->nullable();
            $table->time('horario')->nullable();
            $table->time('horario_fim')->nullable();
            $table->string('status', 40)->nullable();
            $table->string('tipo_atendimento', 120)->nullable();
            $table->string('tipo_consulta', 60)->nullable();
            $table->decimal('valor_consulta', 12, 2)->nullable();
            $table->decimal('valor', 12, 2)->nullable();
            $table->string('reserva', 60)->nullable();
            $table->string('nota_fiscal', 60)->nullable();
            $table->string('codigo_servico_pai', 20)->nullable();
            $table->text('observacao')->nullable();
            $table->string('profissional', 120)->nullable();
            $table->string('medico', 120)->nullable();
            $table->string('consultora', 120)->nullable();
            $table->string('operador', 120)->nullable();
            $table->string('modalidade_pagamento', 60)->nullable();
            $table->string('convenio_nome', 120)->nullable();
            $table->string('guia_status', 40)->nullable();
            $table->timestamp('guia_em')->nullable();
            $table->string('guia_por', 120)->nullable();
            $table->text('guia_obs')->nullable();
            $table->text('convidados')->nullable();
            $table->string('google_event_id', 120)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data_consulta']);
            $table->index(['tenant_id', 'paciente_codigo']);
        });

        Schema::create('op_entradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('paciente_codigo', 20)->nullable();
            $table->string('paciente')->nullable();
            $table->string('codigo_servico', 20)->nullable();
            $table->string('tipo_entrada_id', 60)->nullable();
            $table->date('data')->nullable();
            $table->string('forma_pagamento', 80)->nullable();
            $table->unsignedSmallInteger('parcelas')->default(1);
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('chave', 120)->nullable();
            $table->string('tipo_entrada', 60)->nullable();
            $table->string('operador', 120)->nullable();
            $table->string('status', 40)->nullable();
            $table->string('tipo_lancamento', 40)->nullable();
            $table->string('origem', 60)->nullable();
            $table->string('nf_solicitada', 20)->nullable();
            $table->string('status_nf', 40)->nullable();
            $table->date('data_envio_nf')->nullable();
            $table->decimal('valor_nf', 12, 2)->nullable();
            $table->string('status_pagamento', 20)->default('confirmado');
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data']);
            $table->index(['tenant_id', 'codigo_servico']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_entradas');
        Schema::dropIfExists('op_consultas');
        Schema::dropIfExists('op_pacientes');
    }
};
