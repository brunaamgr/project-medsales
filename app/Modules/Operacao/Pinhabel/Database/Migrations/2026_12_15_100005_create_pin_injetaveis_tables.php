<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB06 (ADR 0015): injetáveis da Pinhabel, como o lib/mounjaro.mjs do legado. Estoque por lote
 * (legado: mounjaro_produtos, mounjaro_lotes, mounjaro_movimentos), em mg, com FIFO por validade;
 * aplicações para o Painel Central (legado: aplicacoes_mounjaro) e leituras de temperatura
 * da geladeira (legado: temperaturas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_injetaveis_produtos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('nome');
            // Unidade de medida do saldo (mg, un, ml); no legado, a coluna "concentracao".
            $table->string('unidade_medida', 20)->default('mg');
            $table->string('fabricante')->nullable();
            $table->string('unidade', 20)->default('un');
            $table->decimal('estoque_minimo', 12, 3)->default(0);
            $table->string('status', 20)->default('Ativo');
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('pin_injetaveis_lotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->unsignedBigInteger('produto_id');
            $table->string('numero_lote', 60)->default('');
            // Conteúdo de um frasco/caneta ("5 mg"): a venda por unidade usa.
            $table->string('dose', 40)->nullable();
            $table->date('data_fabricacao')->nullable();
            $table->date('data_validade');
            $table->decimal('quantidade_inicial', 12, 3);
            $table->decimal('quantidade_disponivel', 12, 3);
            // R$ por unidade de medida (por mg): a tela divide o preço do frasco pelos mg.
            $table->decimal('valor_unitario', 14, 6)->nullable();
            $table->decimal('valor_total', 12, 2)->nullable();
            $table->date('data_entrada');
            $table->string('fornecedor')->nullable();
            $table->string('numero_nf', 60)->nullable();
            $table->string('local_armazenamento')->nullable();
            $table->string('responsavel')->nullable();
            $table->text('observacoes')->nullable();
            // Disponível, Esgotado ou Vencido (recalculada a cada mudança).
            $table->string('situacao', 20)->default('Disponível');
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'produto_id', 'data_validade']);
            $table->foreign(['tenant_id', 'produto_id'])->references(['tenant_id', 'id'])->on('pin_injetaveis_produtos')->restrictOnDelete();
        });

        // Razão: quantidade com sinal (entrada +, saída -). Excluir o lote leva os movimentos dele.
        Schema::create('pin_injetaveis_movimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('chave', 20);
            // Entrada, Aplicação, Venda, Perda, Descarte, Ajuste, Transferência.
            $table->string('tipo', 20);
            $table->unsignedBigInteger('produto_id')->nullable();
            $table->unsignedBigInteger('lote_id')->nullable();
            $table->decimal('quantidade', 12, 3);
            $table->date('data');
            $table->string('paciente')->nullable();
            $table->string('medico')->nullable();
            $table->string('dosagem', 60)->nullable();
            $table->string('responsavel')->nullable();
            $table->string('local_origem')->nullable();
            $table->string('local_destino')->nullable();
            $table->text('observacoes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'chave']);
            $table->index(['tenant_id', 'data']);
            $table->foreign(['tenant_id', 'produto_id'])->references(['tenant_id', 'id'])->on('pin_injetaveis_produtos')->restrictOnDelete();
            $table->foreign(['tenant_id', 'lote_id'])->references(['tenant_id', 'id'])->on('pin_injetaveis_lotes')->cascadeOnDelete();
        });

        // Aplicações para o Painel Central (PB09): texto como no legado ("5 mg", "LOTE1, LOTE2")
        // e quanto saiu de cada lote, para devolver se a aplicação for cancelada.
        Schema::create('pin_aplicacoes_injetaveis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->date('data');
            $table->string('paciente');
            $table->string('quantidade', 40);
            $table->string('lote')->nullable();
            $table->string('status', 30)->default('Ativa');
            $table->string('origem_estoque', 20)->default('injetaveis');
            $table->json('lote_baixas')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'data']);
        });

        Schema::create('pin_temperaturas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('local', 120);
            $table->decimal('temperatura', 5, 2);
            $table->decimal('faixa_min', 5, 2);
            $table->decimal('faixa_max', 5, 2);
            $table->boolean('dentro_faixa');
            $table->date('data');
            $table->string('hora', 10)->nullable();
            $table->string('operador')->nullable();
            $table->text('observacoes')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_temperaturas');
        Schema::dropIfExists('pin_aplicacoes_injetaveis');
        Schema::dropIfExists('pin_injetaveis_movimentos');
        Schema::dropIfExists('pin_injetaveis_lotes');
        Schema::dropIfExists('pin_injetaveis_produtos');
    }
};
