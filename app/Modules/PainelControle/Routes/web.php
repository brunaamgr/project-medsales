<?php

use App\Modules\PainelControle\Http\Controllers\PainelController;
use Illuminate\Support\Facades\Route;

// Painel de Controle (ADR 0021): uma casca com sete telas embutidas e os dados que elas leem. Nada aqui grava.
Route::middleware(['feature:painelcontrole.painel', 'permission:painelcontrole.painel.view'])->group(function (): void {
    Route::get('/', [PainelController::class, 'pagina'])->name('pagina');
    Route::get('/tela/{tela}', [PainelController::class, 'tela'])->whereIn('tela', PainelController::TELAS)->name('tela');
    Route::middleware('throttle:600,1')->prefix('dados')->name('dados.')->group(function (): void {
        Route::get('/fechamentos', [PainelController::class, 'fechamentos'])->name('fechamentos');
        Route::get('/agendamentos', [PainelController::class, 'agendamentos'])->name('agendamentos');
        Route::get('/trafego', [PainelController::class, 'trafego'])->name('trafego');
        Route::get('/crm', [PainelController::class, 'crm'])->name('crm');
        Route::get('/calendario', [PainelController::class, 'calendario'])->name('calendario');
        Route::get('/consultas', [PainelController::class, 'consultas'])->name('consultas');
        Route::get('/consultas/{codigo}', [PainelController::class, 'consulta'])->where('codigo', '[A-Za-z0-9-]{1,20}')->name('consulta');
        Route::get('/produtos', [PainelController::class, 'produtos'])->name('produtos');
    });
});
