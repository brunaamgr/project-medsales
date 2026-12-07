<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MC11 (ADR 0012): envios para a agenda do Google que ainda não deram certo. O envio é feito na hora;
 * só o que falhou fica aqui até o comando de reenvio conseguir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_google_fila', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('op', 10);
            $table->unsignedBigInteger('consulta_id')->nullable();
            $table->string('event_id', 255)->nullable();
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->string('ultimo_erro', 255)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'tentativas']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_google_fila');
    }
};
