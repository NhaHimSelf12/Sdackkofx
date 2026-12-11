<?php

namespace App\Services;

use App\Models\NewsItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Fetches daily economic calendar events from Forex Factory alongside live
 * XAUUSD / macro RSS headlines, scores sentiment + impact, tags symbols,
 * and translates new headlines to Khmer with strict timeout/429 protection.
 */
class NewsAnalysisService
{
    private const BULLISH = [
        'rally', 'rallies', 'surge', 'surges', 'gains', 'beats', 'strong', 'record high',
        'rate cut', 'dovish', 'stimulus', 'optimism', 'soars', 'climbs', 'jumps', 'rises',
        'rebound', 'safe haven', 'safe-haven', 'all-time high',
    ];

    private const BEARISH = [
        'falls', 'fall', 'drop', 'drops', 'plunge', 'plunges', 'misses', 'weak', 'recession',
        'rate hike', 'hawkish', 'fears', 'selloff', 'tumbles', 'slips', 'retreats', 'declines',
        'slides', 'pressured', 'losses',
    ];

    private const HIGH_IMPACT = [
        'fed', 'fomc', 'cpi', 'nfp', 'non-farm', 'payroll', 'interest rate', 'powell',
        'ecb', 'boe', 'boj', 'gdp', 'inflation', 'pce', 'treasury', 'tariff', 'retail sales',
    ];

    private const SYMBOL_HINTS = [
        'XAUUSD' => [
            'gold', 'xau', 'xauusd', 'bullion', 'precious metal', 'safe-haven', 'safe haven',
            'fed', 'fomc', 'powell', 'cpi', 'nfp', 'payroll', 'inflation', 'treasury yield', 'dollar', 'usd',
        ],
        'BTCUSD' => ['bitcoin', 'btc', 'crypto'],
        'ETHUSD' => ['ethereum', 'eth'],
        'EURUSD' => ['euro', 'ecb', 'eurozone', 'eur/usd', 'eurusd'],
        'GBPUSD' => ['pound', 'sterling', 'boe', 'uk ', 'gbp'],
        'USDJPY' => ['yen', 'boj', 'japan', 'jpy'],
        'US30'   => ['dow', 'wall street', 'us stocks', 's&p 500', 'nasdaq'],
    ];

    private const CURRENCY_SYMBOLS = [
        'USD' => ['XAUUSD', 'EURUSD', 'GBPUSD', 'USDJPY', 'USDCAD', 'AUDUSD', 'US30'],
        'EUR' => ['EURUSD'],
        'GBP' => ['GBPUSD'],
        'JPY' => ['USDJPY'],
        'AUD' => ['AUDUSD'],
        'CAD' => ['USDCAD'],
    ];

    /**
     * Pull latest Forex Factory calendar events + daily XAUUSD/macro headlines.
     */
    public function refresh(bool $force = false): int
    {
        if (! $force && Cache::has('news.refresh_cooldown')) {
            return 0;
        }
        Cache::put('news.refresh_cooldown', true, now()->addMinutes(5));

        $startedAt = microtime(true);
        $articles = [];

        // 1. Forex Factory Economic Calendar (this week's live events)
        $articles = array_merge($articles, $this->fetchForexFactory());

        // 2. Optional NewsAPI when configured
        $newsApiKey = (string) config('forex.newsapi_key', '');
        if ($newsApiKey !== '') {
            $articles = array_merge($articles, $this->fetchNewsApi($newsApiKey));
        }

        // 3. Live daily RSS feeds for Gold (XAUUSD) & global finance
        $feeds = [
            [
                'url' => 'https://feeds.finance.yahoo.com/rss/2.0/headline?s=GC=F,DX-Y.NYB,EURUSD=X&region=US&lang=en-US',
                'defaultSource' => 'Yahoo Finance',
                'limit' => 8,
            ],
            [
                'url' => 'https://search.cnbc.com/rs/search/combinedcms/view.xml?partnerId=wrss01&id=10000664',
                'defaultSource' => 'CNBC',
                'limit' => 6,
            ],
        ];

        foreach ($feeds as $feed) {
            if ((microtime(true) - $startedAt) > 10.0) {
                break;
            }
            $articles = array_merge($articles, $this->fetchRss($feed['url'], $feed['defaultSource'], $feed['limit']));
        }

        if ($articles === []) {
            return 0;
        }

        // Deduplicate by URL and sort newest/most-relevant first
        $unique = [];
        foreach ($articles as $article) {
            $url = trim((string) ($article['url'] ?? ''));
            $title = trim((string) ($article['title'] ?? ''));
            if ($url === '' || $title === '') {
                continue;
            }
            if (mb_strlen($url) > 250) {
                // Keep URL safely under VARCHAR(255) if migration hasn't run yet
                $url = mb_substr(strtok($url, '?') ?: $url, 0, 250);
            }
            $article['url'] = $url;
            $unique[$url] = $article;
        }

        usort($unique, fn ($a, $b) => strtotime($b['publishedAt'] ?? 'now') <=> strtotime($a['publishedAt'] ?? 'now'));
        $unique = array_slice(array_values($unique), 0, 25);

        $tr = new \Stichoza\GoogleTranslate\GoogleTranslate('km', 'en');
        $tr->setOptions(['timeout' => 2.5, 'connect_timeout' => 1.5]);

        $count = 0;
        $translatedCount = 0;
        $translateBlocked = app()->runningUnitTests() || Cache::has('news.translate_cooldown');

        foreach ($unique as $article) {
            $existing = NewsItem::where('url', $article['url'])->first();
            $analysis = $this->analyzeHeadline($article['title'].' '.($article['description'] ?? ''));

            // Merge preset impact/symbols from Forex Factory when provided
            $impact = $article['impact'] ?? $analysis['impact'];
            $symbols = array_values(array_unique(array_merge($article['symbols'] ?? [], $analysis['symbols'])));

            $kmTitle = $existing?->title_km ?: '';
            $kmSummary = $existing?->summary_km ?: '';

            // Circuit-breaker: translate at most 3 new headlines, abort immediately on 429 or time budget > 14s
            if (! $translateBlocked && $kmTitle === '' && $translatedCount < 3 && (microtime(true) - $startedAt) < 14.0) {
                try {
                    $kmTitle = (string) $tr->translate($article['title']);
                    if (! empty($article['description'])) {
                        $kmSummary = (string) $tr->translate($article['description']);
                    }
                    $translatedCount++;
                } catch (\Throwable $e) {
                    $translateBlocked = true;
                    Cache::put('news.translate_cooldown', true, now()->addMinutes(15));
                    Log::warning('News translation paused (rate-limit/timeout): '.$e->getMessage());
                }
            }

            NewsItem::updateOrCreate(
                ['url' => $article['url']],
                [
                    'title' => Str::limit($article['title'], 245, ''),
                    'title_km' => $kmTitle !== '' ? Str::limit($kmTitle, 245, '') : null,
                    'source' => isset($article['source']) ? Str::limit((string) $article['source'], 100, '') : null,
                    'published_at' => $article['publishedAt'] ?? now(),
                    'summary' => $article['description'] ?? '',
                    'summary_km' => $kmSummary !== '' ? $kmSummary : null,
                    'sentiment' => $analysis['sentiment'],
                    'impact' => $impact,
                    'symbols' => $symbols,
                ],
            );
            $count++;
        }

        return $count;
    }

    /** Auto-refresh when news is stale or missing Forex Factory / today's XAUUSD coverage. */
    public function ensureFresh(): int
    {
        $latest = NewsItem::latest('published_at')->first();
        $hasForexFactory = NewsItem::where('source', 'Forex Factory')
            ->where('updated_at', '>=', now()->subHours(6))
            ->exists();

        if (! $latest || $latest->updated_at?->lt(now()->subMinutes(30)) || ! $hasForexFactory) {
            return $this->refresh(false);
        }

        return 0;
    }

    /**
     * Fetch weekly economic events from Forex Factory's public JSON calendar feed.
     */
    private function fetchForexFactory(): array
    {
        try {
            $response = Http::timeout(6)
                ->withHeaders(['User-Agent' => 'SdachKoFX/1.0'])
                ->get('https://nfs.faireconomy.media/ff_calendar_thisweek.json');

            if (! $response->successful()) {
                return [];
            }

            $events = $response->json();
            if (! is_array($events)) {
                return [];
            }

            $now = Carbon::now();
            $windowStart = $now->copy()->subHours(24);
            $windowEnd = $now->copy()->addHours(48);

            $out = [];
            foreach ($events as $ev) {
                $title = trim((string) ($ev['title'] ?? ''));
                $currency = strtoupper(trim((string) ($ev['country'] ?? '')));
                $dateStr = (string) ($ev['date'] ?? '');
                $rawImpact = strtolower(trim((string) ($ev['impact'] ?? 'low')));

                if ($title === '' || $dateStr === '') {
                    continue;
                }

                try {
                    $eventTime = Carbon::parse($dateStr);
                } catch (\Throwable) {
                    continue;
                }

                // Focus on recent 24h & upcoming 48h events
                if ($eventTime->lt($windowStart) || $eventTime->gt($windowEnd)) {
                    continue;
                }

                // Keep all High/Medium events and all USD events (major driver for XAUUSD)
                if (! in_array($rawImpact, ['high', 'medium'], true) && $currency !== 'USD') {
                    continue;
                }

                $impact = in_array($rawImpact, ['high', 'medium', 'low'], true) ? $rawImpact : 'low';
                $forecast = trim((string) ($ev['forecast'] ?? ''));
                $previous = trim((string) ($ev['previous'] ?? ''));

                $parts = ["Forex Factory · {$currency}", 'Impact: '.ucfirst($impact)];
                if ($forecast !== '') {
                    $parts[] = "Forecast: {$forecast}";
                }
                if ($previous !== '') {
                    $parts[] = "Previous: {$previous}";
                }
                $parts[] = 'Time: '.$eventTime->copy()->setTimezone(config('app.timezone', 'Asia/Bangkok'))->format('d M H:i');

                $eventSlug = substr(md5($currency.'|'.$title.'|'.$eventTime->timestamp), 0, 12);

                $out[] = [
                    'title' => "[{$currency}] {$title}",
                    'url' => 'https://www.forexfactory.com/calendar?week=this#ev-'.$eventSlug,
                    'publishedAt' => $eventTime->utc()->format('Y-m-d H:i:s'),
                    'description' => implode(' | ', $parts),
                    'source' => 'Forex Factory',
                    'impact' => $impact,
                    'symbols' => self::CURRENCY_SYMBOLS[$currency] ?? [],
                ];
            }

            // Limit to 12 most recent/imminent Forex Factory events
            usort($out, fn ($a, $b) => strtotime($b['publishedAt']) <=> strtotime($a['publishedAt']));

            return array_slice($out, 0, 12);
        } catch (\Throwable $e) {
            Log::warning('Forex Factory fetch failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function fetchNewsApi(string $apiKey): array
    {
        try {
            $res = Http::timeout(6)->get('https://newsapi.org/v2/everything', [
                'q' => '(gold OR XAUUSD OR "Federal Reserve" OR "US dollar") AND (price OR market OR inflation)',
                'language' => 'en',
                'sortBy' => 'publishedAt',
                'pageSize' => 8,
                'apiKey' => $apiKey,
            ]);
            if (! $res->successful()) {
                return [];
            }

            $out = [];
            foreach ($res->json('articles', []) as $item) {
                $desc = trim(strip_tags((string) ($item['description'] ?? '')));
                if (strlen($desc) > 220) {
                    $desc = substr($desc, 0, 217).'...';
                }
                $out[] = [
                    'title' => trim((string) ($item['title'] ?? '')),
                    'url' => trim((string) ($item['url'] ?? '')),
                    'publishedAt' => date('Y-m-d H:i:s', strtotime((string) ($item['publishedAt'] ?? 'now'))),
                    'description' => $desc,
                    'source' => (string) ($item['source']['name'] ?? 'NewsAPI'),
                ];
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('NewsAPI fetch failed', ['error' => $e->getMessage()]);

            return [];
        }
    }

    private function fetchRss(string $url, string $defaultSource, int $limit): array
    {
        try {
            $response = Http::timeout(6)
                ->withHeaders(['User-Agent' => 'SdachKoFX/1.0 (+https://sdachkofx.local)'])
                ->get($url);

            if (! $response->successful()) {
                return [];
            }

            $xml = @simplexml_load_string($response->body());
            if (! $xml || ! isset($xml->channel->item)) {
                return [];
            }

            $articles = [];
            foreach ($xml->channel->item as $item) {
                $rawTitle = html_entity_decode(strip_tags((string) $item->title), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $description = html_entity_decode(strip_tags((string) $item->description), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $description = trim(preg_replace('/\s+/', ' ', $description));
                if (strlen($description) > 220) {
                    $description = substr($description, 0, 217).'...';
                }

                $source = $defaultSource;
                if (isset($item->source) && trim((string) $item->source) !== '') {
                    $source = trim((string) $item->source);
                }

                $pubTs = strtotime((string) $item->pubDate) ?: time();
                $articles[] = [
                    'title' => trim($rawTitle),
                    'url' => trim((string) $item->link),
                    'publishedAt' => date('Y-m-d H:i:s', $pubTs),
                    'description' => $description,
                    'source' => $source,
                ];

                if (count($articles) >= $limit) {
                    break;
                }
            }

            return $articles;
        } catch (\Throwable $e) {
            Log::warning("RSS fetch failed ({$defaultSource})", ['error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * @return array{sentiment:string, impact:string, symbols:array}
     */
    public function analyzeHeadline(string $title): array
    {
        $lower = mb_strtolower($title);

        $score = 0;
        foreach (self::BULLISH as $word) {
            $score += str_contains($lower, $word) ? 1 : 0;
        }
        foreach (self::BEARISH as $word) {
            $score -= str_contains($lower, $word) ? 1 : 0;
        }

        $impact = 'low';
        foreach (self::HIGH_IMPACT as $word) {
            if (str_contains($lower, $word)) {
                $impact = 'high';
                break;
            }
        }
        if ($impact === 'low' && abs($score) >= 1) {
            $impact = 'medium';
        }

        $symbols = [];
        foreach (self::SYMBOL_HINTS as $symbol => $hints) {
            foreach ($hints as $hint) {
                if (str_contains($lower, $hint)) {
                    $symbols[] = $symbol;
                    break;
                }
            }
        }

        return [
            'sentiment' => $score > 0 ? 'bullish' : ($score < 0 ? 'bearish' : 'neutral'),
            'impact' => $impact,
            'symbols' => $symbols,
        ];
    }
}
