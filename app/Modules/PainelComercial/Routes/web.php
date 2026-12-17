<?php

use App\Modules\PainelComercial\Http\Controllers\ComercialController;
use Illuminate\Support\Facades\Route;

// Painel Comercial (GE3, ADR 0021): três telas de gestão e os dados que elas usam.
Route::middleware(['feature:painelcomercial.painel', 'permission:painelcomercial.painel.manage'])->group(function (): void {
    Route::get('/', [ComercialController::class, 'gestao'])->name('pagina');
    Route::get('/previsibilidade', [ComercialController::class, 'previsibilidade'])->name('previsibilidade');
    Route::get('/configuracoes', [ComercialController::class, 'configuracoes'])->name('configuracoes');
    Route::middleware('throttle:600,1')->group(function (): void {
        Route::get('/dados/gestao', [ComercialController::class, 'dadosDaGestao'])->name('dados.gestao');
        Route::get('/dados/previsibilidade', [ComercialController::class, 'dadosDaPrevisao'])->name('dados.previsibilidade');
        Route::get('/dados/configuracoes', [ComercialController::class, 'lerConfiguracao'])->name('dados.configuracoes');
        Route::put('/dados/configuracoes', [ComercialController::class, 'salvarConfiguracao'])->name('dados.configuracoes.salvar');
    });
});
