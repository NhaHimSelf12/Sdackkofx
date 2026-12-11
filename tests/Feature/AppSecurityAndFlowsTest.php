<?php

namespace Tests\Feature;

use App\Models\Market;
use App\Models\NewsItem;
use App\Models\PublicStrategy;
use App\Models\Signal;
use App\Models\TradeJournal;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AppSecurityAndFlowsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
    }

    private function makeUser(string $role = 'trader', array $overrides = []): User
    {
        static $counter = 1;
        $n = $counter++;

        return User::create(array_merge([
            'name' => "User {$n}",
            'email' => "user{$n}@sdachkofx.test",
            'password' => Hash::make('password123'),
            'role' => $role,
            'account_balance' => 10000,
            'default_risk_pct' => 1,
        ], $overrides));
    }

    public function test_dangerous_debug_and_db_routes_are_removed(): void
    {
        $this->get('/setup-db')->assertNotFound();
        $this->get('/db-test')->assertNotFound();
        $this->get('/test-td')->assertNotFound();
    }

    public function test_cron_endpoints_reject_empty_or_invalid_secret(): void
    {
        config(['services.cron.secret' => '']);
        $this->get('/api/cron/scan')->assertUnauthorized();
        $this->get('/api/cron/track')->assertUnauthorized();

        config(['services.cron.secret' => 'my-secret-token']);
        $this->get('/api/cron/scan?token=wrong')->assertUnauthorized();
    }

    public function test_public_strategy_admin_routes_require_admin_role(): void
    {
        $trader = $this->makeUser('trader');
        $admin = $this->makeUser('admin');
        $strategy = PublicStrategy::create(['title' => 'Order Block', 'description' => 'Test', 'images' => []]);

        $this->actingAs($trader)->get(route('admin.public-strategies.index'))->assertForbidden();
        $this->actingAs($trader)->post(route('admin.public-strategies.store'), ['title' => 'Hack'])->assertForbidden();
        $this->actingAs($trader)->delete(route('admin.public-strategies.destroy', $strategy))->assertForbidden();

        $this->actingAs($admin)->get(route('admin.public-strategies.index'))->assertOk();
    }

    public function test_news_item_persists_khmer_translation_fields(): void
    {
        $item = NewsItem::create([
            'title' => 'Gold rallies on Fed pause',
            'title_km' => 'មាសឡើងថ្លៃដោយសារ Fed ផ្អាកការដំឡើងការប្រាក់',
            'summary' => 'Spot gold rose 1%.',
            'summary_km' => 'មាសកើនឡើង ១%។',
            'url' => 'https://example.com/news/1',
            'sentiment' => 'bullish',
            'impact' => 'high',
            'symbols' => ['XAUUSD'],
        ]);

        $fresh = $item->fresh();
        $this->assertSame('មាសឡើងថ្លៃដោយសារ Fed ផ្អាកការដំឡើងការប្រាក់', $fresh->title_km);
        $this->assertSame('មាសកើនឡើង ១%។', $fresh->summary_km);
    }

    public function test_journal_create_update_auto_r_and_ownership_protection(): void
    {
        $trader = $this->makeUser('trader', ['account_balance' => 10000, 'default_risk_pct' => 1]);
        $other = $this->makeUser('trader');
        $market = Market::create(['symbol' => 'EURUSD', 'name' => 'Euro / US Dollar', 'category' => 'forex', 'price' => 1.085]);

        $this->actingAs($trader)->post(route('journal.store'), [
            'market_id' => $market->id,
            'direction' => 'buy',
            'strategy' => 'SMC',
            'timeframe' => 'H1',
            'entry' => 1.0850,
            'stop_loss' => 1.0800,
            'take_profit' => 1.0950,
            'risk_pct' => 1,
        ])->assertRedirect(route('journal.index'));

        $trade = TradeJournal::firstOrFail();
        $this->assertSame('planned', $trade->status);
        $this->assertEquals(100.0, (float) $trade->risk_amount);

        // Other user cannot modify or delete
        $this->actingAs($other)->patch(route('journal.update', $trade), ['status' => 'won'])->assertForbidden();
        $this->actingAs($other)->delete(route('journal.destroy', $trade))->assertForbidden();

        // Owner updates trade outcome and auto-computes R-multiple
        $this->actingAs($trader)->patch(route('journal.update', $trade), [
            'status' => 'won',
            'exit_price' => 1.0950,
            'profit_loss' => 250,
            'execution_score' => 9,
            'review_notes' => 'Clean OB retest',
        ])->assertRedirect();

        $trade->refresh();
        $this->assertSame('won', $trade->status);
        $this->assertEquals(2.5, (float) $trade->r_multiple);
        $this->assertNotNull($trade->closed_at);

        $this->actingAs($trader)->delete(route('journal.destroy', $trade))->assertRedirect();
        $this->assertDatabaseMissing('trade_journals', ['id' => $trade->id]);
    }

    public function test_profile_updates_trading_settings_and_watchlist_toggles(): void
    {
        $user = $this->makeUser('trader', ['account_balance' => 0, 'default_risk_pct' => 1]);
        $market = Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold', 'category' => 'metals', 'price' => 2450]);

        $this->actingAs($user)->post(route('profile.update'), [
            'name' => 'Sokha Trader',
            'account_balance' => 5000,
            'default_risk_pct' => 1.5,
            'timezone' => 'Asia/Phnom_Penh',
        ])->assertRedirect();

        $user->refresh();
        $this->assertSame('Sokha Trader', $user->name);
        $this->assertEquals(5000.0, $user->account_balance);
        $this->assertEquals(1.5, $user->default_risk_pct);

        $this->actingAs($user)->post(route('watchlist.toggle', $market))->assertRedirect();
        $this->assertTrue($user->watchlistMarkets()->whereKey($market->id)->exists());

        $this->actingAs($user)->post(route('watchlist.toggle', $market))->assertRedirect();
        $this->assertFalse($user->watchlistMarkets()->whereKey($market->id)->exists());
    }

    public function test_signal_refresh_expires_legacy_tech_and_renders_sdachkofx_branding(): void
    {
        Http::fake(['*' => Http::response([], 500)]);

        $user = $this->makeUser('trader');
        $market = Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold', 'category' => 'metals', 'price' => 2450]);
        $techSignal = Signal::create([
            'market_id' => $market->id,
            'strategy' => 'TECH',
            'timeframe' => 'H1',
            'direction' => 'buy',
            'entry' => 2450,
            'stop_loss' => 2440,
            'take_profit' => 2470,
            'risk_reward' => 2,
            'confidence' => 60,
            'status' => 'active',
        ]);

        $this->get(route('home'))->assertOk()->assertSee('SdachKoFX')->assertDontSee('Nha FX');
        $this->get(route('login'))->assertOk()->assertSee('SdachKoFX')->assertDontSee('Nha FX');

        $this->actingAs($user)->post(route('signals.refresh'), ['symbol' => 'XAUUSD'])->assertRedirect();
        $this->assertSame('expired', $techSignal->fresh()->status);

        $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('SdachKoFX');
        $this->actingAs($user)->get(route('journal.index'))->assertOk()->assertSee('Update');
        $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Account Balance');
        $this->actingAs($user)->get(route('markets.index'))->assertOk()->assertSee('Watchlist');
        $this->actingAs($user)->get(route('signals.index'))
            ->assertOk()
            ->assertDontSee('TECH')
            ->assertSee('Waiting...');
    }

    public function test_daily_xauusd_news_refresh_and_loading_ui(): void
    {
        $ffJson = [
            [
                'title' => 'US CPI m/m',
                'country' => 'USD',
                'date' => now()->addHours(2)->toIso8601String(),
                'impact' => 'High',
                'forecast' => '0.3%',
                'previous' => '0.2%',
            ],
        ];
        $rssXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<rss version="2.0"><channel><title>Gold News</title>'
            .'<item><title>Gold surges as Fed signals rate cut</title><link>https://example.com/gold-1</link><pubDate>'.now()->toRssString().'</pubDate><description>XAUUSD rallies on weaker dollar.</description></item>'
            .'</channel></rss>';

        Http::fake([
            'nfs.faireconomy.media/*' => Http::response($ffJson, 200),
            '*' => Http::response($rssXml, 200, ['Content-Type' => 'application/xml']),
        ]);

        $user = $this->makeUser('trader');

        $this->actingAs($user)->post(route('news.refresh'))->assertRedirect();
        $this->assertDatabaseHas('news_items', [
            'url' => 'https://example.com/gold-1',
            'sentiment' => 'bullish',
            'impact' => 'high',
        ]);
        $this->assertDatabaseHas('news_items', [
            'title' => '[USD] US CPI m/m',
            'source' => 'Forex Factory',
            'impact' => 'high',
        ]);

        $item = NewsItem::where('url', 'https://example.com/gold-1')->firstOrFail();
        $this->assertContains('XAUUSD', $item->symbols);

        $this->actingAs($user)->get(route('news.index', ['source' => 'Forex Factory']))
            ->assertOk()
            ->assertSee('[USD] US CPI m/m')
            ->assertSee('Forex Factory')
            ->assertSee('Refresh News')
            ->assertSee('Waiting...');
    }
}
