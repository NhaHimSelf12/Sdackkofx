<?php

namespace App\Http\Controllers;

use App\Models\Market;
use Illuminate\Http\Request;

class MarketController extends Controller
{
    public function index(Request $request)
    {
        $watchlistIds = $request->user()
            ? $request->user()->watchlistMarkets()->pluck('markets.id')->all()
            : [];

        $markets = Market::withCount(['signals as active_signals_count' => fn ($q) => $q->where('status', 'active')->where('strategy', '!=', 'TECH')])
            ->orderBy('category')
            ->orderBy('symbol')
            ->get()
            ->groupBy('category');

        return view('markets.index', compact('markets', 'watchlistIds'));
    }

    public function show(Request $request, Market $market)
    {
        $market->load([
            'trendlines',
            'signals' => fn ($q) => $q->where('strategy', '!=', 'TECH')->latest()->take(10),
        ]);

        $inWatchlist = $request->user()
            ? $request->user()->watchlistMarkets()->whereKey($market->id)->exists()
            : false;

        return view('markets.show', compact('market', 'inWatchlist'));
    }
}
