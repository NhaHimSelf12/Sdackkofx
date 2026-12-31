<?php

namespace App\Services;

use App\Models\ChartAnalysis;
use App\Models\Market;
use App\Models\Signal;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Senior Institutional Multimodal Vision Analyst & Chart Markup Engine.
 *
 * Uses Gemini 4 Neon first, automatically falling back to full-strength
 * Gemini 3 Flash Preview (with Deep Thinking) when gemini-4-neon is
 * quota-limited on the API key.
 *
 * Produces:
 * - Deep 5-part institutional analysis (Structure, Liquidity/OB/FVG, Pre-Entry Checklist, Entry Reason, Risk)
 * - Price-axis calibrated chart markups (Key Entry, Order Blocks, FVGs, BOS/CHoCH, Trendlines, SL/TP1-3, Projected Path Arrow)
 * - Active Signal dropped into Neon PostgreSQL when a valid directional plan exists
 */
class GeminiVisionSignalService
{
    private const SYMBOL_ALIASES = [
        'GOLD' => 'XAUUSD',
        'XAU' => 'XAUUSD',
        'XAU/USD' => 'XAUUSD',
        'XAUUSD' => 'XAUUSD',
        'SILVER' => 'XAGUSD',
        'XAG' => 'XAGUSD',
        'XAG/USD' => 'XAGUSD',
        'XAGUSD' => 'XAGUSD',
        'BITCOIN' => 'BTCUSD',
        'BTC' => 'BTCUSD',
        'BTC/USD' => 'BTCUSD',
        'BTCUSDT' => 'BTCUSD',
        'BTC/USDT' => 'BTCUSD',
        'BTCUSD' => 'BTCUSD',
        'ETH' => 'ETHUSD',
        'ETH/USD' => 'ETHUSD',
        'ETHUSDT' => 'ETHUSD',
        'ETHUSD' => 'ETHUSD',
        'EUR/USD' => 'EURUSD',
        'EURUSD' => 'EURUSD',
        'GBP/USD' => 'GBPUSD',
        'GBPUSD' => 'GBPUSD',
        'USD/JPY' => 'USDJPY',
        'USDJPY' => 'USDJPY',
        'AUD/USD' => 'AUDUSD',
        'AUDUSD' => 'AUDUSD',
        'USD/CAD' => 'USDCAD',
        'USDCAD' => 'USDCAD',
        'DOW' => 'US30',
        'DJI' => 'US30',
        'US30' => 'US30',
    ];

    public function __construct(
        private ImgBBService $imgbb,
    ) {}

    /**
     * Analyze any uploaded image with Gemini Vision (Deep Thinking),
     * generate calibrated chart markups, drop an active Signal when directional,
     * and persist the full ChartAnalysis record in Neon PostgreSQL.
     */
    public function analyzeAndStore(
        UploadedFile $file,
        ?string $preferredSymbol = null,
        ?string $userNote = null,
        ?User $user = null,
    ): ChartAnalysis {
        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey === '') {
            throw new \RuntimeException('GEMINI_API_KEY is not configured. Please add your Gemini API key in .env.');
        }

        [$mimeType, $base64Data, $previewDataUri] = $this->prepareImagePayload($file);

        $markets = Market::orderBy('symbol')->get();
        $preferred = strtoupper(trim((string) $preferredSymbol));
        if ($preferred === 'AUTO') {
            $preferred = '';
        }

        $prompt = $this->buildPrompt($markets, $preferred, $userNote);
        [$parsed, $modelUsed, $fallbackNotice] = $this->callGeminiVision($apiKey, $mimeType, $base64Data, $prompt);

        $imageType = in_array(strtolower((string) ($parsed['image_type'] ?? '')), ['chart', 'news', 'other'], true)
            ? strtolower((string) $parsed['image_type'])
            : 'other';

        $direction = strtolower(trim((string) ($parsed['direction'] ?? 'neutral')));
        if (! in_array($direction, ['buy', 'sell', 'neutral'], true)) {
            $direction = 'neutral';
        }

        $execution = strtolower(trim((string) ($parsed['execution'] ?? 'now')));
        if (! in_array($execution, ['now', 'limit', 'wait'], true)) {
            $execution = $direction === 'neutral' ? 'wait' : 'now';
        }

        $concept = strtoupper(trim((string) ($parsed['concept'] ?? ($imageType === 'news' ? 'NEWS' : 'SMC'))));
        if ($concept === '' || strlen($concept) > 20) {
            $concept = $imageType === 'news' ? 'NEWS' : 'SMC';
        }

        $rawSymbol = strtoupper(trim((string) ($parsed['detected_symbol'] ?? '')));
        $resolvedSymbol = $this->normalizeSymbol($preferred !== '' ? $preferred : $rawSymbol);
        $market = $this->resolveMarket($markets, $resolvedSymbol, $imageType, $direction);
        $finalSymbol = $market?->symbol ?? ($resolvedSymbol !== '' ? $resolvedSymbol : ($rawSymbol !== '' ? $rawSymbol : null));

        $timeframe = strtoupper(trim((string) ($parsed['timeframe'] ?? '')));
        if ($timeframe === '' || strlen($timeframe) > 16) {
            $timeframe = $imageType === 'news' ? 'NEWS' : 'H1';
        }

        $confidence = (int) round((float) ($parsed['confidence'] ?? ($direction === 'neutral' ? 50 : 75)));
        $confidence = max(0, min(100, $confidence));

        $reasonKm = trim((string) ($parsed['entry_reason_km'] ?? ''));
        $reasonEn = trim((string) ($parsed['entry_reason_en'] ?? ''));
        $combinedReason = $this->formatBilingualReason($reasonKm, $reasonEn, (string) ($parsed['summary'] ?? ''));

        $observations = $parsed['key_observations'] ?? [];
        if (! is_array($observations)) {
            $observations = $observations ? [(string) $observations] : [];
        }
        $observations = array_values(array_filter(array_map(fn ($item) => trim((string) $item), $observations)));

        $headline = trim((string) ($parsed['headline'] ?? ''));
        if ($headline === '') {
            $headline = $direction !== 'neutral' && $finalSymbol
                ? sprintf('%s %s · %s', strtoupper($direction), $finalSymbol, $concept)
                : 'Gemini Vision Image Analysis';
        }
        $headline = mb_substr($headline, 0, 240);

        $riskWarning = trim((string) ($parsed['risk_warning'] ?? ''));

        // Build validated trade plan levels when directional + market is known
        $plan = null;
        if (in_array($direction, ['buy', 'sell'], true) && $market !== null) {
            $plan = $this->buildValidatedPlan($market, $direction, $parsed, $imageType);
        }

        // Sanitize calibrated chart markup annotations & structured institutional breakdown
        $chartAnnotations = $this->sanitizeChartAnnotations(
            $parsed['chart_annotations'] ?? null,
            $imageType,
            $direction,
            $execution,
            $plan,
            $finalSymbol,
            $timeframe,
            $market?->precision() ?? 2,
        );

        $analysisBreakdown = $this->sanitizeAnalysisBreakdown(
            $parsed['analysis_breakdown'] ?? null,
            $direction,
            $execution,
            $fallbackNotice,
        );

        // Host screenshot on ImgBB when configured, otherwise keep clean preview thumbnail
        $imageUrl = null;
        try {
            $imageUrl = $this->imgbb->upload($file);
        } catch (\Throwable $e) {
            Log::warning('Chart screenshot ImgBB upload skipped: '.$e->getMessage());
        }
        if (! $imageUrl) {
            $imageUrl = $previewDataUri;
        }

        // Drop active Signal into signals table (Neon PostgreSQL) when a valid BUY/SELL plan exists
        $signal = null;
        if ($plan !== null && $market !== null) {
            $market->signals()
                ->where('strategy', 'GEMINI')
                ->where('status', 'active')
                ->update(['status' => 'expired']);

            $execTag = $execution === 'limit' ? 'LIMIT' : 'NOW';
            $signalNote = sprintf(
                '[%s · %s · %s] %s',
                $execTag,
                $imageType === 'news' ? 'NEWS' : $concept,
                strtoupper($modelUsed),
                $combinedReason
            );

            $signal = Signal::create([
                'market_id' => $market->id,
                'strategy' => 'GEMINI',
                'direction' => $direction,
                'timeframe' => $timeframe,
                'entry' => $plan['entry'],
                'stop_loss' => $plan['stop_loss'],
                'tp1' => $plan['tp1'],
                'tp2' => $plan['tp2'],
                'take_profit' => $plan['take_profit'],
                'risk_reward' => $plan['risk_reward'],
                'confidence' => max(55, $confidence),
                'status' => 'active',
                'is_primary' => true,
                'data_source' => $modelUsed,
                'data_status' => 'ai_vision',
                'feed_price' => $chartAnnotations['current_price'] ?? ($market->price ?: $plan['entry']),
                'generated_at' => now(),
                'expires_at' => now()->addHours(4),
                'note' => $signalNote,
            ]);
        }

        return ChartAnalysis::create([
            'user_id' => $user?->id,
            'market_id' => $market?->id,
            'signal_id' => $signal?->id,
            'image_url' => $imageUrl,
            'image_type' => $imageType,
            'detected_symbol' => $finalSymbol,
            'timeframe' => $timeframe,
            'direction' => $direction,
            'execution' => $execution,
            'strategy' => $signal ? 'GEMINI' : $concept,
            'entry' => $plan['entry'] ?? null,
            'stop_loss' => $plan['stop_loss'] ?? null,
            'tp1' => $plan['tp1'] ?? null,
            'tp2' => $plan['tp2'] ?? null,
            'take_profit' => $plan['take_profit'] ?? null,
            'risk_reward' => $plan['risk_reward'] ?? null,
            'confidence' => $confidence,
            'headline' => $headline,
            'entry_reason' => $combinedReason,
            'key_observations' => $observations,
            'chart_annotations' => $chartAnnotations,
            'analysis_breakdown' => $analysisBreakdown,
            'risk_warning' => $riskWarning !== '' ? $riskWarning : null,
            'model_used' => $modelUsed,
            'user_note' => $userNote ? trim($userNote) : null,
        ]);
    }

    /**
     * Call Gemini 4 Neon first, then prioritize full-strength Gemini 3 Flash Preview (with Deep Thinking)
     * before lighter fallback models if quota/capacity blocks a model.
     *
     * @return array{0: array<string, mixed>, 1: string, 2: ?string}
     */
    private function callGeminiVision(string $apiKey, string $mimeType, string $base64Data, string $prompt): array
    {
        $primary = trim((string) config('services.gemini.vision_model', 'gemini-4-neon')) ?: 'gemini-4-neon';
        $fallbacks = (array) config('services.gemini.vision_fallbacks', [
            'gemini-3-flash-preview',
            'gemini-3.5-flash',
            'gemini-3.8-flash',
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
        ]);

        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));
        $errors = [];
        $primaryFailureReason = null;

        foreach ($models as $index => $model) {
            $cooldownKey = "gemini.vision.cooldown.{$model}";
            if ($index < count($models) - 1 && Cache::has($cooldownKey)) {
                $cachedReason = (string) Cache::get($cooldownKey, 'recent 429 quota limit');
                if ($index === 0) {
                    $primaryFailureReason = $cachedReason;
                }
                $errors[] = "{$model}: cooldown ({$cachedReason})";
                continue;
            }

            try {
                $isThinkingModel = str_contains($model, 'neon') || str_contains($model, 'gemini-3-flash') || str_contains($model, 'pro');
                $genConfig = [
                    'responseMimeType' => 'application/json',
                    'temperature' => 0.2,
                    'maxOutputTokens' => 3200,
                ];
                if ($isThinkingModel) {
                    $genConfig['thinkingConfig'] = ['thinkingBudget' => 2048];
                }

                $timeout = $isThinkingModel ? 38 : 22;
                $payload = [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                [
                                    'inline_data' => [
                                        'mime_type' => $mimeType,
                                        'data' => $base64Data,
                                    ],
                                ],
                                [
                                    'text' => $prompt,
                                ],
                            ],
                        ],
                    ],
                    'generationConfig' => $genConfig,
                ];

                $response = Http::timeout($timeout)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);

                // If thinkingConfig isn't accepted by a model (HTTP 400), retry once without thinkingConfig
                if ($response->status() === 400 && isset($payload['generationConfig']['thinkingConfig'])) {
                    unset($payload['generationConfig']['thinkingConfig']);
                    $response = Http::timeout($timeout)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);
                }

                if ($response->successful()) {
                    $rawText = $this->extractTextFromResponse($response->json());
                    $parsed = $this->decodeJsonPayload($rawText);
                    if ($parsed !== null) {
                        $notice = null;
                        if ($index > 0 && $primaryFailureReason !== null) {
                            $notice = sprintf(
                                '%s មិនអាចប្រើបានលើ API Key បច្ចុប្បន្ន (%s) — ប្រព័ន្ធបានប្តូរដោយស្វ័យប្រវត្តិទៅ %s (Deep Analysis Mode) ដើម្បីវិភាគ និងគូស Chart ជូនអ្នក។',
                                strtoupper($primary),
                                $primaryFailureReason,
                                strtoupper($model)
                            );
                        }

                        return [$parsed, $model, $notice];
                    }

                    if ($rawText !== '') {
                        return [[
                            'image_type' => 'other',
                            'headline' => 'Gemini Vision Analysis',
                            'direction' => 'neutral',
                            'execution' => 'wait',
                            'confidence' => 60,
                            'entry_reason_km' => $rawText,
                            'entry_reason_en' => $rawText,
                            'key_observations' => [],
                        ], $model, null];
                    }

                    $errors[] = "{$model}: empty response";
                    continue;
                }

                $status = $response->status();
                $errMsg = (string) ($response->json('error.message') ?? "HTTP {$status}");
                $shortErr = $status === 429
                    ? 'HTTP 429 · Quota/Billing required on Google AI Studio'
                    : "HTTP {$status} · ".mb_substr($errMsg, 0, 90);

                if ($index === 0) {
                    $primaryFailureReason = $shortErr;
                }
                $errors[] = "{$model} ({$shortErr})";

                if ($status === 429) {
                    Cache::put($cooldownKey, $shortErr, now()->addMinutes(5));
                }

                Log::warning("Gemini Vision model {$model} failed", ['status' => $status, 'error' => $errMsg]);
            } catch (\Throwable $e) {
                $shortErr = mb_substr($e->getMessage(), 0, 100);
                if ($index === 0) {
                    $primaryFailureReason = $shortErr;
                }
                $errors[] = "{$model}: {$shortErr}";
                Log::warning("Gemini Vision model {$model} exception: ".$e->getMessage());
            }
        }

        throw new \RuntimeException(
            'Gemini Vision analysis is temporarily unavailable across all models. Details: '.implode(' | ', array_slice($errors, 0, 3))
        );
    }

    /**
     * Prepare high-clarity image bytes for AI vision + clean preview URI.
     *
     * @return array{0: string, 1: string, 2: ?string}
     */
    private function prepareImagePayload(UploadedFile $file): array
    {
        $realPath = $file->getRealPath();
        $rawBytes = $realPath ? @file_get_contents($realPath) : false;
        if ($rawBytes === false || $rawBytes === '') {
            throw new \RuntimeException('Unable to read the uploaded image file.');
        }

        $mime = strtolower((string) ($file->getMimeType() ?: ''));
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! str_starts_with($mime, 'image/')) {
            $mime = match ($ext) {
                'png' => 'image/png',
                'webp' => 'image/webp',
                'gif' => 'image/gif',
                'bmp' => 'image/bmp',
                'avif' => 'image/avif',
                'heic', 'heif' => 'image/heic',
                default => 'image/jpeg',
            };
        }

        $sendBytes = $rawBytes;
        $sendMime = $mime;
        $previewDataUri = null;

        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $img = @imagecreatefromstring($rawBytes);
            if ($img !== false) {
                $origW = imagesx($img);
                $origH = imagesy($img);

                if (strlen($rawBytes) > 2_500_000 || $mime === 'image/bmp') {
                    $maxW = 1600;
                    $target = $img;
                    if ($origW > $maxW) {
                        $newH = (int) round($origH * ($maxW / $origW));
                        $resized = imagecreatetruecolor($maxW, max(1, $newH));
                        imagecopyresampled($resized, $img, 0, 0, 0, 0, $maxW, max(1, $newH), $origW, $origH);
                        $target = $resized;
                    }
                    ob_start();
                    imagejpeg($target, null, 88);
                    $converted = ob_get_clean();
                    if ($target !== $img) {
                        imagedestroy($target);
                    }
                    if ($converted) {
                        $sendBytes = $converted;
                        $sendMime = 'image/jpeg';
                    }
                }

                // Higher-clarity fallback preview (up to 960px wide) so annotated chart stays sharp even without ImgBB
                $thumbW = min($origW, 960);
                $thumbH = max(1, (int) round($origH * ($thumbW / max(1, $origW))));
                $thumb = imagecreatetruecolor($thumbW, $thumbH);
                imagecopyresampled($thumb, $img, 0, 0, 0, 0, $thumbW, $thumbH, $origW, $origH);
                ob_start();
                imagejpeg($thumb, null, 80);
                $thumbBytes = ob_get_clean();
                imagedestroy($thumb);
                imagedestroy($img);
                if ($thumbBytes && strlen($thumbBytes) < 260_000) {
                    $previewDataUri = 'data:image/jpeg;base64,'.base64_encode($thumbBytes);
                }
            }
        }

        if ($previewDataUri === null && strlen($sendBytes) < 260_000) {
            $previewDataUri = "data:{$sendMime};base64,".base64_encode($sendBytes);
        }

        return [$sendMime, base64_encode($sendBytes), $previewDataUri];
    }

    private function buildPrompt($markets, string $preferredSymbol, ?string $userNote): string
    {
        $marketLines = $markets->map(function (Market $m) {
            $price = $m->price ? number_format((float) $m->price, $m->precision(), '.', '') : 'n/a';

            return "{$m->symbol} ({$m->name}, live ref price: {$price})";
        })->implode('; ');

        $preferredText = $preferredSymbol !== ''
            ? "Target market selected by trader: {$preferredSymbol}. Prioritize analyzing {$preferredSymbol} unless the screenshot explicitly displays another instrument."
            : 'Auto-detect the exact symbol and timeframe printed on the screenshot. For USD macro news (NFP, CPI, FOMC, PPI, GDP) with no chart shown, default to XAUUSD.';

        $noteText = $userNote && trim($userNote) !== ''
            ? 'Trader question / context: "'.trim($userNote).'"'
            : 'No extra note — inspect every detail directly from the screenshot.';

        return <<<PROMPT
You are SdachKoFX's Chief Institutional SMC / ICT / MSNR Chart Analyst & Macro Strategist.
Analyze the uploaded image with extreme discipline and precision — EXACTLY like a real professional trader marking up a chart before entering the market.

Available SdachKoFX markets & reference prices:
{$marketLines}

{$preferredText}
{$noteText}

=== STRICT WORKFLOW BEFORE GIVING ANY SIGNAL ===

CASE 1 — TRADING CHART SCREENSHOT ("image_type": "chart"):
Step 1 · READ THE REAL CHART CALIBRATION CAREFULLY:
  - Read the exact Symbol (e.g. XAUUSD, EURUSD, BTCUSD) and Timeframe (M1, M5, M15, M30, H1, H4, D1) printed on the chart.
  - Locate the EXACT candlestick plotting rectangle ("plot_box": {"x1", "y1", "x2", "y2"} in normalized 0..1000 image coordinates, excluding phone status bar, top menus, bottom axis/RSI, and the right-side price scale column!).
  - Read the EXACT top visible price ("visible_price_high") and bottom visible price ("visible_price_low") on the right Y-axis, PLUS the latest candle's current price ("current_price")! Never invent prices outside what is actually printed on the chart's Y-axis!

Step 2 · DEEP INSTITUTIONAL MARKET ANALYSIS (Think BEFORE deciding Buy or Sell!):
  - Market Structure: Identify swing highs/lows (HH/HL vs LH/LL), Break of Structure (BOS), Change of Character (CHoCH), and overall trend bias.
  - Liquidity & Manipulation: Identify Equal Highs/Lows (EQH/EQL), liquidity sweeps (stop hunts), and inducement.
  - Institutional POIs (Points of Interest): Find the strongest unmitigated Supply/Demand Order Block (OB), Fair Value Gap (FVG / Imbalance), Key Support/Resistance flip (MSNR), and active diagonal Trendline.

Step 3 · PRECISE KEY ENTRY & EXECUTION DISCIPLINE:
  - DO NOT chase extended price in the middle of nowhere!
  - If price has already impulsed away from the Order Block / FVG / Key S&R, set "execution": "limit" and place "entry" at the clean retracement POI (e.g. Order Block open/50% or FVG midpoint) with "entry_status": "WAIT_PULLBACK".
  - If price is CURRENTLY testing the OB/FVG/Key S&R with rejection or structure shift, set "execution": "now" with "entry_status": "READY_CONFIRM".
  - Stop Loss MUST sit safely beyond structural invalidation (above Supply OB / swing high for SELL; below Demand OB / swing low for BUY).
  - Targets TP1, TP2, TP3 (take_profit) MUST target real structural liquidity pools / swing highs-lows with R:R >= 1.5 (BUY: SL < Entry < TP1 < TP2 < TP3; SELL: SL > Entry > TP1 > TP2 > TP3).
  - Provide 3–4 concrete "entry_checklist" steps telling the trader exactly what confirmation to verify BEFORE entering!

Step 4 · DRAW FULL ANALYST MARKUPS ("chart_annotations"):
  - Include 1–3 high-conviction "zones" (Order Block / Supply / Demand / FVG) with real chart prices ("price_high", "price_low") and horizontal span ("x1", "x2" in 0..1000).
  - Include 2–4 crisp horizontal "levels" (BOS, CHoCH, Liquidity Sweep, Key Support/Resistance) with exact chart "price" and label.
  - Include 1–2 "trendlines" connecting actual swing highs or swing lows on the chart using normalized image coordinates ("x1","y1","x2","y2" in 0..1000).
  - Include "entry_marker": {"x": 0..1000} pointing where price is expected to hit Key Entry.
  - Include "price_path": 3–4 waypoints [{"x": 0..1000, "price": number}] drawing the projected arrow path: [current candle -> Key Entry zone -> TP1/mid -> TP3]!

CASE 2 — MAJOR NEWS / ECONOMIC DATA SCREENSHOT ("image_type": "news"):
  - Read Actual vs Forecast vs Previous & headline (NFP, CPI, FOMC, PPI, GDP, Forex Factory, Bloomberg).
  - Stronger US data / Hawkish Fed => Stronger USD => SELL XAUUSD / EURUSD. Weaker US data / Dovish Fed / Safe-haven war risk => BUY XAUUSD.
  - Set "timeframe": "NEWS", "concept": "NEWS", anchor Entry/SL/TP to the live reference price provided above, and explain the exact numbers in Khmer + English. Set "chart_annotations" to null.

CASE 3 — ANY OTHER IMAGE ("image_type": "other"):
  - Never refuse! Describe clearly what is in the image in both Khmer & English, answer any trader question, set "direction": "neutral" (unless a trade call is clearly implied), and set "chart_annotations" to null.

=== OUTPUT FORMAT ===
Return ONLY ONE valid JSON object (no markdown fences, no extra prose):
{
  "image_type": "chart | news | other",
  "headline": "Concise pro title (e.g. XAUUSD M30 Bearish Supply OB + BOS · Wait Pullback to SELL)",
  "detected_symbol": "XAUUSD",
  "timeframe": "M30",
  "concept": "SMC | ICT | MSNR | NEWS | GENERAL",
  "direction": "buy | sell | neutral",
  "execution": "limit | now | wait",
  "entry": 3510.50,
  "stop_loss": 3521.00,
  "tp1": 3496.00,
  "tp2": 3482.00,
  "take_profit": 3468.00,
  "confidence": 84,
  "entry_reason_km": "ការពន្យល់លម្អិតជាភាសាខ្មែរ អំពីមូលហេតុចូល Entry (រចនាសម្ព័ន្ធ, OB/FVG, Liquidity និងគោលដៅ TP)...",
  "entry_reason_en": "Detailed institutional rationale in English explaining structure, POI, and target...",
  "key_observations": [
    "Observation 1 with exact price levels read from the chart",
    "Observation 2 (Order Block / FVG / Liquidity sweep)",
    "Observation 3 (Momentum / Trendline / Risk-Reward)"
  ],
  "analysis_breakdown": {
    "market_bias": "BEARISH | BULLISH | RANGING",
    "entry_status": "WAIT_PULLBACK | READY_CONFIRM | NO_TRADE",
    "market_structure_km": "ពន្យល់រចនាសម្ព័ន្ធផ្សារ (BOS, CHoCH, Trend) ជាភាសាខ្មែរ...",
    "market_structure_en": "Clear market structure analysis in English...",
    "liquidity_and_zones_km": "ពន្យល់តំបន់ Order Block, FVG, Liquidity Sweep និង Key Level ជាភាសាខ្មែរ...",
    "liquidity_and_zones_en": "Clear liquidity and institutional POI analysis in English...",
    "entry_checklist": [
      "1. រង់ចាំតម្លៃឡើង/ចុះមកប៉ះ Key Entry Zone ... (Wait for price to tap Key Entry Zone...)",
      "2. រង់ចាំទៀនបដិសេធ Rejection Wick / CHoCH លើ M5-M15 មុនចូល",
      "3. ដាក់ Stop Loss នៅក្រៅតំបន់ Invalidated និងកំណត់ Risk 0.5%–1%"
    ]
  },
  "chart_annotations": {
    "plot_box": { "x1": 25, "y1": 140, "x2": 825, "y2": 885 },
    "visible_price_high": 3558.00,
    "visible_price_low": 3455.00,
    "current_price": 3482.50,
    "zones": [
      { "type": "order_block", "label": "SUPPLY OB", "price_high": 3516.00, "price_low": 3508.00, "x1": 340, "x2": 825 },
      { "type": "fvg", "label": "BEARISH FVG", "price_high": 3508.00, "price_low": 3499.00, "x1": 460, "x2": 825 }
    ],
    "levels": [
      { "type": "bos", "label": "BOS ↓ 3492.00", "price": 3492.00, "x1": 240, "x2": 720 },
      { "type": "liquidity", "label": "SSL TARGET 3468.00", "price": 3468.00, "x1": 320, "x2": 825 }
    ],
    "trendlines": [
      { "label": "Downtrend Line", "style": "bearish", "x1": 180, "y1": 220, "x2": 700, "y2": 640 }
    ],
    "entry_marker": { "x": 745, "label": "KEY ENTRY" },
    "price_path": [
      { "x": 660, "price": 3482.50 },
      { "x": 745, "price": 3510.50 },
      { "x": 815, "price": 3468.00 }
    ]
  },
  "risk_warning": "Invalidation level and discipline warning (Khmer + English)"
}
PROMPT;
    }

    /**
     * Extract ONLY final non-thought text parts from Gemini responses
     * (safely ignores internal thought parts when thinkingConfig is active).
     */
    private function extractTextFromResponse(?array $json): string
    {
        if (! $json) {
            return '';
        }
        $parts = $json['candidates'][0]['content']['parts'] ?? [];
        $chunks = [];
        foreach ($parts as $part) {
            if (! empty($part['thought'])) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $chunks[] = $part['text'];
            }
        }

        return trim(implode("\n", $chunks));
    }

    /** @return ?array<string, mixed> */
    private function decodeJsonPayload(string $text): ?array
    {
        $clean = trim($text);
        if ($clean === '') {
            return null;
        }

        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;
        $clean = trim($clean);

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            // Unwrap single-item array responses like [ { ... } ]
            if (array_is_list($decoded) && isset($decoded[0]) && is_array($decoded[0])) {
                return $decoded[0];
            }

            return $decoded;
        }

        $start = strpos($clean, '{');
        $end = strrpos($clean, '}');
        if ($start !== false && $end !== false && $end > $start) {
            $decoded = json_decode(substr($clean, $start, $end - $start + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    private function normalizeSymbol(string $raw): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9\/]/', '', $raw) ?? '');
        if ($clean === '') {
            return '';
        }
        if (isset(self::SYMBOL_ALIASES[$clean])) {
            return self::SYMBOL_ALIASES[$clean];
        }
        $noSlash = str_replace('/', '', $clean);

        return self::SYMBOL_ALIASES[$noSlash] ?? $noSlash;
    }

    private function resolveMarket($markets, string $symbol, string $imageType, string $direction): ?Market
    {
        if ($symbol !== '') {
            $exact = $markets->first(fn (Market $m) => strtoupper($m->symbol) === $symbol);
            if ($exact) {
                return $exact;
            }
            $partial = $markets->first(fn (Market $m) => str_contains($symbol, strtoupper($m->symbol)) || str_contains(strtoupper($m->symbol), $symbol));
            if ($partial) {
                return $partial;
            }
        }

        if (in_array($direction, ['buy', 'sell'], true) && ($imageType === 'news' || $imageType === 'chart')) {
            return $markets->first(fn (Market $m) => strtoupper($m->symbol) === 'XAUUSD') ?? $markets->first();
        }

        return null;
    }

    /**
     * Validate AI-provided Entry/SL/TP or anchor cleanly to chart/market price if missing/malformed.
     *
     * @return ?array{entry:float, stop_loss:float, tp1:float, tp2:float, take_profit:float, risk_reward:float}
     */
    private function buildValidatedPlan(Market $market, string $direction, array $parsed, string $imageType): ?array
    {
        $entry = is_numeric($parsed['entry'] ?? null) ? (float) $parsed['entry'] : 0.0;
        $sl = is_numeric($parsed['stop_loss'] ?? null) ? (float) $parsed['stop_loss'] : 0.0;
        $tp = is_numeric($parsed['take_profit'] ?? null) ? (float) $parsed['take_profit'] : 0.0;
        $tp1 = is_numeric($parsed['tp1'] ?? null) ? (float) $parsed['tp1'] : 0.0;
        $tp2 = is_numeric($parsed['tp2'] ?? null) ? (float) $parsed['tp2'] : 0.0;

        if ($entry <= 0) {
            $chartCurr = $parsed['chart_annotations']['current_price'] ?? null;
            $entry = is_numeric($chartCurr) && (float) $chartCurr > 0
                ? (float) $chartCurr
                : (float) ($market->price ?? 0);
        }
        if ($entry <= 0) {
            return null;
        }

        $isBuy = $direction === 'buy';
        $validGeometry = $sl > 0 && $tp > 0 && ($isBuy
            ? ($sl < $entry && $tp > $entry)
            : ($sl > $entry && $tp < $entry));

        if (! $validGeometry) {
            [$slDist, $tpDist] = $this->defaultDistances($market, $entry);
            $sl = $isBuy ? $entry - $slDist : $entry + $slDist;
            $tp = $isBuy ? $entry + $tpDist : $entry - $tpDist;
        }

        $risk = abs($entry - $sl);
        $reward = abs($tp - $entry);
        if ($risk <= 0 || $reward <= 0) {
            return null;
        }

        $validTp1 = $tp1 > 0 && ($isBuy ? ($tp1 > $entry && $tp1 < $tp) : ($tp1 < $entry && $tp1 > $tp));
        $validTp2 = $tp2 > 0 && ($isBuy ? ($tp2 > $entry && $tp2 < $tp) : ($tp2 < $entry && $tp2 > $tp));

        if (! $validTp1) {
            $tp1 = $isBuy ? $entry + ($reward / 3) : $entry - ($reward / 3);
        }
        if (! $validTp2 || ($isBuy ? $tp2 <= $tp1 : $tp2 >= $tp1)) {
            $tp2 = $isBuy ? $entry + ($reward * 2 / 3) : $entry - ($reward * 2 / 3);
        }

        $precision = $market->precision();

        return [
            'entry' => round($entry, $precision),
            'stop_loss' => round($sl, $precision),
            'tp1' => round($tp1, $precision),
            'tp2' => round($tp2, $precision),
            'take_profit' => round($tp, $precision),
            'risk_reward' => round($reward / $risk, 2),
        ];
    }

    /**
     * Sanitize and enrich chart annotation coordinates so the HD Canvas Annotator
     * always draws crisp, calibrated OB/FVG/BOS/Trendlines/Key Entry/SL/TP markups on charts.
     *
     * @return ?array<string, mixed>
     */
    private function sanitizeChartAnnotations(
        mixed $raw,
        string $imageType,
        string $direction,
        string $execution,
        ?array $plan,
        ?string $symbol,
        string $timeframe,
        int $precision,
    ): ?array {
        if ($imageType !== 'chart' && ! is_array($raw)) {
            return null;
        }
        $data = is_array($raw) ? $raw : [];

        $clampCoord = static fn (mixed $v, float $default): float => is_numeric($v)
            ? max(0.0, min(1000.0, (float) $v))
            : $default;

        $pb = is_array($data['plot_box'] ?? null) ? $data['plot_box'] : [];
        $x1 = $clampCoord($pb['x1'] ?? null, 30.0);
        $y1 = $clampCoord($pb['y1'] ?? null, 110.0);
        $x2 = $clampCoord($pb['x2'] ?? null, 845.0);
        $y2 = $clampCoord($pb['y2'] ?? null, 880.0);
        if ($x2 <= $x1 + 100) {
            $x1 = 30.0;
            $x2 = 845.0;
        }
        if ($y2 <= $y1 + 100) {
            $y1 = 110.0;
            $y2 = 880.0;
        }

        $pHigh = is_numeric($data['visible_price_high'] ?? null) ? (float) $data['visible_price_high'] : null;
        $pLow = is_numeric($data['visible_price_low'] ?? null) ? (float) $data['visible_price_low'] : null;
        $currPrice = is_numeric($data['current_price'] ?? null) ? (float) $data['current_price'] : null;

        // If AI omitted Y-axis bounds on a chart that has a trade plan, derive sensible padded bounds around the trade plan
        if (($pHigh === null || $pLow === null || $pHigh <= $pLow) && $plan !== null) {
            $vals = array_filter([$plan['entry'], $plan['stop_loss'], $plan['take_profit'], $currPrice], fn ($v) => is_numeric($v));
            $maxV = max($vals);
            $minV = min($vals);
            $pad = max(($maxV - $minV) * 0.28, $maxV * 0.002);
            $pHigh = round($maxV + $pad, $precision);
            $pLow = round($minV - $pad, $precision);
        }

        if ($pHigh === null || $pLow === null || $pHigh <= $pLow) {
            return null;
        }

        // Sanitize zones (Order Block / Supply / Demand / FVG)
        $zones = [];
        foreach ((array) ($data['zones'] ?? []) as $z) {
            if (! is_array($z)) {
                continue;
            }
            $zh = is_numeric($z['price_high'] ?? null) ? (float) $z['price_high'] : null;
            $zl = is_numeric($z['price_low'] ?? null) ? (float) $z['price_low'] : null;
            if ($zh === null || $zl === null) {
                continue;
            }
            if ($zl > $zh) {
                [$zl, $zh] = [$zh, $zl];
            }
            $zones[] = [
                'type' => strtolower(trim((string) ($z['type'] ?? 'order_block'))),
                'label' => mb_substr(trim((string) ($z['label'] ?? 'KEY ZONE')), 0, 32),
                'price_high' => round($zh, $precision),
                'price_low' => round($zl, $precision),
                'x1' => $clampCoord($z['x1'] ?? null, $x1 + ($x2 - $x1) * 0.35),
                'x2' => $clampCoord($z['x2'] ?? null, $x2),
            ];
            if (count($zones) >= 4) {
                break;
            }
        }

        // Ensure at least a Key Entry POI zone exists when we have a directional chart plan
        if ($zones === [] && $plan !== null) {
            $halfBand = abs($plan['entry'] - $plan['stop_loss']) * 0.25;
            $zones[] = [
                'type' => $direction === 'buy' ? 'demand' : 'supply',
                'label' => $direction === 'buy' ? 'KEY DEMAND OB' : 'KEY SUPPLY OB',
                'price_high' => round($plan['entry'] + $halfBand, $precision),
                'price_low' => round($plan['entry'] - $halfBand, $precision),
                'x1' => round($x1 + ($x2 - $x1) * 0.42, 1),
                'x2' => $x2,
            ];
        }

        // Sanitize horizontal structure/liquidity levels (BOS, CHoCH, Liquidity, Key S&R)
        $levels = [];
        foreach ((array) ($data['levels'] ?? []) as $lv) {
            if (! is_array($lv) || ! is_numeric($lv['price'] ?? null)) {
                continue;
            }
            $levels[] = [
                'type' => strtolower(trim((string) ($lv['type'] ?? 'key'))),
                'label' => mb_substr(trim((string) ($lv['label'] ?? 'KEY LEVEL')), 0, 34),
                'price' => round((float) $lv['price'], $precision),
                'x1' => $clampCoord($lv['x1'] ?? null, $x1 + ($x2 - $x1) * 0.2),
                'x2' => $clampCoord($lv['x2'] ?? null, $x2),
            ];
            if (count($levels) >= 5) {
                break;
            }
        }

        // Sanitize diagonal trendlines
        $trendlines = [];
        foreach ((array) ($data['trendlines'] ?? []) as $tl) {
            if (! is_array($tl)) {
                continue;
            }
            if (! is_numeric($tl['x1'] ?? null) || ! is_numeric($tl['y1'] ?? null) || ! is_numeric($tl['x2'] ?? null) || ! is_numeric($tl['y2'] ?? null)) {
                continue;
            }
            $trendlines[] = [
                'label' => mb_substr(trim((string) ($tl['label'] ?? 'TRENDLINE')), 0, 28),
                'style' => strtolower(trim((string) ($tl['style'] ?? ($direction === 'buy' ? 'bullish' : 'bearish')))),
                'x1' => $clampCoord($tl['x1'], $x1),
                'y1' => $clampCoord($tl['y1'], $y1),
                'x2' => $clampCoord($tl['x2'], $x2),
                'y2' => $clampCoord($tl['y2'], $y2),
            ];
            if (count($trendlines) >= 3) {
                break;
            }
        }

        // Entry marker X
        $entryX = is_array($data['entry_marker'] ?? null)
            ? $clampCoord($data['entry_marker']['x'] ?? null, $x1 + ($x2 - $x1) * 0.78)
            : round($x1 + ($x2 - $x1) * 0.78, 1);

        // Projected price path waypoints
        $pricePath = [];
        foreach ((array) ($data['price_path'] ?? []) as $pt) {
            if (! is_array($pt) || ! is_numeric($pt['price'] ?? null)) {
                continue;
            }
            $pricePath[] = [
                'x' => $clampCoord($pt['x'] ?? null, $entryX),
                'price' => round((float) $pt['price'], $precision),
            ];
            if (count($pricePath) >= 5) {
                break;
            }
        }
        if (count($pricePath) < 2 && $plan !== null) {
            $startX = round($x1 + ($x2 - $x1) * 0.68, 1);
            $midX = round($x1 + ($x2 - $x1) * 0.80, 1);
            $endX = round($x1 + ($x2 - $x1) * 0.94, 1);
            $startPrice = $currPrice ?? $plan['entry'];
            $pricePath = [
                ['x' => $startX, 'price' => round($startPrice, $precision)],
                ['x' => $midX, 'price' => $plan['entry']],
                ['x' => $endX, 'price' => $plan['take_profit']],
            ];
        }

        return [
            'symbol' => $symbol,
            'timeframe' => $timeframe,
            'direction' => $direction,
            'execution' => $execution,
            'precision' => $precision,
            'plot_box' => [
                'x1' => round($x1, 1),
                'y1' => round($y1, 1),
                'x2' => round($x2, 1),
                'y2' => round($y2, 1),
            ],
            'visible_price_high' => round($pHigh, $precision),
            'visible_price_low' => round($pLow, $precision),
            'current_price' => $currPrice !== null ? round($currPrice, $precision) : null,
            'plan' => $plan,
            'zones' => $zones,
            'levels' => $levels,
            'trendlines' => $trendlines,
            'entry_marker' => [
                'x' => round($entryX, 1),
                'label' => $execution === 'limit' ? 'KEY LIMIT ENTRY' : 'KEY ENTRY',
            ],
            'price_path' => $pricePath,
        ];
    }

    /**
     * Sanitize structured Pro Analyst breakdown (Structure, Liquidity/OB, Pre-Entry Checklist).
     *
     * @return array<string, mixed>
     */
    private function sanitizeAnalysisBreakdown(
        mixed $raw,
        string $direction,
        string $execution,
        ?string $fallbackNotice,
    ): array {
        $data = is_array($raw) ? $raw : [];

        $bias = strtoupper(trim((string) ($data['market_bias'] ?? ($direction === 'buy' ? 'BULLISH' : ($direction === 'sell' ? 'BEARISH' : 'RANGING')))));
        $entryStatus = strtoupper(trim((string) ($data['entry_status'] ?? ($execution === 'limit' ? 'WAIT_PULLBACK' : ($direction === 'neutral' ? 'NO_TRADE' : 'READY_CONFIRM')))));

        $structure = $this->formatBilingualReason(
            trim((string) ($data['market_structure_km'] ?? '')),
            trim((string) ($data['market_structure_en'] ?? '')),
            ''
        );
        $liquidity = $this->formatBilingualReason(
            trim((string) ($data['liquidity_and_zones_km'] ?? '')),
            trim((string) ($data['liquidity_and_zones_en'] ?? '')),
            ''
        );

        $checklist = [];
        foreach ((array) ($data['entry_checklist'] ?? []) as $step) {
            $txt = trim((string) $step);
            if ($txt !== '') {
                $checklist[] = $txt;
            }
        }

        return [
            'market_bias' => $bias,
            'entry_status' => $entryStatus,
            'market_structure' => $structure !== 'Analysis completed via Gemini Vision.' ? $structure : null,
            'liquidity_and_zones' => $liquidity !== 'Analysis completed via Gemini Vision.' ? $liquidity : null,
            'entry_checklist' => array_slice($checklist, 0, 5),
            'fallback_notice' => $fallbackNotice,
        ];
    }

    /** @return array{0: float, 1: float} */
    private function defaultDistances(Market $market, float $entry): array
    {
        $sym = strtoupper($market->symbol);
        if ($sym === 'XAUUSD') {
            return [10.0, 20.0];
        }
        if ($sym === 'XAGUSD') {
            return [0.30, 0.60];
        }
        if ($market->category === 'forex') {
            $pip = str_contains($sym, 'JPY') ? 0.01 : 0.0001;

            return [30 * $pip, 60 * $pip];
        }

        return [max(0.01, $entry * 0.005), max(0.02, $entry * 0.01)];
    }

    private function formatBilingualReason(string $km, string $en, string $fallback): string
    {
        if ($km !== '' && $en !== '' && $km !== $en) {
            return $km."\n\n".$en;
        }
        if ($km !== '') {
            return $km;
        }
        if ($en !== '') {
            return $en;
        }

        return trim($fallback) !== '' ? trim($fallback) : 'Analysis completed via Gemini Vision.';
    }
}
