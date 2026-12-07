<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Base da cópia da Operação (ADR 0012, card MC01): as tabelas que o hub e as Configurações usam,
 * com os mesmos campos do legado e o tenant_id no lugar do cliente_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Menus suspensos dos formulários (legado: catalogos).
        Schema::create('op_catalogos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('tipo', 40);
            $table->string('nome');
            $table->decimal('valor', 12, 2)->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'tipo', 'nome']);
        });

        // Categorias e subcategorias de despesa (legado: catalogo_categorias_despesa e catalogo_subcategorias_despesa).
        Schema::create('op_categorias_despesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            $table->integer('ordem')->default(0);
            $table->boolean('nao_operacional')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('op_subcategorias_despesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('categoria_id');
            $table->string('nome');
            $table->integer('ordem')->default(0);
            $table->timestamps();
            // Apagar a categoria apaga as subcategorias, como no legado.
            $table->foreign(['tenant_id', 'categoria_id'])->references(['tenant_id', 'id'])->on('op_categorias_despesa')->cascadeOnDelete();
        });

        // Configurações da clínica, chave e valor (legado: operacao_configuracoes).
        Schema::create('op_configuracoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('chave', 60);
            $table->text('valor')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'chave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_configuracoes');
        Schema::dropIfExists('op_subcategorias_despesa');
        Schema::dropIfExists('op_categorias_despesa');
        Schema::dropIfExists('op_catalogos');
    }
};
