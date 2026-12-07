<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MC04 (ADR 0012): venda de produto da cópia da Operação (legado: operacao_venda_produtos). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_venda_produtos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('paciente_codigo', 20)->nullable();
            $table->string('paciente')->nullable();
            $table->string('produto')->nullable();
            $table->date('data_venda')->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->string('status', 40)->nullable();
            $table->string('forma_pagamento', 80)->nullable();
            $table->unsignedSmallInteger('parcelas')->default(1);
            $table->string('operador', 120)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'paciente_codigo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_venda_produtos');
    }
};
