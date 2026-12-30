<?php

namespace App\Http\Controllers;

use App\Models\ChartAnalysis;
use App\Models\Market;
use App\Models\Signal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class SignalController extends Controller
{
    public function index(Request $request)
    {
        Signal::where('status', 'active')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $signals = Signal::with('market')
            ->where('strategy', '!=', 'TECH')
            ->when($request->query('direction'), fn ($q, $d) => $q->where('direction', $d))
            ->when($request->query('strategy'), fn ($q, $s) => $q->where('strategy', strtoupper($s)))
            ->when($request->query('market'), fn ($q, $sym) => $q->whereHas('market', fn ($m) => $m->where('symbol', strtoupper($sym))))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->where('status', 'active'))
            ->orderByDesc('is_primary')
            ->orderByDesc('generated_at')
            ->orderByDesc('confidence')
            ->paginate(20)
            ->withQueryString();

        $markets = Market::orderBy('symbol')->get(['id', 'symbol', 'name']);

        $recentAnalyses = collect();
        $activeAnalysis = null;
        if (Schema::hasTable('chart_analyses')) {
            $user = $request->user();
            $analysisQuery = ChartAnalysis::with(['market', 'signal'])
                ->when($user && ! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
                ->latest();

            $recentAnalyses = (clone $analysisQuery)->take(6)->get();

            $requestedId = (int) ($request->query('analysis') ?: session('vision_analysis_id', 0));
            if ($requestedId > 0) {
                $activeAnalysis = (clone $analysisQuery)->whereKey($requestedId)->first();
            }
            if (! $activeAnalysis && $recentAnalyses->isNotEmpty() && ($request->has('analysis') || session()->has('vision_analysis_id'))) {
                $activeAnalysis = $recentAnalyses->first();
            }
        }

        return view('signals.index', compact('signals', 'markets', 'recentAnalyses', 'activeAnalysis'));
    }
}
