<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MC07 (ADR 0012): catálogo e movimentos de estoque (legado: operacao_estoque_catalogo e _movimentos). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_estoque_catalogo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            $table->string('categoria', 20);
            $table->string('unidade_medida', 20)->default('un');
            $table->decimal('estoque_minimo', 12, 2)->default(0);
            $table->boolean('ativo')->default(true);
            $table->text('observacao')->nullable();
            $table->string('operador', 120)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'nome']);
        });

        Schema::create('op_estoque_movimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('tipo', 10);
            $table->string('produto');
            $table->string('categoria', 20)->nullable();
            $table->decimal('quantidade', 12, 2);
            $table->string('lote', 80)->nullable();
            $table->date('validade')->nullable();
            $table->decimal('custo_unitario', 12, 2)->nullable();
            $table->string('origem', 40)->nullable();
            $table->string('ref_id', 60)->nullable();
            $table->date('data')->nullable();
            $table->text('observacao')->nullable();
            $table->string('operador', 120)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'produto', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_estoque_movimentos');
        Schema::dropIfExists('op_estoque_catalogo');
    }
};
