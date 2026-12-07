<?php

use App\Modules\Operacao\Pinhabel\Http\Controllers\GoogleController;
use Illuminate\Support\Facades\Route;

// Configuração do cliente na plataforma: Google Agenda da Operação da Pinhabel (PB11), endereço e chave do script.
Route::get('/google', [GoogleController::class, 'edit'])->name('settings');
Route::put('/google', [GoogleController::class, 'update'])->name('google.update');
