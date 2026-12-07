<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB04 (ADR 0015): agenda cirúrgica (legado: agenda_cirurgica), fechamentos de cirurgia
 * (legado: fechamento_cirurgia) e parcelas futuras do cartão (legado: parcelas_cartao).
 * Paciente segue o legado (nome e código P em texto), como nas consultas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_agenda_cirurgica', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->date('data')->nullable();
            $table->string('horario', 20)->nullable();
            $table->string('paciente');
            $table->string('telefone', 40)->nullable();
            $table->string('convenio', 120)->default('PARTICULAR');
            $table->string('hospital')->nullable();
            $table->string('procedimento')->nullable();
            $table->string('medico')->nullable();
            $table->text('descricao')->nullable();
            $table->text('observacoes')->nullable();
            $table->string('status', 30)->default('Ativa');
            // Evento do Google Agenda (card próprio); vazio enquanto a integração não existir.
            $table->string('calendar_event_id')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'data']);
            $table->index(['tenant_id', 'paciente']);
        });

        Schema::create('pin_fechamentos_cirurgia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->string('codigo', 20);
            $table->string('id_paciente', 20)->nullable();
            $table->string('paciente');
            $table->string('consultora')->nullable();
            $table->date('data_fechamento')->nullable();
            // Texto, como no legado: data (AAAA-MM-DD) ou situação ("a combinar").
            $table->string('data_cirurgia', 60)->nullable();
            $table->decimal('valor', 12, 2)->default(0);
            $table->decimal('valor_reserva', 12, 2)->default(0);
            $table->string('status', 30)->default('Fechada');
            $table->string('nf_solicitada', 10)->nullable();
            $table->string('status_nf', 20)->nullable();
            $table->decimal('valor_nf', 12, 2)->nullable();
            $table->date('data_envio_nf')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'codigo']);
            $table->index(['tenant_id', 'paciente']);
            $table->index(['tenant_id', 'id_paciente']);
        });

        Schema::create('pin_parcelas_cartao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            // Mesma chave da entrada que gerou as parcelas.
            $table->string('chave', 20);
            $table->string('id_paciente', 20)->nullable();
            $table->string('id_cirurgia', 20)->nullable();
            $table->date('data');
            $table->string('paciente')->nullable();
            $table->decimal('valor_parcela', 12, 2);
            $table->unsignedSmallInteger('parcelas');
            $table->timestamps();
            $table->index(['tenant_id', 'chave']);
            $table->index(['tenant_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_parcelas_cartao');
        Schema::dropIfExists('pin_fechamentos_cirurgia');
        Schema::dropIfExists('pin_agenda_cirurgica');
    }
};
