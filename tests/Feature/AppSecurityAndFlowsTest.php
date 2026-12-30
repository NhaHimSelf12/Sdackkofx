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

    public function test_risk_calculator_rejects_stop_loss_equal_to_entry_and_calculates_xauusd_accurately(): void
    {
        $user = $this->makeUser('trader');
        $gold = Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold / US Dollar', 'category' => 'metals', 'price' => 2650]);

        $this->actingAs($user)->post(route('risk.calculate'), [
            'market_id' => $gold->id,
            'balance' => 10000,
            'risk_pct' => 1,
            'entry' => 2650,
            'stop_loss' => 2650,
        ])->assertSessionHasErrors('stop_loss');

        $this->actingAs($user)->post(route('risk.calculate'), [
            'market_id' => $gold->id,
            'balance' => 10000,
            'risk_pct' => 1,
            'entry' => 2650,
            'stop_loss' => 2640,
        ])->assertOk()->assertSee('0.1');
    }

    public function test_admin_prevents_self_demotion_and_supports_user_search(): void
    {
        $admin = $this->makeUser('admin', ['name' => 'Master Admin', 'email' => 'boss@sdachkofx.test']);
        $trader = $this->makeUser('trader', ['name' => 'Dara Trader', 'email' => 'dara@sdachkofx.test']);

        $this->actingAs($admin)
            ->patch(route('admin.users.role', $admin), ['role' => 'trader'])
            ->assertRedirect()
            ->assertSessionHas('warning');
        $this->assertSame('admin', $admin->fresh()->role);

        $this->actingAs($admin)
            ->patch(route('admin.users.role', $trader), ['role' => 'admin'])
            ->assertRedirect()
            ->assertSessionHas('success');
        $this->assertSame('admin', $trader->fresh()->role);

        $this->actingAs($admin)
            ->get(route('admin.index', ['q' => 'Dara']))
            ->assertOk()
            ->assertSee('Dara Trader')
            ->assertDontSee('boss@sdachkofx.test');
    }

    public function test_public_strategy_show_admin_route_is_not_exposed(): void
    {
        $admin = $this->makeUser('admin');
        $strategy = PublicStrategy::create(['title' => 'Liquidity Sweep', 'description' => 'Notes', 'images' => []]);

        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.public-strategies.show'));
        $this->actingAs($admin)
            ->get('/admin/public-strategies/'.$strategy->id)
            ->assertMethodNotAllowed();
    }

    public function test_forgot_and_reset_password_pages_render_and_validate(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('SdachKoFX');

        $this->get(route('password.reset', ['token' => 'sample-token', 'email' => 'trader@sdachkofx.test']))
            ->assertOk()
            ->assertSee('SdachKoFX')
            ->assertSee('trader@sdachkofx.test');

        $this->post(route('password.email'), ['email' => 'not-an-email'])
            ->assertSessionHasErrors('email');
    }

    public function test_cron_ea_run_and_header_secret_authentication(): void
    {
        config(['services.cron.secret' => 'my-secret-token']);

        $this->get('/api/cron/ea-run')->assertUnauthorized();
        $this->withHeader('X-Cron-Secret', 'my-secret-token')
            ->get('/api/cron/ea-run')
            ->assertOk()
            ->assertJson(['status' => 'success']);
    }

    public function test_track_live_signals_marks_won_on_tp_and_lost_on_sl(): void
    {
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->app->instance(\App\Services\MarketDataService::class, new class extends \App\Services\MarketDataService
        {
            public function candles(Market $market, string $timeframe = 'H1', ?int $count = null, bool $fresh = false): array
            {
                return [];
            }
        });

        $gold = Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold', 'category' => 'metals', 'price' => 2680]);
        $winSignal = Signal::create([
            'market_id' => $gold->id,
            'strategy' => 'SMC',
            'timeframe' => 'H1',
            'direction' => 'buy',
            'entry' => 2650,
            'stop_loss' => 2640,
            'take_profit' => 2675,
            'risk_reward' => 2.5,
            'confidence' => 82,
            'status' => 'active',
            'hit_entry' => true,
            'is_closed' => false,
        ]);

        $eur = Market::create(['symbol' => 'EURUSD', 'name' => 'Euro', 'category' => 'forex', 'price' => 1.0780]);
        $lossSignal = Signal::create([
            'market_id' => $eur->id,
            'strategy' => 'ICT',
            'timeframe' => 'H1',
            'direction' => 'buy',
            'entry' => 1.0850,
            'stop_loss' => 1.0800,
            'take_profit' => 1.0950,
            'risk_reward' => 2.0,
            'confidence' => 75,
            'status' => 'active',
            'hit_entry' => true,
            'is_closed' => false,
        ]);

        Artisan::call('forex:track-signals');

        $winSignal->refresh();
        $lossSignal->refresh();

        $this->assertTrue((bool) $winSignal->hit_tp);
        $this->assertTrue((bool) $winSignal->is_closed);
        $this->assertSame('won', $winSignal->status);

        $this->assertTrue((bool) $lossSignal->hit_sl);
        $this->assertTrue((bool) $lossSignal->is_closed);
        $this->assertSame('lost', $lossSignal->status);
    }

    public function test_journal_create_prefills_from_signal_query_params_and_custom_404_renders_brand(): void
    {
        $user = $this->makeUser('trader');
        $gold = Market::create(['symbol' => 'XAUUSD', 'name' => 'Gold / US Dollar', 'category' => 'metals', 'price' => 2650]);

        $this->actingAs($user)->get(route('journal.create', [
            'market_id' => $gold->id,
            'direction' => 'buy',
            'strategy' => 'SMC',
            'timeframe' => 'H1',
            'entry' => '2650.5',
            'stop_loss' => '2640.0',
            'take_profit' => '2675.0',
            'setup_notes' => 'SMC Order Block retest',
        ]))->assertOk()
            ->assertSee('2650.5')
            ->assertSee('2640.0')
            ->assertSee('2675.0')
            ->assertSee('SMC Order Block retest');

        $this->get('/non-existent-route-sdachkofx')
            ->assertNotFound()
            ->assertSee('SdachKoFX');
    }
}
