<?php

namespace App\Http\Controllers;

use App\Models\NewsItem;
use App\Services\NewsAnalysisService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NewsController extends Controller
{
    public function index(Request $request, NewsAnalysisService $newsService)
    {
        try {
            $newsService->ensureFresh();
        } catch (\Throwable $e) {
            Log::warning('Auto news refresh skipped: '.$e->getMessage());
        }

        $news = NewsItem::query()
            ->when($request->query('sentiment'), fn ($q, $s) => $q->where('sentiment', $s))
            ->when($request->query('impact'), fn ($q, $i) => $q->where('impact', $i))
            ->when($request->query('symbol'), fn ($q, $sym) => $q->whereJsonContains('symbols', strtoupper($sym)))
            ->when($request->query('source'), fn ($q, $src) => $q->where('source', $src))
            ->orderByDesc('published_at')
            ->paginate(15)
            ->withQueryString();

        return view('news.index', compact('news'));
    }

    public function refresh(NewsAnalysisService $newsService)
    {
        @set_time_limit(60);

        try {
            $count = $newsService->refresh(true);

            if ($count > 0) {
                return back()->with('success', "News updated: {$count} Forex Factory & XAUUSD market items fetched.");
            }

            return back()->with('warning', 'Could not reach external news feeds right now. Showing latest cached headlines.');
        } catch (\Throwable $e) {
            Log::error('News refresh failed: '.$e->getMessage());

            return back()->with('warning', 'News feed temporarily unavailable. Showing cached headlines.');
        }
    }
}
