<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Painel Comercial (GE3, ADR 0021): metas e percentuais de cada mês e as vendedoras ativas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('painelcomercial_metas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->char('mes', 7);
            $table->json('metas');
            $table->unsignedInteger('revisao')->default(1);
            $table->timestamps();
            $table->unique(['tenant_id', 'mes']);
        });
        Schema::create('painelcomercial_vendedoras', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 120);
            $table->unsignedSmallInteger('ordem')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'nome']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('painelcomercial_vendedoras');
        Schema::dropIfExists('painelcomercial_metas');
    }
};
