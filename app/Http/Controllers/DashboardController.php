<?php

namespace App\Http\Controllers;

use App\Models\Market;
use App\Models\NewsItem;
use App\Models\Signal;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        Signal::where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $markets = Market::orderBy('symbol')->get();
        $watchlistIds = $request->user()
            ? $request->user()->watchlistMarkets()->pluck('markets.id')->all()
            : [];

        $signals = Signal::with('market')
            ->where('status', 'active')
            ->where('strategy', '!=', 'TECH')
            ->orderByDesc('is_primary')
            ->orderByDesc('confidence')
            ->take(8)
            ->get();

        $news = NewsItem::orderByDesc('published_at')->take(6)->get();

        $activeBase = Signal::where('status', 'active')->where('strategy', '!=', 'TECH');
        $stats = [
            'markets' => $markets->count(),
            'active_signals' => (clone $activeBase)->count(),
            'buy_signals' => (clone $activeBase)->where('direction', 'buy')->count(),
            'sell_signals' => (clone $activeBase)->where('direction', 'sell')->count(),
            'bullish_markets' => $markets->where('ai_bias', 'bullish')->count(),
            'bearish_markets' => $markets->where('ai_bias', 'bearish')->count(),
        ];

        return view('dashboard', compact('markets', 'watchlistIds', 'signals', 'news', 'stats'));
    }
}
