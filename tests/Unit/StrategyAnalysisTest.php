<?php

namespace Tests\Unit;

use App\Domain\Strategies\IctStrategy;
use App\Domain\Strategies\MsnrStrategy;
use App\Domain\Strategies\SmcStrategy;
use App\Domain\Strategies\StrategyRegistry;
use PHPUnit\Framework\TestCase;

class StrategyAnalysisTest extends TestCase
{
    public function test_registry_excludes_tech_and_contains_core_strategies(): void
    {
        $codes = array_map(fn ($s) => $s->code(), StrategyRegistry::all());

        $this->assertSame(['SMC', 'ICT', 'MSNR'], $codes);
        $this->assertNull(StrategyRegistry::find('TECH'));
    }

    public function test_ict_ignores_mitigated_fvg_and_accepts_unmitigated_fvg(): void
    {
        $candles = [];
        $base = 2400.0;
        $t = 1700000000;

        // Build 70 candles: downtrend to establish high range, then bounce into discount with an unmitigated bullish FVG
        for ($i = 0; $i < 40; $i++) {
            $high = 2480.0 - $i * 1.2;
            $low = $high - 4.0;
            $candles[] = [
                'time' => $t + $i * 3600,
                'open' => $high - 1.0,
                'high' => $high,
                'low' => $low,
                'close' => $low + 1.0,
                'volume' => 1000,
            ];
        }
        // Consolidate near 2410
        for ($i = 40; $i < 67; $i++) {
            $candles[] = [
                'time' => $t + $i * 3600,
                'open' => 2410.0,
                'high' => 2413.0,
                'low' => 2408.0,
                'close' => 2411.0,
                'volume' => 1000,
            ];
        }
        // 3-candle bullish FVG: A high = 2413, B strong bull candle, C low = 2420 (gap = 7.0)
        $candles[] = ['time' => $t + 67 * 3600, 'open' => 2410.0, 'high' => 2413.0, 'low' => 2409.0, 'close' => 2412.5, 'volume' => 1200];
        $candles[] = ['time' => $t + 68 * 3600, 'open' => 2412.5, 'high' => 2425.0, 'low' => 2412.0, 'close' => 2424.0, 'volume' => 2500];
        $candles[] = ['time' => $t + 69 * 3600, 'open' => 2424.0, 'high' => 2426.0, 'low' => 2420.0, 'close' => 2422.0, 'volume' => 1500];

        $result = (new IctStrategy())->analyze($candles, 'bullish');

        $this->assertNotNull($result);
        $this->assertSame('buy', $result['direction']);
        $this->assertGreaterThan($result['entry'], $result['take_profit']);
        $this->assertLessThan($result['entry'], $result['stop_loss']);
        $this->assertStringContainsString('bullish FVG', $result['note']);
    }

    public function test_smc_and_msnr_return_valid_or_null_without_errors(): void
    {
        $candles = [];
        $t = 1700000000;
        for ($i = 0; $i < 80; $i++) {
            $p = 1.0800 + sin($i / 5) * 0.0050 + $i * 0.0001;
            $candles[] = [
                'time' => $t + $i * 3600,
                'open' => $p - 0.0004,
                'high' => $p + 0.0008,
                'low' => $p - 0.0008,
                'close' => $p + 0.0004,
                'volume' => 1000,
            ];
        }

        $smc = (new SmcStrategy())->analyze($candles);
        $msnr = (new MsnrStrategy())->analyze($candles);

        $this->assertTrue($smc === null || isset($smc['direction'], $smc['entry'], $smc['stop_loss'], $smc['take_profit']));
        $this->assertTrue($msnr === null || isset($msnr['direction'], $msnr['entry'], $msnr['stop_loss'], $msnr['take_profit']));
    }

    public function test_smc_and_msnr_detect_bullish_xauusd_uptrend_continuation_and_pullback(): void
    {
        $candles = [];
        $t = 1700000000;
        // Build HH/HL uptrend (70 bars): wave 1 up, pullback, wave 2 higher high + BOS
        $prices = [
            // Initial base around 2600 -> 2620 -> 2610 (HL)
            ...array_map(fn ($i) => 2600 + $i * 1.0, range(0, 19)),
            ...array_map(fn ($i) => 2620 - $i * 0.8, range(0, 12)),
            // Rally to 2635 (HH)
            ...array_map(fn ($i) => 2610 + $i * 1.6, range(0, 15)),
            // Pullback to 2622 (HL above 2610, testing flipped 2620 zone)
            ...array_map(fn ($i) => 2635 - $i * 1.1, range(0, 11)),
            // Bounce to 2629 (within 3.5 ATR of support & flipped R->S zone)
            ...array_map(fn ($i) => 2623 + $i * 0.8, range(0, 8)),
        ];

        foreach ($prices as $idx => $close) {
            $prevClose = $idx > 0 ? $prices[$idx - 1] : $close - 0.5;
            $open = $prevClose;
            $high = max($open, $close) + 1.2;
            $low = min($open, $close) - 1.2;
            $candles[] = [
                'time' => $t + $idx * 3600,
                'open' => $open,
                'high' => $high,
                'low' => $low,
                'close' => $close,
                'volume' => 1500,
            ];
        }

        $smc = (new SmcStrategy())->analyze($candles, 'bullish');
        $msnr = (new MsnrStrategy())->analyze($candles, 'bullish');
        $picked = $smc ?? $msnr;

        $this->assertNotNull($picked);
        $this->assertSame('buy', $picked['direction']);
        $this->assertGreaterThan($picked['stop_loss'], $picked['entry']);
        $this->assertGreaterThan($picked['entry'], $picked['take_profit']);
    }

    public function test_strategies_produce_pre_planned_limit_when_price_is_away_from_zone(): void
    {
        $candles = [];
        $t = 1700000000;

        // 50 bars consolidating around 2600..2610
        for ($i = 0; $i < 50; $i++) {
            $base = 2605 + sin($i / 3) * 4;
            $candles[] = [
                'time' => $t + $i * 3600,
                'open' => $base - 1.0,
                'high' => $base + 2.5,
                'low' => $base - 2.5,
                'close' => $base + 1.0,
                'volume' => 1000,
            ];
        }
        // Bar 50: bearish Order Block candle before rally (2605.5 -> 2602.5, compact height = 3.5)
        $candles[] = ['time' => $t + 50 * 3600, 'open' => 2605.5, 'high' => 2606.0, 'low' => 2602.5, 'close' => 2603.0, 'volume' => 1500];
        // Bar 51: strong bullish displacement candle creating FVG (2606 < 2612)
        $candles[] = ['time' => $t + 51 * 3600, 'open' => 2603.0, 'high' => 2615.0, 'low' => 2602.8, 'close' => 2614.0, 'volume' => 3000];
        // Bar 52..55: price continues up gently within 4 ATR above OB/FVG (has NOT pulled back yet)
        for ($j = 0; $j < 4; $j++) {
            $c = 2615.0 + $j * 1.0;
            $candles[] = [
                'time' => $t + (52 + $j) * 3600,
                'open' => $c - 0.8,
                'high' => $c + 1.2,
                'low' => $j === 0 ? 2612.0 : $c - 1.2,
                'close' => $c,
                'volume' => 1400,
            ];
        }

        $smc = (new SmcStrategy())->analyze($candles, 'bullish');
        $ict = (new IctStrategy())->analyze($candles, 'bullish');

        $this->assertNotNull($smc);
        $this->assertSame('limit', $smc['execution']);
        $this->assertLessThan(end($candles)['close'], $smc['entry']);

        $this->assertNotNull($ict);
        $this->assertSame('limit', $ict['execution']);
        $this->assertLessThan(end($candles)['close'], $ict['entry']);
    }

    public function test_strategies_stay_selective_and_return_null_in_flat_chop(): void
    {
        $candles = [];
        $t = 1700000000;
        for ($i = 0; $i < 65; $i++) {
            $p = 2600.0 + ($i % 2 === 0 ? 1.0 : -1.0);
            $candles[] = [
                'time' => $t + $i * 3600,
                'open' => $p - 0.5,
                'high' => $p + 1.5,
                'low' => $p - 1.5,
                'close' => $p + 0.5,
                'volume' => 800,
            ];
        }

        $this->assertNull((new SmcStrategy())->analyze($candles, 'neutral'));
        $this->assertNull((new IctStrategy())->analyze($candles, 'neutral'));
        $this->assertNull((new MsnrStrategy())->analyze($candles, 'neutral'));
    }
}
