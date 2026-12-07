<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operacao_form_fields', function (Blueprint $table) {
            $table->timestamp('removed_at')->nullable();
        });
    }

    public function down(): void
    {
        // A tabela saiu no MC12 (drop_agenda_e_ficha_antigas): não há o que desfazer.
        if (! Schema::hasTable('operacao_form_fields')) {
            return;
        }

        Schema::table('operacao_form_fields', function (Blueprint $table) {
            $table->dropColumn('removed_at');
        });
    }
};
