<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BusinessAnalysisController;
use App\Http\Controllers\BusinessDataController;
use App\Http\Controllers\ChatbotController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegistration'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', fn () => redirect()->route('chatbot.index'))->name('home');

    Route::get('/settings', [BusinessDataController::class, 'settings'])->name('settings.index');
    Route::post('/settings', [BusinessDataController::class, 'saveSettings'])->name('settings.save');

    Route::get('/business-data', [BusinessDataController::class, 'index'])->name('business-data.index');
    Route::post('/business-data/products', [BusinessDataController::class, 'storeProduct'])->name('business-data.products.store');
    Route::put('/business-data/products/{product}', [BusinessDataController::class, 'updateProduct'])->name('business-data.products.update');
    Route::post('/business-data/sales', [BusinessDataController::class, 'storeSale'])->name('business-data.sales.store');
    Route::post('/business-data/stock-movements', [BusinessDataController::class, 'storeStockMovement'])->name('business-data.stock-movements.store');
    Route::post('/business-data/stock-counts', [BusinessDataController::class, 'storeStockCount'])->name('business-data.stock-counts.store');
    Route::post('/business-data/inventory-batches', [BusinessDataController::class, 'storeInventoryBatch'])->name('business-data.inventory-batches.store');
    Route::post('/business-data/expenses', [BusinessDataController::class, 'storeExpense'])->name('business-data.expenses.store');
    Route::post('/business-data/capital-entries', [BusinessDataController::class, 'storeCapitalEntry'])->name('business-data.capital-entries.store');
    Route::post('/business-data/forecasts', [BusinessDataController::class, 'storeForecast'])->name('business-data.forecasts.store');

    Route::get('/chatbot', [ChatbotController::class, 'index'])->name('chatbot.index');
    Route::post('/chatbot/messages', [ChatbotController::class, 'sendMessage'])
        ->middleware('throttle:10,1')
        ->name('chatbot.message');
    Route::post('/chatbot/simulations', [ChatbotController::class, 'simulate'])
        ->middleware('throttle:10,1')
        ->name('chatbot.simulate');
    Route::post('/chatbot/analysis', [ChatbotController::class, 'analyze'])
        ->middleware('throttle:10,1')
        ->name('chatbot.analyze');
    Route::post('/chatbot/decisions', [ChatbotController::class, 'decide'])
        ->middleware('throttle:10,1')
        ->name('chatbot.decide');
    Route::post('/chatbot/evaluations', [ChatbotController::class, 'evaluate'])
        ->middleware('throttle:10,1')
        ->name('chatbot.evaluate');
    Route::post('/chatbot/reset', [ChatbotController::class, 'reset'])
        ->middleware('throttle:10,1')
        ->name('chatbot.reset');
    Route::post('/chatbot/analyses', [BusinessAnalysisController::class, 'run'])
        ->middleware('throttle:10,1')
        ->name('analysis.run');
    Route::post('/suggestions/{suggestion}/decision', [BusinessAnalysisController::class, 'decideSuggestion'])
        ->name('suggestions.decide');
    Route::post('/suggestions/{suggestion}/revise', [BusinessAnalysisController::class, 'reviseSuggestion'])
        ->middleware('throttle:10,1')
        ->name('suggestions.revise');
});
