<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Scripts do Comercial (ADR 0021). Legado: as cinco tabelas scripts_*; o uuid virou ULID. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scripts_profissionais', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 80);
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('scripts_tipos_atendimento', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 60);
            $table->unsignedInteger('ordem');
            $table->timestamp('criado_em')->useCurrent();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('scripts_jornadas', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome', 80);
            $table->json('etapas');
            $table->unsignedInteger('ordem');
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['tenant_id', 'ordem']);
        });

        // tipo_id sem chave estrangeira: excluir um tipo deixa o script "sem tipo" (o servidor limpa, na mesma transação).
        Schema::create('scripts_categorias', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('profissional_id');
            $table->ulid('tipo_id')->nullable();
            $table->string('nome', 80);
            $table->text('objetivo');
            $table->json('mensagens');
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['tenant_id', 'tipo_id']);
            $table->foreign(['tenant_id', 'profissional_id'], 'scripts_categorias_profissional_fk')->references(['tenant_id', 'id'])->on('scripts_profissionais')->cascadeOnDelete();
        });

        Schema::create('scripts_videos', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('profissional_id');
            $table->ulid('tipo_id')->nullable();
            $table->string('assunto', 120);
            $table->text('mensagem');
            $table->text('link');
            $table->text('sugestao_uso');
            $table->json('categorias');
            $table->timestamp('criado_em')->useCurrent();
            $table->index(['tenant_id', 'tipo_id']);
            $table->foreign(['tenant_id', 'profissional_id'], 'scripts_videos_profissional_fk')->references(['tenant_id', 'id'])->on('scripts_profissionais')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['scripts_videos', 'scripts_categorias', 'scripts_jornadas', 'scripts_tipos_atendimento', 'scripts_profissionais'] as $tabela) {
            Schema::dropIfExists($tabela);
        }
    }
};
