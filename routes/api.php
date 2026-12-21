<?php

use App\Http\Controllers\McpController;
use App\Http\Controllers\WhatsAppController;
use Illuminate\Support\Facades\Route;

// "Accès IA": the assistant's endpoint, opened by the secret key in the address (see Réglages > Accès IA)
Route::match(['get', 'post', 'delete'], 'mcp/{key}', [McpController::class, 'handle'])
    ->middleware('throttle:60,1')
    ->name('mcp');

// The Evolution API posts the messages the linked phone receives here (secret token in the address, see WhatsApp::webhookToken)
Route::post('whatsapp/{token}', [WhatsAppController::class, 'webhook'])
    ->middleware('throttle:300,1')
    ->name('whatsapp.webhook');
