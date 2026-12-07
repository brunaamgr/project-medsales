<?php

use App\Modules\Operacao\Http\Controllers\LegadoController;
use Illuminate\Support\Facades\Route;

// Operação copiada do legado (ADR 0012): o hub "Gestão Operacional" é o índice do módulo.
// Permissão por tela e por ação, no controller.
Route::middleware('feature:operacao.painel')->group(function (): void {
    Route::get('/', [LegadoController::class, 'home'])->name('home');
    Route::post('/api', [LegadoController::class, 'api'])->middleware('throttle:600,1')->name('legado.api');
    Route::get('/{pagina}', [LegadoController::class, 'pagina'])
        ->where('pagina', 'form-[a-z-]+(\.html)?|index\.html')->name('legado.pagina');
});
