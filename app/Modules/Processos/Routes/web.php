<?php

use App\Modules\Processos\Http\Controllers\ProcessosController;
use Illuminate\Support\Facades\Route;

// Processos e Rotinas (ADR 0021). Gravar confere processos.painel.manage na ação: quem só consulta ainda pode
// marcar a rotina do dia e sugerir um POP.
Route::middleware(['feature:processos.painel', 'permission:processos.painel.view'])->group(function (): void {
    Route::get('/', [ProcessosController::class, 'pagina'])->name('pagina');
    Route::get('/rotinas', [ProcessosController::class, 'rotinas'])->name('rotinas');
    Route::get('/api', [ProcessosController::class, 'listar'])->middleware('throttle:300,1')->name('api');
    Route::post('/api', [ProcessosController::class, 'gravar'])->middleware('throttle:300,1')->name('api.gravar');
});
