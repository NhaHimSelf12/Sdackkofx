<?php

namespace App\Http\Controllers;

use App\Models\Market;
use App\Models\Signal;
use App\Services\SignalEngine;
use App\Services\TelegramService;
use Illuminate\Http\Request;

class SignalScanController extends Controller
{
    public function __invoke(Request $request, SignalEngine $engine, TelegramService $telegram, \App\Services\NewsAnalysisService $newsService)
    {
        $created = 0;
        $demo = [];
        $allSignals = collect();
        $breakdown = [];

        // Keep daily XAUUSD & macro news fresh alongside signal refresh
        $newsService->ensureFresh();

        // Expire any legacy TECH signals
        Signal::where('strategy', 'TECH')->where('status', 'active')->update(['status' => 'expired']);

        $symbolInput = strtoupper(trim((string) $request->input('symbol', '')));
        $symbols = $symbolInput !== '' && $symbolInput !== 'ALL'
            ? [$symbolInput]
            : ['XAUUSD', 'BTCUSD', 'EURUSD'];

        $markets = Market::whereIn('symbol', $symbols)->get();

        foreach ($markets as $market) {
            $signals = $engine->scan($market, config('forex.default_timeframe', 'H1'), true);
            $count = count($signals);
            $created += $count;
            $allSignals = $allSignals->merge($signals);
            $market->refresh();

            if ($market->data_status === 'demo') {
                $demo[] = $market->symbol;
            } else {
                $primary = collect($signals)->firstWhere('is_primary', true) ?? ($signals[0] ?? null);
                $breakdown[] = $primary
                    ? sprintf('%s (%s %s %d%%)', $market->symbol, strtoupper($primary->direction), $primary->strategy, $primary->confidence)
                    : sprintf('%s (No setup · %s)', $market->symbol, strtoupper($market->ai_bias ?? 'neutral'));
            }
        }

        // Send XAUUSD signals to Telegram (ONLY IF ADMIN)
        $telegramSignals = $allSignals->filter(fn ($signal) => strtoupper($signal->market->symbol ?? '') === 'XAUUSD');
        if ($telegramSignals->isNotEmpty() && auth()->check() && auth()->user()->isAdmin()) {
            $telegram->sendSignals($telegramSignals);
        }

        $message = "Signal scan complete (SMC · ICT · MSNR): {$created} active setups generated.";
        if ($breakdown !== []) {
            $message .= ' Summary: '.implode(', ', $breakdown).'.';
        }
        if ($demo !== []) {
            $message .= ' Skipped demo feeds: '.implode(', ', $demo).'.';
        }

        return back()->with($demo ? 'warning' : 'success', $message);
    }
}
