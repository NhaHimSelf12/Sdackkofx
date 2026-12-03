<?php

namespace App\Http\Controllers;

use App\Models\NewsItem;
use App\Services\NewsAnalysisService;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    public function index(Request $request, NewsAnalysisService $newsService)
    {
        // Automatically refresh daily XAUUSD & macro news if stale
        $newsService->ensureFresh();

        $news = NewsItem::query()
            ->when($request->query('sentiment'), fn ($q, $s) => $q->where('sentiment', $s))
            ->when($request->query('impact'), fn ($q, $i) => $q->where('impact', $i))
            ->when($request->query('symbol'), fn ($q, $sym) => $q->whereJsonContains('symbols', strtoupper($sym)))
            ->orderByDesc('published_at')
            ->paginate(15)
            ->withQueryString();

        return view('news.index', compact('news'));
    }

    public function refresh(NewsAnalysisService $newsService)
    {
        $count = $newsService->refresh(true);

        if ($count > 0) {
            return back()->with('success', "News updated: {$count} daily market & XAUUSD headlines fetched.");
        }

        return back()->with('warning', 'Could not reach external news feeds right now. Showing latest cached headlines.');
    }
}
