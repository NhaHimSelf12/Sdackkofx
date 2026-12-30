<?php

namespace App\Services;

use App\Models\Market;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * AI market analysis.
 *
 * With OPENAI_API_KEY set, an LLM writes the analysis summary from computed
 * technical facts. Without it, the built-in technical engine produces the
 * bias, confidence, key levels and a readable summary on its own.
 */
class AiMarketAnalysisService
{
    /**
     * @param array<int, array{time:int, open:float, high:float, low:float, close:float}> $candles
     * @return array{bias:string, confidence:int, summary:string, key_levels:array}
     */
    public function analyze(Market $market, array $candles): array
    {
        $facts = $this->technicalFacts($candles);

        $emaBullish = $facts['ema_fast'] > $facts['ema_slow'];

        if ($emaBullish) {
            $bias = ($facts['rsi'] > 68 || $facts['rsi'] < 45 || $facts['price'] < $facts['ema_fast'] || $facts['structure'] === 'bearish') ? 'neutral' : 'bullish';
        } else {
            $bias = ($facts['rsi'] < 32 || $facts['rsi'] > 55 || $facts['price'] > $facts['ema_fast'] || $facts['structure'] === 'bullish') ? 'neutral' : 'bearish';
        }

        $confidence = (int) min(95, max(
            35,
            50
            + abs($facts['ema_gap_pct']) * 900
            + ($facts['structure'] === $bias ? 15 : -10)
        ));

        $summary = $this->llmSummary($market, $facts, $bias)
            ?? $this->heuristicSummary($market, $facts, $bias, $confidence);

        return [
            'bias' => $bias,
            'confidence' => $confidence,
            'summary' => $summary,
            'details' => $this->details($facts, $bias, $confidence),
            'key_levels' => [
                'support' => $facts['supports'],
                'resistance' => $facts['resistances'],
            ],
        ];
    }

    /**
     * Structured checklist used by the terminal so traders can see WHY
     * the engine holds the current bias.
     */
    private function details(array $facts, string $bias, int $confidence): array
    {
        $trendUp = $facts['ema_fast'] > $facts['ema_slow'];
        $rsi = $facts['rsi'];
        $rsiState = $rsi > 68 ? 'overbought' : ($rsi < 32 ? 'oversold' : 'healthy');

        $verdict = match (true) {
            $bias === 'bullish' && $confidence >= 70 => 'Clear BUY environment — EMA20 > EMA50, bullish swing structure, and healthy RSI.',
            $bias === 'bearish' && $confidence >= 70 => 'Clear SELL environment — EMA20 < EMA50, bearish swing structure, and healthy RSI.',
            $bias === 'neutral' => 'No clear edge right now — mixed trend/structure or stretched RSI. Staying flat is disciplined.',
            default => ucfirst($bias) . ' bias with moderate conviction — wait for an SMC/ICT/MSNR pullback trigger.',
        };

        $atrPct = $facts['price'] > 0 ? ($facts['atr'] / $facts['price']) * 100 : 0;

        return [
            'checks' => [
                ['label' => 'Trend', 'value' => $trendUp ? 'Up · EMA20 above EMA50' : 'Down · EMA20 below EMA50', 'state' => $trendUp ? 'up' : 'down'],
                ['label' => 'Momentum', 'value' => sprintf('RSI %.0f · %s', $rsi, $rsiState), 'state' => $rsiState === 'healthy' ? ($trendUp ? 'up' : 'down') : 'warn'],
                ['label' => 'Structure', 'value' => ucfirst($facts['structure']) . ' swing structure', 'state' => $facts['structure'] === 'bullish' ? 'up' : ($facts['structure'] === 'bearish' ? 'down' : 'warn')],
                ['label' => 'Volatility', 'value' => sprintf('ATR14 %.2f%%', $atrPct), 'state' => $atrPct >= 0.08 ? 'info' : 'warn'],
                ['label' => 'Key levels', 'value' => sprintf('S %s · R %s', $facts['supports'][0] ?? 'n/a', $facts['resistances'][0] ?? 'n/a'), 'state' => 'info'],
            ],
            'verdict' => $verdict,
        ];
    }

    /** Compute indicator facts used by both the LLM and the fallback engine. */
    private function technicalFacts(array $candles): array
    {
        $closes = array_column($candles, 'close');
        $lows = array_column($candles, 'low');
        $highs = array_column($candles, 'high');

        $emaFast = $this->ema($closes, 20);
        $emaSlow = $this->ema($closes, 50);
        $last = end($closes);

        // Swing-based structure: compare last two swing highs/lows
        [$swingHighs, $swingLows] = $this->swings($candles);
        $structure = 'neutral';
        if (count($swingHighs) >= 2 && count($swingLows) >= 2) {
            $hh = end($swingHighs)['price'] > prev($swingHighs)['price'];
            $hl = end($swingLows)['price'] > prev($swingLows)['price'];
            $structure = $hh && $hl ? 'bullish' : (!$hh && !$hl ? 'bearish' : 'neutral');
        }

        return [
            'price' => $last,
            'ema_fast' => $emaFast,
            'ema_slow' => $emaSlow,
            'ema_gap_pct' => $emaSlow != 0.0 ? ($emaFast - $emaSlow) / $emaSlow : 0,
            'rsi' => $this->rsi($closes, 14),
            'atr' => $this->atr($candles, 14),
            'structure' => $structure,
            'supports' => collect($swingLows)->sortByDesc('time')->take(3)->pluck('price')->map(fn($p) => round($p, 5))->values()->all(),
            'resistances' => collect($swingHighs)->sortByDesc('time')->take(3)->pluck('price')->map(fn($p) => round($p, 5))->values()->all(),
            'range_high' => max($highs),
            'range_low' => min($lows),
        ];
    }

    private function llmSummary(Market $market, array $facts, string $bias): ?string
    {
        $prompt = sprintf(
            'You are a professional forex analyst. Write a concise 2-3 sentence market analysis without financial disclaimers. ' .
            '%s (%s). Price %.5f, EMA20 %.5f, EMA50 %.5f, RSI %.1f, structure %s, bias %s, nearest support %s, nearest resistance %s.',
            $market->symbol,
            $market->name,
            $facts['price'],
            $facts['ema_fast'],
            $facts['ema_slow'],
            $facts['rsi'],
            $facts['structure'],
            $bias,
            $facts['supports'][0] ?? 'n/a',
            $facts['resistances'][0] ?? 'n/a'
        );

        $geminiKey = config('services.gemini.key');
        if ($geminiKey && !\Illuminate\Support\Facades\Cache::has('ai.gemini_cooldown')) {
            $models = array_values(array_unique(array_filter([
                (string) config('services.gemini.model', 'gemini-4-neon'),
                ...(array) config('services.gemini.vision_fallbacks', ['gemini-3.5-flash-lite', 'gemini-flash-lite-latest']),
            ])));
            $allFailed = true;
            foreach ($models as $model) {
                if (\Illuminate\Support\Facades\Cache::has("ai.gemini_cooldown.{$model}")) {
                    continue;
                }
                try {
                    $response = Http::timeout(6)
                        ->withHeaders(['x-goog-api-key' => $geminiKey])
                        ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                            'contents' => [
                                ['role' => 'user', 'parts' => [['text' => $prompt]]],
                            ],
                        ]);

                    if ($response->successful()) {
                        $text = $response->json('candidates.0.content.parts.0.text');
                        if (is_string($text) && trim($text) !== '') {
                            return trim($text);
                        }
                    }
                    if ($response->status() === 429) {
                        \Illuminate\Support\Facades\Cache::put("ai.gemini_cooldown.{$model}", true, now()->addMinutes(5));
                    }
                } catch (\Throwable $e) {
                    Log::warning("Gemini analysis failed ({$model})", ['error' => $e->getMessage()]);
                }
            }
            if ($allFailed) {
                \Illuminate\Support\Facades\Cache::put('ai.gemini_cooldown', true, now()->addMinutes(3));
            }
        }

        $openaiKey = config('forex.openai_key');
        if ($openaiKey && !\Illuminate\Support\Facades\Cache::has('ai.openai_cooldown')) {
            try {
                $response = Http::withToken($openaiKey)
                    ->timeout(6)
                    ->post('https://api.openai.com/v1/chat/completions', [
                        'model' => config('forex.openai_model', 'gpt-3.5-turbo'),
                        'messages' => [
                            ['role' => 'user', 'content' => $prompt],
                        ],
                        'max_tokens' => 160,
                    ]);

                if ($response->successful()) {
                    return $response->json('choices.0.message.content');
                }
                \Illuminate\Support\Facades\Cache::put('ai.openai_cooldown', true, now()->addMinutes(5));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Cache::put('ai.openai_cooldown', true, now()->addMinutes(5));
                Log::warning('OpenAI analysis failed, using fallback', ['error' => $e->getMessage()]);
            }
        }

        return null;
    }

    private function heuristicSummary(Market $market, array $facts, string $bias, int $confidence): string
    {
        $trend = $facts['ema_fast'] > $facts['ema_slow'] ? 'above' : 'below';
        $rsiState = $facts['rsi'] > 68 ? 'overbought' : ($facts['rsi'] < 32 ? 'oversold' : 'balanced');

        return sprintf(
            '%s is %s: EMA20 is %s EMA50 with %s market structure and RSI %.0f (%s). Watch support near %s and resistance near %s for the next %s opportunity.',
            $market->symbol,
            $bias,
            $trend,
            $facts['structure'],
            $facts['rsi'],
            $rsiState,
            $facts['supports'][0] ?? 'the range low',
            $facts['resistances'][0] ?? 'the range high',
            $bias === 'bearish' ? 'sell' : 'buy',
        );
    }

    private function atr(array $candles, int $period = 14): float
    {
        $n = count($candles);
        if ($n < 2) {
            return 0.0;
        }
        $start = max(1, $n - $period);
        $sum = 0.0;
        $count = 0;
        for ($i = $start; $i < $n; $i++) {
            $high = (float) $candles[$i]['high'];
            $low = (float) $candles[$i]['low'];
            $prevClose = (float) $candles[$i - 1]['close'];
            $sum += max($high - $low, abs($high - $prevClose), abs($low - $prevClose));
            $count++;
        }

        return $sum / max(1, $count);
    }

    private function ema(array $values, int $period): float
    {
        $k = 2 / ($period + 1);
        $ema = $values[0] ?? 0.0;
        foreach ($values as $v) {
            $ema = $v * $k + $ema * (1 - $k);
        }

        return $ema;
    }

    private function rsi(array $closes, int $period = 14): float
    {
        $gains = $losses = [];
        for ($i = 1; $i < count($closes); $i++) {
            $diff = $closes[$i] - $closes[$i - 1];
            $gains[] = max($diff, 0);
            $losses[] = max(-$diff, 0);
        }
        $gains = array_slice($gains, -$period);
        $losses = array_slice($losses, -$period);
        $avgGain = array_sum($gains) / max(1, count($gains));
        $avgLoss = array_sum($losses) / max(1, count($losses));

        if ($avgLoss == 0.0) {
            return 100.0;
        }

        return 100 - (100 / (1 + $avgGain / $avgLoss));
    }

    /**
     * Detect swing highs/lows with a simple fractal window.
     *
     * @return array{0: array<int, array{time:int, price:float}>, 1: array<int, array{time:int, price:float}>}
     */
    public function swings(array $candles, int $window = 5): array
    {
        $highs = $lows = [];
        $n = count($candles);
        for ($i = $window; $i < $n - $window; $i++) {
            $isHigh = $isLow = true;
            for ($j = $i - $window; $j <= $i + $window; $j++) {
                if ($j === $i) {
                    continue;
                }
                if ($j < $i ? $candles[$j]['high'] >= $candles[$i]['high'] : $candles[$j]['high'] > $candles[$i]['high']) {
                    $isHigh = false;
                }
                if ($j < $i ? $candles[$j]['low'] <= $candles[$i]['low'] : $candles[$j]['low'] < $candles[$i]['low']) {
                    $isLow = false;
                }
            }
            if ($isHigh) {
                $highs[] = ['time' => $candles[$i]['time'], 'price' => $candles[$i]['high']];
            }
            if ($isLow) {
                $lows[] = ['time' => $candles[$i]['time'], 'price' => $candles[$i]['low']];
            }
        }

        return [$highs, $lows];
    }
}
