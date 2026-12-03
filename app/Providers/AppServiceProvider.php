<?php

namespace App\Providers;

use App\Models\Market;
use App\Models\Signal;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        View::composer('layouts.app', function ($view) {
            $terminalMarket = null;
            $recentSignals = collect();

            try {
                if (Schema::hasTable('markets')) {
                    $terminalMarket = Market::where('symbol', 'XAUUSD')->first() ?? Market::first();
                }
                if (Schema::hasTable('signals')) {
                    $recentSignals = Signal::with('market')
                        ->where('status', 'active')
                        ->where('strategy', '!=', 'TECH')
                        ->latest('generated_at')
                        ->take(5)
                        ->get();
                }
            } catch (\Throwable $e) {
                // Ignore during early boot/migrations
            }

            $view->with([
                'navTerminalMarket' => $terminalMarket,
                'navRecentSignals' => $recentSignals,
            ]);
        });
    }
}
