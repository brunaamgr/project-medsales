<?php

use App\Modules\Scripts\Http\Controllers\ScriptsController;
use Illuminate\Support\Facades\Route;

// Scripts do Comercial (ADR 0021). Criar, alterar e excluir pedem scripts.painel.manage, conferido na ação.
Route::middleware(['feature:scripts.painel', 'permission:scripts.painel.view'])->group(function (): void {
    Route::get('/', [ScriptsController::class, 'pagina'])->name('pagina');
    Route::post('/api', [ScriptsController::class, 'api'])->middleware('throttle:300,1')->name('api');
});
