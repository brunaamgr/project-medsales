<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB02 (ADR 0015): cadastros da Operação da Pinhabel, com os campos das tabelas do Supabase dela
 * (catalogos, hospitais, emails_agenda, catalogo_*_despesa, pacientes) e tenant_id.
 * Login, senha e permissões das operadoras ficam no SaaS; da operadora sobra só pin_pessoas.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Menus suspensos (legado: catalogos). valor: preço de tipos_consulta e produtos; numeracoes: tamanhos do produto.
        Schema::create('pin_catalogos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('tipo', 40);
            $table->string('nome');
            $table->decimal('valor', 12, 2)->nullable();
            $table->text('numeracoes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'tipo', 'nome']);
        });

        Schema::create('pin_hospitais', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome');
            $table->text('endereco')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'nome']);
        });

        // Quem recebe o convite das cirurgias no Google Agenda (PB04).
        Schema::create('pin_emails_agenda', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('nome')->nullable();
            $table->string('email');
            $table->boolean('ativo')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'email']);
        });

        Schema::create('pin_categorias_despesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('nome');
            $table->integer('ordem')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('pin_subcategorias_despesa', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->unsignedBigInteger('categoria_id');
            $table->string('nome');
            $table->integer('ordem')->default(0);
            $table->timestamps();
            // Apagar a categoria apaga as subcategorias, como no legado.
            $table->foreign(['tenant_id', 'categoria_id'])->references(['tenant_id', 'id'])->on('pin_categorias_despesa')->cascadeOnDelete();
        });

        Schema::create('pin_pacientes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('nome_completo');
            // Nome sem acento e em minúsculas: acha o mesmo paciente escrito de outro jeito.
            $table->string('nome_busca');
            // Dados pessoais criptografados; CPF e telefone têm índice cego para achar repetidos.
            $table->text('cpf')->nullable();
            $table->string('cpf_hash', 64)->nullable();
            $table->text('rg')->nullable();
            $table->text('data_nascimento')->nullable();
            $table->text('email')->nullable();
            $table->text('telefone')->nullable();
            $table->string('telefone_hash', 64)->nullable();
            $table->string('genero', 40)->nullable();
            $table->text('cep')->nullable();
            $table->text('endereco')->nullable();
            $table->text('numero')->nullable();
            $table->text('complemento')->nullable();
            $table->text('bairro')->nullable();
            $table->string('cidade', 120)->nullable();
            $table->string('convenio', 120)->nullable();
            $table->string('cadastro_finalizado', 40)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'nome_busca']);
            $table->index(['tenant_id', 'cpf_hash']);
            $table->index(['tenant_id', 'telefone_hash']);
        });

        // O que a operadora do legado tinha além do login: ser consultora e o painel de Gestão que abre.
        Schema::create('pin_pessoas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('consultora')->default(false);
            $table->string('url_gestao', 500)->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_pessoas');
        Schema::dropIfExists('pin_pacientes');
        Schema::dropIfExists('pin_subcategorias_despesa');
        Schema::dropIfExists('pin_categorias_despesa');
        Schema::dropIfExists('pin_emails_agenda');
        Schema::dropIfExists('pin_hospitais');
        Schema::dropIfExists('pin_catalogos');
    }
};
