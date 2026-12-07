<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PB11 (ADR 0016): envios para o Google Agenda da Pinhabel. O envio é feito logo depois de gravar;
 * só o que falhou fica aqui até o comando de reenvio conseguir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pin_google_fila', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            // criar | mover | excluir
            $table->string('op', 10);
            $table->foreignId('agenda_id')->nullable()->constrained('pin_agenda_cirurgica')->restrictOnDelete();
            $table->string('event_id')->nullable();
            // E-mails convidados (criar), um por linha.
            $table->text('emails')->nullable();
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->string('ultimo_erro')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'tentativas']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pin_google_fila');
    }
};
