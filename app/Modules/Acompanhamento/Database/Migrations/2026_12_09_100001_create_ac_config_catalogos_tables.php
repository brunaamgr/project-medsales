<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cópia do Acompanhamento (ADR 0013, card AC03a): catálogos de Configurações. Tipos de atendimento
 * (legado nutri_tipos_atendimento, SQL 09) e modelos de protocolo (nutri_modelos_protocolo). Os
 * tipos de acompanhamento e o molde da agenda já vieram no AC01. O ac_acompanhamentos.tipo_atendimento_id
 * ganha aqui a FK que esperava pela tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_tipos_atendimento', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 80);
            $table->string('duracao', 10)->default('um_dia');
            $table->boolean('arquivado')->default(false);
            $table->integer('ordem')->nullable();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::table('ac_acompanhamentos', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'tipo_atendimento_id'], 'ac_acompanhamentos_tipos_atendimento_fk')
                ->references(['tenant_id', 'id'])->on('ac_tipos_atendimento');
        });

        Schema::create('ac_modelos_protocolo', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 80);
            $table->json('itens');
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_modelos_protocolo');
        Schema::table('ac_acompanhamentos', function (Blueprint $table) {
            // O SQLite (testes) só tira a FK pelas colunas; o MySQL, pelo nome dado acima.
            $table->dropForeign(Schema::getConnection()->getDriverName() === 'sqlite'
                ? ['tenant_id', 'tipo_atendimento_id']
                : 'ac_acompanhamentos_tipos_atendimento_fk');
        });
        Schema::dropIfExists('ac_tipos_atendimento');
    }
};
