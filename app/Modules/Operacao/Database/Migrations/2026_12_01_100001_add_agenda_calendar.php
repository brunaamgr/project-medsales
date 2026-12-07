<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operacao_catalog_items', function (Blueprint $table) {
            $table->string('color', 7)->nullable();
        });

        // Configurações do módulo por cliente (ex.: dias e horários da agenda).
        Schema::create('operacao_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->restrictOnDelete();
            $table->string('key', 40);
            $table->json('value');
            $table->timestamps();
            $table->unique(['tenant_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operacao_settings');
        // A tabela saiu no MC12 (drop_agenda_e_ficha_antigas): não há o que desfazer.
        if (Schema::hasTable('operacao_catalog_items')) {
            Schema::table('operacao_catalog_items', function (Blueprint $table) {
                $table->dropColumn('color');
            });
        }
    }
};
