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
 * Multimodal Vision Signal & Image Analyzer powered by Gemini 4 Neon
 * (with automatic fallback across live Gemini vision models when rate-limited).
 *
 * Accepts ANY uploaded image:
 * - Trading chart screenshots (TradingView, MT4/MT5, mobile charts) -> SMC / ICT / MSNR Signal
 * - High-impact economic news screenshots (NFP, CPI, FOMC, Forex Factory) -> Fundamental BUY / SELL Signal
 * - Any other image -> Clear Khmer + English answer & trading takeaway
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
     * Analyze any uploaded image with Gemini 4 Neon, drop an active Signal when directional,
     * and persist the full ChartAnalysis record in the database.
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
        [$parsed, $modelUsed] = $this->callGeminiVision($apiKey, $mimeType, $base64Data, $prompt);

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

        $concept = strtoupper(trim((string) ($parsed['concept'] ?? ($imageType === 'news' ? 'NEWS' : 'AI-VISION'))));
        if ($concept === '' || strlen($concept) > 20) {
            $concept = $imageType === 'news' ? 'NEWS' : 'AI-VISION';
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
            $plan = $this->buildValidatedPlan($market, $direction, $parsed);
        }

        // Host screenshot on ImgBB when configured, otherwise keep lightweight inline preview thumbnail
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
                'feed_price' => $market->price ?: $plan['entry'],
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
            'risk_warning' => $riskWarning !== '' ? $riskWarning : null,
            'model_used' => $modelUsed,
            'user_note' => $userNote ? trim($userNote) : null,
        ]);
    }

    /**
     * Call Gemini 4 Neon first, cascading automatically to fallback Gemini vision models on 429/503/timeout.
     *
     * @return array{0: array<string, mixed>, 1: string}
     */
    private function callGeminiVision(string $apiKey, string $mimeType, string $base64Data, string $prompt): array
    {
        $primary = trim((string) config('services.gemini.vision_model', 'gemini-4-neon')) ?: 'gemini-4-neon';
        $fallbacks = (array) config('services.gemini.vision_fallbacks', [
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
            'gemini-3.8-flash',
            'gemini-flash-latest',
        ]);

        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));
        $errors = [];

        foreach ($models as $index => $model) {
            // Skip a model briefly if it recently returned 429 quota exceeded (only when fallbacks exist)
            $cooldownKey = "gemini.vision.cooldown.{$model}";
            if ($index < count($models) - 1 && Cache::has($cooldownKey)) {
                $errors[] = "{$model}: cooldown (recent 429)";
                continue;
            }

            try {
                $timeout = $index === 0 ? 22 : 25;
                $response = Http::timeout($timeout)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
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
                        'generationConfig' => [
                            'responseMimeType' => 'application/json',
                            'temperature' => 0.25,
                            'maxOutputTokens' => 1400,
                        ],
                    ]);

                if ($response->successful()) {
                    $rawText = $this->extractTextFromResponse($response->json());
                    $parsed = $this->decodeJsonPayload($rawText);
                    if ($parsed !== null) {
                        return [$parsed, $model];
                    }
                    // If model returned plain text instead of strict JSON, still honor it cleanly!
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
                        ], $model];
                    }
                    $errors[] = "{$model}: empty response";
                    continue;
                }

                $status = $response->status();
                $errMsg = (string) ($response->json('error.message') ?? "HTTP {$status}");
                $errors[] = "{$model} (HTTP {$status}): ".mb_substr($errMsg, 0, 120);

                if ($status === 429) {
                    Cache::put($cooldownKey, true, now()->addMinutes(5));
                }

                Log::warning("Gemini Vision model {$model} failed", ['status' => $status, 'error' => $errMsg]);
            } catch (\Throwable $e) {
                $errors[] = "{$model}: ".mb_substr($e->getMessage(), 0, 120);
                Log::warning("Gemini Vision model {$model} exception: ".$e->getMessage());
            }
        }

        throw new \RuntimeException(
            'Gemini Vision analysis is temporarily unavailable across all models. Details: '.implode(' | ', array_slice($errors, 0, 3))
        );
    }

    /**
     * Prepare image bytes + optional lightweight JPEG preview URI.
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

        // Convert oversized images (> 2.5MB) or BMP to clean JPEG when GD is available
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
                    imagejpeg($target, null, 85);
                    $converted = ob_get_clean();
                    if ($target !== $img) {
                        imagedestroy($target);
                    }
                    if ($converted) {
                        $sendBytes = $converted;
                        $sendMime = 'image/jpeg';
                    }
                }

                // Compact thumbnail (max 640px) for inline fallback if ImgBB is unavailable
                $thumbW = min($origW, 640);
                $thumbH = max(1, (int) round($origH * ($thumbW / max(1, $origW))));
                $thumb = imagecreatetruecolor($thumbW, $thumbH);
                imagecopyresampled($thumb, $img, 0, 0, 0, 0, $thumbW, $thumbH, $origW, $origH);
                ob_start();
                imagejpeg($thumb, null, 72);
                $thumbBytes = ob_get_clean();
                imagedestroy($thumb);
                imagedestroy($img);
                if ($thumbBytes && strlen($thumbBytes) < 120_000) {
                    $previewDataUri = 'data:image/jpeg;base64,'.base64_encode($thumbBytes);
                }
            }
        }

        if ($previewDataUri === null && strlen($sendBytes) < 120_000) {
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
            ? "The trader specifically selected target market: {$preferredSymbol}. Prioritize giving the trade call for {$preferredSymbol} unless the image clearly shows another pair."
            : 'Auto-detect the exact symbol from the image. For USD macroeconomic news (NFP, CPI, FOMC, PPI, Unemployment, Powell, GDP) without a specific pair shown, default to XAUUSD (Gold / US Dollar).';

        $noteText = $userNote && trim($userNote) !== ''
            ? 'Trader extra question/context: "'.trim($userNote).'"'
            : 'No extra text note provided — rely fully on the image.';

        return <<<PROMPT
You are SdachKoFX's senior institutional Forex, Gold (XAUUSD), and Macro News Analyst powered by Gemini 4 Neon.
You MUST analyze ANY image the user uploads and NEVER refuse to answer.

Available SdachKoFX markets & current reference prices:
{$marketLines}

{$preferredText}
{$noteText}

Instructions by image type:
1. If the image is a TRADING CHART screenshot (candlesticks, TradingView, MT4/MT5, mobile chart):
   - Set "image_type": "chart".
   - Detect the exact symbol (e.g. XAUUSD, EURUSD, BTCUSD) and timeframe (e.g. M15, H1, H4, D1).
   - Perform sharp institutional analysis using SMC (Order Block, BOS, CHoCH, Liquidity Sweep), ICT (FVG, Premium/Discount, Killzone/OTE), or MSNR (Key Support/Resistance flip).
   - Read exact price numbers from the chart's price axis!
   - Decide a clear directional call: "buy" or "sell" (use "neutral" only if the chart is completely unreadable).
   - Set "execution": "now" if price is inside/reacting at the entry zone right now, or "limit" if price should pull back to the Order Block / FVG / Key Level first.
   - Provide exact entry, stop_loss, tp1, tp2, take_profit (TP3) with valid geometry (BUY: stop_loss < entry < tp1 < tp2 < take_profit; SELL: stop_loss > entry > tp1 > tp2 > take_profit) and R:R >= 1.5.

2. If the image is MAJOR NEWS / ECONOMIC DATA / HEADLINE / CALENDAR screenshot (e.g., NFP Non-Farm Payrolls, CPI, FOMC, Interest Rate, PPI, GDP, Forex Factory, Investing.com, Bloomberg, breaking geopolitical news):
   - Set "image_type": "news", "concept": "NEWS", "timeframe": "NEWS".
   - Read every number carefully (Actual vs Forecast vs Previous) and headline text.
   - Apply real institutional macro logic:
     * Stronger-than-expected US data (Higher NFP jobs, Higher CPI inflation, Lower Unemployment, Hawkish Fed) => Stronger USD => SELL XAUUSD (Gold) & SELL EURUSD/GBPUSD (or BUY USDJPY).
     * Weaker-than-expected US data (Lower NFP, Lower CPI, Higher Unemployment, Dovish Fed / Rate Cut) => Weaker USD => BUY XAUUSD (Gold) & BUY EURUSD/GBPUSD.
     * Geopolitical escalation / Safe-haven panic => BUY XAUUSD.
   - Give a decisive "buy" or "sell" call on the affected market (default XAUUSD if USD news and no other pair selected).
   - Anchor entry, stop_loss, tp1, tp2, take_profit to the current reference price provided above for that market (for XAUUSD use ~10pt SL and ~20pt TP3 unless structure dictates otherwise).
   - Clearly explain the exact numbers read from the news screenshot and WHY they drive BUY or SELL.

3. If the image is ANY OTHER IMAGE (not a chart and not financial news — e.g. photo, document, text, indicator settings, trade history, general screenshot):
   - Set "image_type": "other", "concept": "GENERAL".
   - Still answer thoroughly and helpfully in both Khmer and English describing what is in the image and answering the user's question/context.
   - If it still implies a clear market/trading bias (e.g. a handwritten trade setup or quote), provide "buy"/"sell"; otherwise set "direction": "neutral", "execution": "wait", and prices to null.

CRITICAL OUTPUT RULES:
- Return ONLY a single valid JSON object (no markdown fences, no commentary outside JSON).
- ALWAYS fill BOTH "entry_reason_km" (natural, clear Khmer language explaining WHY to enter BUY/SELL or explaining the image) AND "entry_reason_en" (concise professional English explanation).
- Provide 3 to 5 crisp bullet strings in "key_observations" (can mix English trading terms + Khmer explanation).

JSON Schema:
{
  "image_type": "chart | news | other",
  "headline": "Short clear headline summarizing the call or image",
  "detected_symbol": "XAUUSD",
  "timeframe": "H1",
  "concept": "SMC | ICT | MSNR | NEWS | GENERAL",
  "direction": "buy | sell | neutral",
  "execution": "now | limit | wait",
  "entry": 2650.00,
  "stop_loss": 2640.00,
  "tp1": 2656.67,
  "tp2": 2663.33,
  "take_profit": 2670.00,
  "confidence": 82,
  "entry_reason_km": "មូលហេតុលម្អិតជាភាសាខ្មែរ...",
  "entry_reason_en": "Detailed institutional entry rationale in English...",
  "key_observations": [
    "Observation 1",
    "Observation 2",
    "Observation 3"
  ],
  "risk_warning": "Invalidation level or news volatility warning in Khmer + English"
}
PROMPT;
    }

    private function extractTextFromResponse(?array $json): string
    {
        if (! $json) {
            return '';
        }
        $parts = $json['candidates'][0]['content']['parts'] ?? [];
        $chunks = [];
        foreach ($parts as $part) {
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

        // Strip markdown fences if present
        $clean = preg_replace('/^```(?:json)?\s*/i', '', $clean) ?? $clean;
        $clean = preg_replace('/\s*```$/', '', $clean) ?? $clean;
        $clean = trim($clean);

        $decoded = json_decode($clean, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Try extracting the outermost JSON object substring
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

        // For directional News/Chart calls where symbol wasn't matched, default to XAUUSD (SdachKoFX flagship)
        if (in_array($direction, ['buy', 'sell'], true) && ($imageType === 'news' || $imageType === 'chart')) {
            return $markets->first(fn (Market $m) => strtoupper($m->symbol) === 'XAUUSD') ?? $markets->first();
        }

        return null;
    }

    /**
     * Validate AI-provided Entry/SL/TP or anchor cleanly to market live price if missing/malformed.
     *
     * @return ?array{entry:float, stop_loss:float, tp1:float, tp2:float, take_profit:float, risk_reward:float}
     */
    private function buildValidatedPlan(Market $market, string $direction, array $parsed): ?array
    {
        $entry = is_numeric($parsed['entry'] ?? null) ? (float) $parsed['entry'] : 0.0;
        $sl = is_numeric($parsed['stop_loss'] ?? null) ? (float) $parsed['stop_loss'] : 0.0;
        $tp = is_numeric($parsed['take_profit'] ?? null) ? (float) $parsed['take_profit'] : 0.0;
        $tp1 = is_numeric($parsed['tp1'] ?? null) ? (float) $parsed['tp1'] : 0.0;
        $tp2 = is_numeric($parsed['tp2'] ?? null) ? (float) $parsed['tp2'] : 0.0;

        if ($entry <= 0) {
            $entry = (float) ($market->price ?? 0);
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

        // Ensure TP1 and TP2 lie cleanly between Entry and Full TP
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
