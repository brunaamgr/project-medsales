<?php

use App\Modules\PreAnamnese\Http\Controllers\PreAnamnesePublicoController;
use Illuminate\Support\Facades\Route;

// Página pública da Pré-anamnese (ADR 0014; módulo próprio desde o ADR 0020): sem login, cliente pelo endereço,
// com limite de tentativas por rota (limitadores nomeados no AppServiceProvider). O endereço /pre-anamnese
// não muda: é o link que as pacientes recebem. Formulário copiado da produção (legado: preconsulta).
Route::middleware('feature:preanamnese.formulario')->prefix('pre-anamnese')->name('publico')->group(function (): void {
    Route::get('/', [PreAnamnesePublicoController::class, 'pagina'])->middleware('throttle:preanamnese-pagina');
    Route::post('/arquivos', [PreAnamnesePublicoController::class, 'arquivo'])->middleware('throttle:preanamnese-arquivo')->name('.arquivo');
    Route::post('/enviar', [PreAnamnesePublicoController::class, 'enviar'])->middleware('throttle:preanamnese-envio')->name('.enviar');
});
