<?php

use App\Modules\Operacao\Http\Controllers\GoogleController;
use Illuminate\Support\Facades\Route;

// Configuração do cliente na plataforma: agenda do Google da cópia do legado (MC11), endereço e chave do script.
Route::get('/google', [GoogleController::class, 'edit'])->name('settings');
Route::put('/google', [GoogleController::class, 'update'])->name('google.update');
