<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cópia do Acompanhamento (ADR 0013, card AC04a): o registro das consultas da paciente, com os
 * mesmos campos da nutri_consultas do legado (01). A ficha lê a data (última consulta, "o que
 * mudou") e o "Corrigir data" muda o dia; quem grava a consulta é a Nova consulta (AC05).
 * O uuid virou ULID e o cliente_id virou tenant_id, que entra nas FKs compostas.
 *
 * Diferença do legado: lá, apagar o atendimento deixava a consulta sem atendimento (set null só
 * da coluna). No MySQL o set null de FK composta anularia o tenant_id, então a consulta sai junto
 * com o atendimento. O app não apaga atendimento sozinho (só a paciente inteira, em cascata).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Legado: nutri_consultas (01). O PDF da prescrição (prescricao_path) chega com o AC05.
        Schema::create('ac_consultas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('paciente_id');
            $table->ulid('acompanhamento_id')->nullable();
            $table->date('data');
            $table->text('resumo_paciente')->nullable();
            $table->text('prescricao_path')->nullable();
            $table->string('criado_por', 120)->nullable();
            $table->unique(['tenant_id', 'id', 'paciente_id']);
            $table->index(['tenant_id', 'paciente_id', 'data']);
            $table->index(['tenant_id', 'acompanhamento_id']);
            $table->foreign(['tenant_id', 'paciente_id'], 'ac_consultas_pacientes_fk')->references(['tenant_id', 'id'])->on('ac_pacientes')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'acompanhamento_id', 'paciente_id'], 'ac_consultas_acompanhamentos_fk')->references(['tenant_id', 'id', 'paciente_id'])->on('ac_acompanhamentos')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ac_consultas');
    }
};
