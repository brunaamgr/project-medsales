<?php

use App\Modules\Operacao\Pinhabel\Http\Controllers\LegadoController;
use Illuminate\Support\Facades\Route;

// Operação copiada da Pinhabel (ADR 0015), em /operacao/pinhabel. Permissão por tela e por ação, no controller.
Route::middleware('feature:operacao.pinhabel_painel')->group(function (): void {
    Route::get('/', [LegadoController::class, 'home'])->name('home');
    Route::post('/api', [LegadoController::class, 'api'])->middleware('throttle:600,1')->name('legado.api');
    // Imagens do Guia (capturas do CRM): só com login e a tela Guia, fora de public/.
    Route::get('/img-guia/{arquivo}', [LegadoController::class, 'imagemGuia'])
        ->where('arquivo', '[a-z0-9-]+\.png')->middleware('permission:operacao.pinhabel_guia.view')->name('legado.img_guia');
    Route::get('/{pagina}', [LegadoController::class, 'pagina'])
        ->where('pagina', '(form-[a-z-]+|painel-consultora|agenda-cirurgias|agenda-medicos|solicitar-cirurgia|index)(\.html)?')->name('legado.pagina');
});
