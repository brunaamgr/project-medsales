<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** OP07: CPF, data de nascimento e e-mail do paciente. Todos criptografados na aplicação. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operacao_patients', function (Blueprint $table) {
            $table->text('cpf')->nullable()->after('phone');
            // Índice cego (HMAC): checa CPF repetido no cliente sem guardar o CPF em claro.
            $table->char('cpf_hash', 64)->nullable()->after('cpf');
            $table->text('birth_date')->nullable()->after('cpf_hash');
            $table->text('email')->nullable()->after('birth_date');
            $table->unique(['tenant_id', 'cpf_hash']);
        });
    }

    public function down(): void
    {
        // A tabela saiu no MC12 (drop_agenda_e_ficha_antigas): não há o que desfazer.
        if (! Schema::hasTable('operacao_patients')) {
            return;
        }

        Schema::table('operacao_patients', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'cpf_hash']);
            $table->dropColumn(['cpf', 'cpf_hash', 'birth_date', 'email']);
        });
    }
};
