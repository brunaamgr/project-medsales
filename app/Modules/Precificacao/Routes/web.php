<?php

use App\Modules\Precificacao\Http\Controllers\PrecificacaoController;
use Illuminate\Support\Facades\Route;

// Precificação (ADR 0021): a tela, o estoque embutido e os registros que ela lê e grava.
Route::middleware(['feature:precificacao.painel', 'permission:precificacao.painel.manage'])->group(function (): void {
    Route::get('/', [PrecificacaoController::class, 'pagina'])->name('pagina');
    Route::get('/estoque', [PrecificacaoController::class, 'estoque'])->name('estoque');
    Route::middleware('throttle:600,1')->group(function (): void {
        Route::get('/estoque/dados', [PrecificacaoController::class, 'dadosDoEstoque'])->name('estoque.dados');
        Route::get('/registros/{tabela}', [PrecificacaoController::class, 'listar'])->where('tabela', '[a-z_]{1,60}')->name('registros');
        Route::post('/registros/{tabela}', [PrecificacaoController::class, 'gravar'])->where('tabela', '[a-z_]{1,60}')->name('registros.gravar');
    });
});
