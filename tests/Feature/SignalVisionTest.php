<?php

namespace Tests\Feature;

use App\Models\ChartAnalysis;
use App\Models\Market;
use App\Models\Signal;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SignalVisionTest extends TestCase
{
    private const TINY_PNG_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
        Cache::flush();

        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.vision_model' => 'gemini-4-neon',
            'services.gemini.vision_fallbacks' => ['gemini-3-flash-preview', 'gemini-3.5-flash-lite', 'gemini-flash-lite-latest'],
            'services.imgbb.key' => '',
        ]);
    }

    private function makeUser(string $role = 'trader'): User
    {
        static $n = 1;
        $i = $n++;

        return User::create([
            'name' => "Vision User {$i}",
            'email' => "vision{$i}@sdachkofx.test",
            'password' => Hash::make('password123'),
            'role' => $role,
            'account_balance' => 10000,
            'default_risk_pct' => 1,
        ]);
    }

    private function fakeImage(string $name = 'chart.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::TINY_PNG_B64));
    }

    public function test_chart_screenshot_upload_drops_buy_signal_with_entry_reason_using_gemini_4_neon(): void
    {
        $user = $this->makeUser('trader');
        Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold / US Dollar', 'category' => 'metals', 'price' => 2652.00]);

        $aiPayload = json_encode([
            'image_type' => 'chart',
            'headline' => 'XAUUSD H1 Bullish SMC Order Block Entry',
            'detected_symbol' => 'XAUUSD',
            'timeframe' => 'H1',
            'concept' => 'SMC',
            'direction' => 'buy',
            'execution' => 'limit',
            'entry' => 2650.50,
            'stop_loss' => 2640.50,
            'tp1' => 2658.80,
            'tp2' => 2667.10,
            'take_profit' => 2675.50,
            'confidence' => 86,
            'entry_reason_km' => 'តម្លៃមាសបានបំបែករចនាសម្ព័ន្ធ BOS ឡើងលើ ហើយកំពុងចុះមកប៉ះ Order Block + FVG ក្នុងតំបន់ Discount។',
            'entry_reason_en' => 'Gold printed a bullish BOS and is retracing into an unmitigated H1 Order Block inside discount.',
            'key_observations' => [
                'Bullish BOS above 2655 swing high',
                'Clean unmitigated H1 Order Block at 2648-2651',
                'Sell-side liquidity swept before impulse rally',
            ],
            'analysis_breakdown' => [
                'market_bias' => 'BULLISH',
                'entry_status' => 'WAIT_PULLBACK',
                'market_structure_km' => 'រចនាសម្ព័ន្ធ H1 បំបែកឡើងលើ BOS ច្បាស់លាស់។',
                'market_structure_en' => 'Clear H1 bullish BOS confirming upward order flow.',
                'liquidity_and_zones_km' => 'មាន Demand OB ស្អាតនៅ 2648-2651 និង FVG ខាងលើ។',
                'liquidity_and_zones_en' => 'Unmitigated Demand OB at 2648-2651 paired with bullish FVG.',
                'entry_checklist' => [
                    'រង់ចាំតម្លៃចុះមកប៉ះ 2650.50 Key Demand OB',
                    'ពិនិត្យទៀន Rejection / CHoCH លើ M5 មុនចូល BUY',
                ],
            ],
            'chart_annotations' => [
                'plot_box' => ['x1' => 30, 'y1' => 120, 'x2' => 840, 'y2' => 880],
                'visible_price_high' => 2690.00,
                'visible_price_low' => 2630.00,
                'current_price' => 2658.00,
                'zones' => [
                    ['type' => 'demand', 'label' => 'DEMAND OB', 'price_high' => 2651.50, 'price_low' => 2647.50, 'x1' => 320, 'x2' => 840],
                    ['type' => 'fvg', 'label' => 'BULLISH FVG', 'price_high' => 2655.00, 'price_low' => 2651.50, 'x1' => 420, 'x2' => 840],
                ],
                'levels' => [
                    ['type' => 'bos', 'label' => 'BOS 2655.00', 'price' => 2655.00, 'x1' => 250, 'x2' => 700],
                ],
                'trendlines' => [
                    ['label' => 'Uptrend Line', 'style' => 'bullish', 'x1' => 180, 'y1' => 780, 'x2' => 680, 'y2' => 480],
                ],
                'entry_marker' => ['x' => 740, 'label' => 'KEY ENTRY'],
                'price_path' => [
                    ['x' => 650, 'price' => 2658.00],
                    ['x' => 740, 'price' => 2650.50],
                    ['x' => 820, 'price' => 2675.50],
                ],
            ],
            'risk_warning' => 'Invalidated if H1 candle closes below 2640.50.',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-4-neon:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [
                        ['thought' => true, 'text' => 'Internal reasoning trace before final JSON...'],
                        ['text' => $aiPayload],
                    ]],
                ]],
            ], 200),
        ]);

        $response = $this->actingAs($user)->post(route('signals.analyze-image'), [
            'chart_image' => $this->fakeImage('xauusd-h1.png'),
            'symbol' => 'AUTO',
            'user_note' => 'Check H1 OB entry',
        ]);

        $analysis = ChartAnalysis::firstOrFail();
        $response->assertRedirect(route('signals.index', ['analysis' => $analysis->id]));

        $this->assertSame('chart', $analysis->image_type);
        $this->assertSame('buy', $analysis->direction);
        $this->assertSame('limit', $analysis->execution);
        $this->assertSame('gemini-4-neon', $analysis->model_used);
        $this->assertNotNull($analysis->signal_id);
        $this->assertIsArray($analysis->chart_annotations);
        $this->assertCount(2, $analysis->chart_annotations['zones']);
        $this->assertCount(1, $analysis->chart_annotations['trendlines']);
        $this->assertSame('WAIT_PULLBACK', $analysis->analysis_breakdown['entry_status']);
        $this->assertCount(2, $analysis->analysis_breakdown['entry_checklist']);

        $signal = Signal::findOrFail($analysis->signal_id);
        $this->assertSame('GEMINI', $signal->strategy);
        $this->assertSame('buy', $signal->direction);
        $this->assertSame('active', $signal->status);
        $this->assertSame('ai_vision', $signal->data_status);
        $this->assertSame('gemini-4-neon', $signal->data_source);
        $this->assertEquals(2650.5, $signal->entry);
        $this->assertEquals(2640.5, $signal->stop_loss);
        $this->assertEquals(2675.5, $signal->take_profit);
        $this->assertEquals(2.5, $signal->risk_reward);

        $this->actingAs($user)
            ->get(route('signals.index', ['analysis' => $analysis->id]))
            ->assertOk()
            ->assertSee('XAUUSD H1 Bullish SMC Order Block Entry')
            ->assertSee('តម្លៃមាសបានបំបែករចនាសម្ព័ន្ធ BOS')
            ->assertSee('GEMINI-4-NEON')
            ->assertSee('PRO CHART MARKUP')
            ->assertSee('Pre-Entry Checklist')
            ->assertSee('Download PNG')
            ->assertSee('2,650.50');
    }

    public function test_nfp_major_news_screenshot_drops_sell_signal_anchored_to_market_price(): void
    {
        $user = $this->makeUser('trader');
        Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold / US Dollar', 'category' => 'metals', 'price' => 2650.00]);

        $aiPayload = json_encode([
            'image_type' => 'news',
            'headline' => 'US NFP Beats Forecast (256K vs 164K) · SELL XAUUSD',
            'detected_symbol' => 'XAUUSD',
            'timeframe' => 'NEWS',
            'concept' => 'NEWS',
            'direction' => 'sell',
            'execution' => 'now',
            'entry' => null,
            'stop_loss' => null,
            'tp1' => null,
            'tp2' => null,
            'take_profit' => null,
            'confidence' => 84,
            'entry_reason_km' => 'ព័ត៌មាន NFP របស់អាមេរិកចេញមកខ្លាំងជាងការរំពឹងទុក (256K vs 164K) ធ្វើឱ្យ USD ឡើងខ្លាំង ដូច្នេះគួរចូល SELL XAUUSD។',
            'entry_reason_en' => 'US Non-Farm Payrolls beat consensus strongly (256K vs 164K), boosting USD yields and pressuring Gold downward.',
            'key_observations' => [
                'Actual NFP 256K vs Forecast 164K (Strong USD bullish surprise)',
                'Bearish immediate pressure on XAUUSD',
            ],
            'risk_warning' => 'High spread volatility during the first 5 minutes after NFP release.',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-4-neon:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $aiPayload]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($user)->post(route('signals.analyze-image'), [
            'chart_image' => $this->fakeImage('nfp-release.webp'),
            'user_note' => 'NFP news just released, buy or sell?',
        ])->assertRedirect();

        $analysis = ChartAnalysis::firstOrFail();
        $this->assertSame('news', $analysis->image_type);
        $this->assertSame('sell', $analysis->direction);
        $this->assertNotNull($analysis->signal_id);

        $signal = Signal::findOrFail($analysis->signal_id);
        $this->assertSame('sell', $signal->direction);
        $this->assertEquals(2650.0, $signal->entry);
        $this->assertEquals(2660.0, $signal->stop_loss);
        $this->assertEquals(2630.0, $signal->take_profit);
        $this->assertEquals(2.0, $signal->risk_reward);
        $this->assertStringContainsString('NFP', $signal->note);
    }

    public function test_any_non_trading_image_is_analyzed_and_answered_gracefully_without_fake_signal(): void
    {
        $user = $this->makeUser('trader');
        Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold', 'category' => 'metals', 'price' => 2650.00]);

        $aiPayload = json_encode([
            'image_type' => 'other',
            'headline' => 'General Image Overview',
            'detected_symbol' => null,
            'timeframe' => null,
            'concept' => 'GENERAL',
            'direction' => 'neutral',
            'execution' => 'wait',
            'entry' => null,
            'stop_loss' => null,
            'take_profit' => null,
            'confidence' => 65,
            'entry_reason_km' => 'រូបភាពនេះមិនមែនជាក្រាហ្វជួញដូរ ឬព័ត៌មានសេដ្ឋកិច្ចទេ ប៉ុន្តែ AI បានពិនិត្យនិងពន្យល់ខ្លឹមសារជូនអ្នករួចរាល់។',
            'entry_reason_en' => 'This uploaded image is a general screenshot rather than a price chart, so no trade signal was dropped.',
            'key_observations' => ['General image recognized cleanly'],
            'risk_warning' => '',
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-4-neon:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $aiPayload]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($user)->post(route('signals.analyze-image'), [
            'chart_image' => $this->fakeImage('random-photo.gif'),
        ])->assertRedirect();

        $analysis = ChartAnalysis::firstOrFail();
        $this->assertSame('other', $analysis->image_type);
        $this->assertSame('neutral', $analysis->direction);
        $this->assertNull($analysis->signal_id);
        $this->assertSame(0, Signal::count());
    }

    public function test_gemini_4_neon_429_quota_automatically_falls_back_to_working_vision_model(): void
    {
        $user = $this->makeUser('trader');
        Market::create(['symbol' => 'EURUSD', 'name' => 'Euro / US Dollar', 'category' => 'forex', 'price' => 1.0850]);

        $fallbackPayload = json_encode([
            'image_type' => 'chart',
            'headline' => 'EURUSD Bearish ICT FVG Rejection',
            'detected_symbol' => 'EURUSD',
            'timeframe' => 'M15',
            'concept' => 'ICT',
            'direction' => 'sell',
            'execution' => 'now',
            'entry' => 1.0850,
            'stop_loss' => 1.0880,
            'take_profit' => 1.0790,
            'confidence' => 79,
            'entry_reason_km' => 'EURUSD ប៉ះតំបន់ Bearish FVG លើ M15 ហើយបង្ហាញការច្រានចុះ។',
            'entry_reason_en' => 'EURUSD rejected an M15 Bearish FVG in premium.',
            'key_observations' => ['M15 Bearish FVG rejection'],
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-4-neon:generateContent' => Http::response([
                'error' => ['code' => 429, 'message' => 'You exceeded your current quota'],
            ], 429),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3-flash-preview:generateContent' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $fallbackPayload]]],
                ]],
            ], 200),
        ]);

        $this->actingAs($user)->post(route('signals.analyze-image'), [
            'chart_image' => $this->fakeImage('eurusd.jpg'),
        ])->assertRedirect();

        $analysis = ChartAnalysis::firstOrFail();
        $this->assertSame('gemini-3-flash-preview', $analysis->model_used);
        $this->assertNotEmpty($analysis->analysis_breakdown['fallback_notice'] ?? '');
        $this->assertSame('sell', $analysis->direction);
        $this->assertNotNull($analysis->signal_id);
        $this->assertSame('EURUSD', $analysis->detected_symbol);
    }

    public function test_non_image_upload_is_rejected_and_delete_enforces_ownership(): void
    {
        $owner = $this->makeUser('trader');
        $other = $this->makeUser('trader');

        $badFile = UploadedFile::fake()->createWithContent('malware.txt', 'not an image');
        $this->actingAs($owner)
            ->post(route('signals.analyze-image'), ['chart_image' => $badFile])
            ->assertSessionHasErrors('chart_image');

        $analysis = ChartAnalysis::create([
            'user_id' => $owner->id,
            'image_type' => 'other',
            'direction' => 'neutral',
            'headline' => 'Owner analysis',
            'entry_reason' => 'Test reason',
        ]);

        $this->actingAs($other)
            ->delete(route('signals.analyses.destroy', $analysis))
            ->assertForbidden();

        $this->actingAs($owner)
            ->delete(route('signals.analyses.destroy', $analysis))
            ->assertRedirect(route('signals.index'));

        $this->assertDatabaseMissing('chart_analyses', ['id' => $analysis->id]);
    }
}
