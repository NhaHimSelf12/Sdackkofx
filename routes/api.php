<?php

use App\Http\Controllers\Api\ChartDataController;
use App\Http\Controllers\Api\ChatbotController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::post('/chatbot', [ChatbotController::class, 'respond'])
    ->middleware('throttle:20,1')
    ->name('api.chatbot');

Route::prefix('markets/{market:symbol}')->middleware('throttle:60,1')->group(function () {
    Route::get('/candles', [ChartDataController::class, 'candles'])->name('api.candles');
    Route::get('/trendlines', [ChartDataController::class, 'trendlines'])->name('api.trendlines');
    Route::get('/analysis', [ChartDataController::class, 'analysis'])->name('api.analysis');
});

$verifyCron = function (Request $request): bool {
    $secret = (string) config('services.cron.secret', '');
    $token = (string) ($request->header('X-Cron-Secret') ?: $request->query('token', ''));

    return $secret !== '' && hash_equals($secret, $token);
};

Route::get('/cron/scan', function (Request $request) use ($verifyCron) {
    if (! $verifyCron($request)) {
        return response('Unauthorized', 401);
    }

    $symbol = strtoupper(trim((string) $request->query('symbol', 'XAUUSD')));
    $params = $symbol === 'ALL' ? [] : ['symbol' => $symbol];
    Artisan::call('forex:scan', $params);

    return response()->json(['status' => 'success', 'symbol' => $symbol]);
});

Route::get('/cron/track', function (Request $request) use ($verifyCron) {
    if (! $verifyCron($request)) {
        return response('Unauthorized', 401);
    }
    Artisan::call('forex:track-signals');

    return response()->json(['status' => 'success']);
});

Route::get('/cron/ea-run', function (Request $request) use ($verifyCron) {
    if (! $verifyCron($request)) {
        return response('Unauthorized', 401);
    }
    Artisan::call('forex:ea-run');

    return response()->json(['status' => 'success']);
});
