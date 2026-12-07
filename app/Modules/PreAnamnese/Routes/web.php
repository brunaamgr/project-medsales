<?php

use App\Modules\PreAnamnese\Http\Controllers\PreAnamneseController;
use Illuminate\Support\Facades\Route;

// Respostas da pré-anamnese (ADR 0014; módulo próprio desde o ADR 0020): legado respostaspreanamnese.
// O login do SaaS substitui a senha única. Endereço de sempre: /operacao/pre-anamnese (url do manifesto).
// Salvar as perguntas pede preanamnese.editor.manage, conferido na ação.
Route::middleware(['feature:preanamnese.respostas', 'permission:preanamnese.respostas.view'])->group(function (): void {
    Route::get('/', [PreAnamneseController::class, 'pagina'])->name('pagina');
    Route::post('/api', [PreAnamneseController::class, 'api'])->middleware('throttle:300,1')->name('api');
    Route::get('/arquivos/{arquivo}', [PreAnamneseController::class, 'arquivo'])
        ->where('arquivo', '[0-9a-z]{26}')->middleware('throttle:300,1')->name('arquivo');
});
