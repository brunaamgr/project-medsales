<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** MC06 (ADR 0012): exames enviados ao laboratório (legado: operacao_laboratorio). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('op_laboratorio', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->ulid('public_id')->unique();
            $table->date('data_entrega')->nullable();
            $table->date('data_retirada')->nullable();
            $table->string('local')->nullable();
            $table->string('paciente')->nullable();
            $table->string('paciente_codigo', 20)->nullable();
            $table->string('exame')->nullable();
            $table->string('tipo_atendimento', 120)->nullable();
            $table->string('situacao', 40)->nullable();
            $table->string('operador', 120)->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'data_entrega']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('op_laboratorio');
    }
};
