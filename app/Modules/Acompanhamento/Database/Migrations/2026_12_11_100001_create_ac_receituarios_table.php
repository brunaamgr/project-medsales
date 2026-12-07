<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AC03c (ADR 0013): Configurações > Gerais > Receituário. Legado: nutri_receituario (uma linha por
 * clínica). O arquivo do papel timbrado fica no disco privado; aqui só o nome dele.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ac_receituarios', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->string('nome', 120);
            $table->string('registro', 60)->nullable();
            $table->string('especialidade', 120)->nullable();
            $table->string('telefone', 40)->nullable();
            $table->string('email', 120)->nullable();
            $table->string('instagram', 60)->nullable();
            $table->string('endereco', 240)->nullable();
            $table->string('modelo_caminho', 80)->nullable();
            $table->unsignedSmallInteger('margem_topo')->default(55);
            $table->unsignedSmallInteger('margem_base')->default(45);
            $table->timestamp('atualizado_em')->useCurrent();
            $table->text('atualizado_por')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_receituarios');
    }
};
