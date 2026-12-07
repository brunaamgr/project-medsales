<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PA01 (ADR 0011): o cadastro de pacientes passa a ser do módulo Pacientes. As FKs da agenda seguem a tabela. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('operacao_patients', 'pacientes_patients');

        Schema::table('pacientes_patients', function (Blueprint $table) {
            // Arquivada: some das listas e da busca da agenda; o histórico fica.
            $table->timestamp('archived_at')->nullable()->after('email');
            $table->index(['tenant_id', 'archived_at']);
        });
    }

    public function down(): void
    {
        // A tabela saiu no MC12 (drop_agenda_e_ficha_antigas): não há o que desfazer.
        if (! Schema::hasTable('pacientes_patients')) {
            return;
        }

        Schema::table('pacientes_patients', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'archived_at']);
            $table->dropColumn('archived_at');
        });

        Schema::rename('pacientes_patients', 'operacao_patients');
    }
};
