<?php

namespace App\Services;

use App\Models\NewsItem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Fetches daily XAUUSD / Forex / macro financial news from live RSS feeds
 * (and NewsAPI when configured), scores sentiment + impact, tags affected
 * symbols (with strong XAUUSD coverage), and translates new headlines to Khmer.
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
        'ecb', 'boe', 'boj', 'gdp', 'inflation', 'pce', 'treasury', 'tariff',
    ];

    private const SYMBOL_HINTS = [
        'XAUUSD' => [
            'gold', 'xau', 'xauusd', 'bullion', 'precious metal', 'safe-haven', 'safe haven',
            'fed', 'fomc', 'powell', 'cpi', 'nfp', 'payroll', 'inflation', 'treasury yield', 'dollar',
        ],
        'BTCUSD' => ['bitcoin', 'btc', 'crypto'],
        'ETHUSD' => ['ethereum', 'eth'],
        'EURUSD' => ['euro', 'ecb', 'eurozone', 'eur/usd', 'eurusd'],
        'GBPUSD' => ['pound', 'sterling', 'boe', 'uk ', 'gbp'],
        'USDJPY' => ['yen', 'boj', 'japan', 'jpy'],
        'US30'   => ['dow', 'wall street', 'us stocks', 's&p 500', 'nasdaq'],
    ];

    /**
     * Pull latest daily headlines (prioritizing XAUUSD & macro drivers) and persist them.
     */
    public function refresh(bool $force = false): int
    {
        if (! $force && Cache::has('news.refresh_cooldown')) {
            return 0;
        }
        Cache::put('news.refresh_cooldown', true, now()->addMinutes(10));

        $articles = [];

        // 1. Optional NewsAPI when configured
        $newsApiKey = (string) config('forex.newsapi_key', '');
        if ($newsApiKey !== '') {
            $articles = array_merge($articles, $this->fetchNewsApi($newsApiKey));
        }

        // 2. Live daily RSS feeds focused on XAUUSD / Gold / USD / Macro
        $feeds = [
            [
                'url' => 'https://news.google.com/rss/search?q=gold+price+OR+XAUUSD+OR+Fed+rate+when:2d&hl=en-US&gl=US&ceid=US:en',
                'defaultSource' => 'Google Finance',
                'limit' => 10,
            ],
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
            $articles = array_merge($articles, $this->fetchRss($feed['url'], $feed['defaultSource'], $feed['limit']));
        }

        if ($articles === []) {
            return 0;
        }

        // Deduplicate by URL and sort newest first
        $unique = [];
        foreach ($articles as $article) {
            $url = trim((string) ($article['url'] ?? ''));
            $title = trim((string) ($article['title'] ?? ''));
            if ($url === '' || $title === '') {
                continue;
            }
            $unique[$url] = $article;
        }

        usort($unique, fn ($a, $b) => strtotime($b['publishedAt'] ?? 'now') <=> strtotime($a['publishedAt'] ?? 'now'));
        $unique = array_slice(array_values($unique), 0, 20);

        $tr = new \Stichoza\GoogleTranslate\GoogleTranslate('km', 'en');
        $count = 0;
        $translatedCount = 0;

        foreach ($unique as $article) {
            $existing = NewsItem::where('url', $article['url'])->first();
            $analysis = $this->analyzeHeadline($article['title'].' '.($article['description'] ?? ''));

            $kmTitle = $existing?->title_km ?: '';
            $kmSummary = $existing?->summary_km ?: '';

            // Only translate if missing Khmer text (avoids slow redundant API calls)
            if ($kmTitle === '' && $translatedCount < 10) {
                try {
                    usleep(120000);
                    $kmTitle = (string) $tr->translate($article['title']);
                    if (! empty($article['description'])) {
                        usleep(120000);
                        $kmSummary = (string) $tr->translate($article['description']);
                    }
                    $translatedCount++;
                } catch (\Throwable $e) {
                    Log::warning('News translation error: '.$e->getMessage());
                }
            }

            NewsItem::updateOrCreate(
                ['url' => $article['url']],
                [
                    'title' => $article['title'],
                    'title_km' => $kmTitle ?: null,
                    'source' => $article['source'] ?? null,
                    'published_at' => $article['publishedAt'] ?? now(),
                    'summary' => $article['description'] ?? '',
                    'summary_km' => $kmSummary ?: null,
                    'sentiment' => $analysis['sentiment'],
                    'impact' => $analysis['impact'],
                    'symbols' => $analysis['symbols'],
                ],
            );
            $count++;
        }

        return $count;
    }

    /** Auto-refresh once every 30 minutes when news is stale or missing today's XAUUSD coverage. */
    public function ensureFresh(): int
    {
        $latest = NewsItem::latest('published_at')->first();
        $hasTodayXau = NewsItem::where('published_at', '>=', now()->startOfDay())
            ->whereJsonContains('symbols', 'XAUUSD')
            ->exists();

        if (! $latest || $latest->published_at?->lt(now()->subMinutes(30)) || ! $hasTodayXau) {
            return $this->refresh(false);
        }

        return 0;
    }

    private function fetchNewsApi(string $apiKey): array
    {
        try {
            $res = Http::timeout(10)->get('https://newsapi.org/v2/everything', [
                'q' => '(gold OR XAUUSD OR "Federal Reserve" OR "US dollar") AND (price OR market OR inflation)',
                'language' => 'en',
                'sortBy' => 'publishedAt',
                'pageSize' => 10,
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
            $response = Http::timeout(10)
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
