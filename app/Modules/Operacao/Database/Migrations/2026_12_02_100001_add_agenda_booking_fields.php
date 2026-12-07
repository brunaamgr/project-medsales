<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** OP06: o que os clientes usam no agendamento e ainda faltava (ver docs/modulos/operacao.md). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operacao_appointments', function (Blueprint $table) {
            $table->unsignedBigInteger('consultant_id')->nullable()->after('procedure_id');
            $table->foreign(['tenant_id', 'consultant_id'], 'operacao_appt_consultant_id_fk')->references(['tenant_id', 'id'])->on('operacao_catalog_items')->restrictOnDelete();
            // Até duas formas: [{method, installments, amount}]. Só registro; o financeiro vem depois.
            $table->json('payments')->nullable()->after('deposit_amount');
            $table->string('payment_origin')->nullable()->after('payments');
            $table->string('invoice_status', 20)->nullable()->after('payment_origin');
        });

        Schema::table('operacao_catalog_items', function (Blueprint $table) {
            // Item que só vale para alguns itens de outra lista (ex.: tipo de atendimento por tipo de consulta). Vazio = vale para todos.
            $table->json('parent_ids')->nullable();
        });

        Schema::table('operacao_form_fields', function (Blueprint $table) {
            // Mostrar só quando outro campo tiver um dos valores: {"field": "...", "values": ["..."]}.
            $table->json('show_when')->nullable();
        });

        Schema::table('operacao_patients', function (Blueprint $table) {
            // Nome sem acento e em minúsculas, para buscar e achar duplicados.
            $table->string('name_search')->nullable()->after('name');
            $table->index(['tenant_id', 'name_search']);
        });

        // O preenchimento do nome de busca de quem já existia rodou quando esta migração foi criada.
        // A agenda antiga saiu no MC12 (ADR 0012); em banco novo não há o que preencher.
    }

    public function down(): void
    {
        // A tabela saiu no MC12 (drop_agenda_e_ficha_antigas): não há o que desfazer.
        if (! Schema::hasTable('operacao_patients')) {
            return;
        }

        Schema::table('operacao_patients', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'name_search']);
            $table->dropColumn('name_search');
        });
        Schema::table('operacao_form_fields', function (Blueprint $table) {
            $table->dropColumn('show_when');
        });
        Schema::table('operacao_catalog_items', function (Blueprint $table) {
            $table->dropColumn('parent_ids');
        });
        Schema::table('operacao_appointments', function (Blueprint $table) {
            // SQLite só remove FK pelas colunas; MySQL pelo nome.
            $table->dropForeign(Schema::getConnection()->getDriverName() === 'sqlite' ? ['tenant_id', 'consultant_id'] : 'operacao_appt_consultant_id_fk');
            $table->dropColumn(['consultant_id', 'payments', 'payment_origin', 'invoice_status']);
        });
    }
};
