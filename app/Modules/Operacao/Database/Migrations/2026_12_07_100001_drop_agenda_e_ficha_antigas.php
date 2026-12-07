<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * MC12 (ADR 0012): a cópia da Operação da Mychelle substituiu a agenda e a ficha feitas antes
 * (OP01–OP07, PA01). Aceito pela PO em 03/12/2026, com o SaaS só no ambiente local (dados de
 * demonstração). O contador de códigos (operacao_counters) fica: a cópia usa.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Ordem: quem aponta para as outras sai primeiro.
        Schema::dropIfExists('operacao_appointments');
        Schema::dropIfExists('operacao_catalog_items');
        Schema::dropIfExists('pacientes_patients');
        Schema::dropIfExists('operacao_patients');
        Schema::dropIfExists('operacao_form_fields');
        Schema::dropIfExists('operacao_form_templates');
        Schema::dropIfExists('operacao_settings');
    }

    public function down(): void
    {
        // Sem volta: as tabelas e o código da agenda antiga saíram juntos (ver o ADR 0012).
    }
};
