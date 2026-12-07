<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cópia do Acompanhamento (ADR 0013, card AC03b): modelos versionados de Configurações.
 * Anamneses e tipos de consulta (legado nutri_anamneses + nutri_anamnese_versoes, SQL 09 e 18: a
 * mesma tabela, separada por `uso`) e formulários da paciente (nutri_formularios +
 * nutri_formulario_versoes). Cada publicação é uma versão nova; a versão publicada não muda mais
 * (o model recusa, como a trava do banco do legado) e quem usou uma versão continua com ela.
 * O ac_atend_formularios.versao_id ganha aqui a FK que esperava pela tabela.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([['ac_anamneses', 'ac_anamnese_versoes', 'anamnese_id'], ['ac_formularios', 'ac_formulario_versoes', 'formulario_id']] as [$modelos, $versoes, $fk]) {
            Schema::create($modelos, function (Blueprint $table) use ($modelos) {
                $table->ulid('id')->primary();
                $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
                $table->string('nome', 80);
                $table->boolean('arquivado')->default(false);
                $table->integer('ordem')->nullable();
                if ($modelos === 'ac_anamneses') {
                    // 'anamnese' ou 'consulta' (tipo de consulta, SQL 18).
                    $table->string('uso', 10)->default('anamnese');
                }
                $table->unique(['tenant_id', 'id']);
            });

            Schema::create($versoes, function (Blueprint $table) use ($modelos, $versoes, $fk) {
                $table->ulid('id')->primary();
                $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
                $table->ulid($fk);
                $table->unsignedInteger('numero');
                $table->boolean('rascunho')->default(true);
                $table->timestamp('publicada_em')->nullable();
                $table->json('form');
                $table->unique([$fk, 'numero']);
                $table->unique(['tenant_id', 'id']);
                $table->foreign(['tenant_id', $fk], $versoes.'_'.$modelos.'_fk')->references(['tenant_id', 'id'])->on($modelos)->cascadeOnDelete();
            });
        }

        Schema::table('ac_atend_formularios', function (Blueprint $table) {
            $table->foreign(['tenant_id', 'versao_id'], 'ac_atend_formularios_formulario_versoes_fk')
                ->references(['tenant_id', 'id'])->on('ac_formulario_versoes');
        });
    }

    public function down(): void
    {
        Schema::table('ac_atend_formularios', function (Blueprint $table) {
            // O SQLite (testes) só tira a FK pelas colunas; o MySQL, pelo nome dado acima.
            $table->dropForeign(Schema::getConnection()->getDriverName() === 'sqlite'
                ? ['tenant_id', 'versao_id']
                : 'ac_atend_formularios_formulario_versoes_fk');
        });
        Schema::dropIfExists('ac_formulario_versoes');
        Schema::dropIfExists('ac_formularios');
        Schema::dropIfExists('ac_anamnese_versoes');
        Schema::dropIfExists('ac_anamneses');
    }
};
