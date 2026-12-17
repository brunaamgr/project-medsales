<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Análise de Tráfego do Painel de Controle (GE2, ADR 0022): os totais do Google Ads, uma linha por cliente. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('painelcontrole_ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->json('meses')->nullable();
            $table->json('termos')->nullable();
            $table->dateTime('lido_em')->nullable();
            $table->string('erro')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('painelcontrole_ads');
    }
};
