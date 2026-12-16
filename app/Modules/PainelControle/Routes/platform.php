<?php

use App\Modules\PainelControle\Http\Controllers\CrmController;
use Illuminate\Support\Facades\Route;

// Configuração do cliente na plataforma: conexão com o Kommo (GE1, ADR 0022).
Route::get('/kommo', [CrmController::class, 'edit'])->name('settings');
Route::put('/kommo', [CrmController::class, 'update'])->name('kommo.update');
