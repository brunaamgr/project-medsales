<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Análise CRM do Painel de Controle (GE1, ADR 0022). Legado: leads_crm e leads_crm_sync, sem nome nem telefone. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('painelcontrole_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('kommo_id');
            $table->string('funil')->nullable();
            $table->string('etapa')->nullable();
            $table->boolean('site_sim')->nullable();
            $table->json('tags');
            $table->dateTime('data_criada')->nullable();
            $table->dateTime('data_modificada')->nullable();
            $table->dateTime('data_agendamento')->nullable();
            $table->unique(['tenant_id', 'kommo_id']);
        });

        // Uma linha por cliente: quando leu, se deu certo e a ordem das etapas de cada funil.
        Schema::create('painelcontrole_crm', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->json('funis_etapas')->nullable();
            $table->dateTime('lido_em')->nullable();
            $table->string('erro')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('painelcontrole_crm');
        Schema::dropIfExists('painelcontrole_leads');
    }
};
