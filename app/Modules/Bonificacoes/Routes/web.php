<?php

use App\Modules\Bonificacoes\Http\Controllers\BonificacoesController;
use Illuminate\Support\Facades\Route;

// Simulador de bonificação (ADR 0021): quem abre vê e edita os valores de toda a equipe.
Route::middleware(['feature:bonificacoes.painel', 'permission:bonificacoes.painel.manage'])->group(function (): void {
    Route::get('/', [BonificacoesController::class, 'pagina'])->name('pagina');
    Route::middleware('throttle:600,1')->group(function (): void {
        Route::get('/estado', [BonificacoesController::class, 'estado'])->name('estado');
        Route::put('/estado', [BonificacoesController::class, 'salvar'])->name('estado.salvar');
        Route::get('/copias', [BonificacoesController::class, 'copias'])->name('copias');
        Route::post('/copias', [BonificacoesController::class, 'guardarCopia'])->name('copias.guardar');
        Route::get('/copias/{copia}', [BonificacoesController::class, 'copia'])->whereNumber('copia')->name('copia');
    });
});
