<?php

use App\Modules\PainelComercial\Http\Controllers\ComercialController;
use App\Modules\PainelComercial\Http\Controllers\IndividualController;
use Illuminate\Support\Facades\Route;

// Painel Comercial (GE3 e GE4, ADR 0021): as telas da gestão e os dados que elas usam.
Route::middleware(['feature:painelcomercial.painel', 'permission:painelcomercial.painel.manage'])->group(function (): void {
    Route::get('/', [ComercialController::class, 'gestao'])->name('pagina');
    Route::get('/previsibilidade', [ComercialController::class, 'previsibilidade'])->name('previsibilidade');
    Route::get('/configuracoes', [ComercialController::class, 'configuracoes'])->name('configuracoes');
    Route::get('/previa', [IndividualController::class, 'previa'])->name('previa');
    Route::get('/previa/{vendedora}', [IndividualController::class, 'previaDe'])->whereNumber('vendedora')->name('previa.vendedora');
    Route::middleware('throttle:600,1')->group(function (): void {
        Route::get('/dados/gestao', [ComercialController::class, 'dadosDaGestao'])->name('dados.gestao');
        Route::get('/dados/previsibilidade', [ComercialController::class, 'dadosDaPrevisao'])->name('dados.previsibilidade');
        Route::get('/dados/configuracoes', [ComercialController::class, 'lerConfiguracao'])->name('dados.configuracoes');
        Route::put('/dados/configuracoes', [ComercialController::class, 'salvarConfiguracao'])->name('dados.configuracoes.salvar');
        Route::get('/dados/previa', [IndividualController::class, 'dadosDaPrevia'])->name('dados.previa');
        Route::get('/dados/previa/{vendedora}', [IndividualController::class, 'dadosDaPreviaDe'])->whereNumber('vendedora')->name('dados.previa.vendedora');
        Route::get('/dados/pdi/{vendedora}', [IndividualController::class, 'lerPdi'])->whereNumber('vendedora')->name('dados.pdi');
        Route::put('/dados/pdi/{vendedora}', [IndividualController::class, 'salvarPdi'])->whereNumber('vendedora')->name('dados.pdi.salvar');
    });
});

// Painel individual: a vendedora vê só os números dela.
Route::middleware(['feature:painelcomercial.painel', 'permission:painelcomercial.individual.view'])->group(function (): void {
    Route::get('/meu', [IndividualController::class, 'meu'])->name('meu');
    Route::middleware('throttle:600,1')->group(function (): void {
        Route::get('/dados/meu', [IndividualController::class, 'dadosDoMeu'])->name('meu.dados');
        Route::put('/dados/meu/pdi', [IndividualController::class, 'marcarTarefa'])->name('meu.pdi');
    });
});
