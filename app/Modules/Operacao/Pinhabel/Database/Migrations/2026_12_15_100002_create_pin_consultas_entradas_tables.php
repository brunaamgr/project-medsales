<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB03 (ADR 0015): consultas da Pinhabel (legado: consultas) e as entradas do caixa (legado: entradas).
 * As entradas nascem com as colunas do legado: no PB03 só a reserva da consulta grava nelas;
 * as telas de Entradas vêm no PB07. Paciente segue o legado (nome); paciente_id liga quando o nome bate.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Chave composta para a FK da consulta nunca apontar para paciente de outro cliente.
        Schema::table('pin_pacientes', function (Blueprint $table) {
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('pin_consultas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->unsignedBigInteger('paciente_id')->nullable();
            $table->string('paciente');
            $table->date('data_agendamento')->nullable();
            $table->date('data_consulta')->nullable();
            $table->string('consultora')->nullable();
            $table->string('medico')->default('Pinhabel');
            $table->string('tipo_atendimento')->nullable();
            $table->string('reserva', 60)->nullable();
            $table->string('tipo_consulta')->nullable();
            $table->string('local')->nullable();
            $table->decimal('valor_consulta', 12, 2)->default(0);
            $table->string('nf_solicitada', 10)->nullable();
            $table->string('status_nf', 20)->nullable();
            $table->decimal('valor_nf', 12, 2)->nullable();
            $table->date('data_envio_nf')->nullable();
            // Legado: NOT NULL default 'Ativa'; cancelar grava 'Cancelada'.
            $table->string('status', 30)->default('Ativa');
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'paciente']);
            $table->index(['tenant_id', 'data_consulta']);
            $table->foreign(['tenant_id', 'paciente_id'])->references(['tenant_id', 'id'])->on('pin_pacientes')->restrictOnDelete();
        });

        Schema::create('pin_entradas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            // Chave do legado (K-XXXXXXXX): é por ela que as telas editam e cancelam.
            $table->string('chave', 20);
            $table->string('id_paciente', 20)->nullable();
            $table->string('id_referencia', 20)->nullable();
            $table->date('data')->nullable();
            $table->string('paciente')->nullable();
            $table->string('origem')->nullable();
            $table->string('forma_pagamento', 60)->nullable();
            $table->unsignedSmallInteger('parcelas')->default(1);
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('tipo', 60)->nullable();
            $table->string('tipo_lancamento', 60)->nullable();
            $table->string('status', 30)->default('Ativa');
            $table->string('nf_solicitada', 10)->nullable();
            $table->string('status_nf', 20)->nullable();
            $table->decimal('valor_nf', 12, 2)->nullable();
            $table->date('data_envio_nf')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'chave']);
            $table->index(['tenant_id', 'id_referencia']);
            $table->index(['tenant_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_entradas');
        Schema::dropIfExists('pin_consultas');
        Schema::table('pin_pacientes', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'id']);
        });
    }
};
