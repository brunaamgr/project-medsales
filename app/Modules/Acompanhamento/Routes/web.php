<?php

use App\Modules\Acompanhamento\Http\Controllers\AcompanhamentoController;
use App\Modules\Acompanhamento\Http\Controllers\ReceituarioModeloController;
use Illuminate\Support\Facades\Route;

// Acompanhamento copiado da produção (ADR 0013), módulo próprio desde o ADR 0019.
// O /painel/... do legado vira /operacao/acompanhamento/painel/... (url do manifesto).
// Toda tela abre a mesma página: o controller confere a funcionalidade da tela pelo caminho;
// a permissão e a funcionalidade de cada ação da API são conferidas no despachante.
Route::middleware(['feature:acompanhamento.painel', 'permission:acompanhamento.painel.view'])->group(function (): void {
    Route::redirect('/', '/operacao/acompanhamento/painel')->name('home');
    Route::post('/api', [AcompanhamentoController::class, 'api'])->middleware('throttle:600,1')->name('api');
    Route::get('/painel/{resto?}', [AcompanhamentoController::class, 'pagina'])->where('resto', '.*')->name('painel');

    // AC03c: papel timbrado da receita (disco privado, pasta do cliente). Abrir: quem vê o Acompanhamento.
    Route::prefix('receituario/modelo')->name('receituario.modelo.')->group(function (): void {
        Route::get('/{arquivo}', [ReceituarioModeloController::class, 'abrir'])->name('abrir');
        Route::middleware('permission:acompanhamento.configuracoes.manage')->group(function (): void {
            Route::post('/', [ReceituarioModeloController::class, 'enviar'])->middleware('throttle:30,1')->name('enviar');
            Route::delete('/{arquivo}', [ReceituarioModeloController::class, 'apagar'])->name('apagar');
        });
    });
});
