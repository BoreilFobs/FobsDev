<?php

use App\Http\Controllers\McpController;
use Illuminate\Support\Facades\Route;

// "Accès IA": the assistant's endpoint, opened by the secret key in the address (see Réglages > Accès IA)
Route::match(['get', 'post', 'delete'], 'mcp/{key}', [McpController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('mcp');
