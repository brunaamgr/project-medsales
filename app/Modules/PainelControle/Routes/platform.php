<?php

use App\Modules\PainelControle\Http\Controllers\CrmController;
use Illuminate\Support\Facades\Route;

// Configuração do cliente na plataforma: conexões com o Kommo e o Google Ads (GE1 e GE2, ADR 0022).
Route::get('/kommo', [CrmController::class, 'edit'])->name('settings');
Route::put('/kommo', [CrmController::class, 'update'])->name('kommo.update');
Route::put('/google-ads', [CrmController::class, 'google'])->name('google.update');
