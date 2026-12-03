<?php

namespace App\Domain\Strategies;

use App\Domain\Strategies\Concerns\UsesSwings;

/**
 * MSNR: Market Structure + Support & Resistance (including role-reversal flip zones).
 * - If price is currently touching & rejecting an S/R zone => immediate zone entry.
 * - If price has not reached the S/R zone yet => pre-planned Limit order at the zone.
 */
class MsnrStrategy implements StrategyInterface
{
    use UsesSwings;

    public function code(): string
    {
        return 'MSNR';
    }

    public function name(): string
    {
        return 'Market Structure & S/R';
    }

    public function description(): string
    {
        return 'Maps horizontal Support/Resistance and role-reversal flip zones — entering immediately on zone rejections or setting a pre-planned Limit order.';
    }

    public function concepts(): array
    {
        return ['Market structure', 'Support & resistance', 'Wick rejections', 'Role reversal (flip zones)', 'Limit & Zone entries'];
    }

    public function analyze(array $candles, ?string $preferredBias = null): ?array
    {
        $n = count($candles);
        if ($n < 55) {
            return null;
        }

        [$highs, $lows] = $this->swings($candles);
        if (count($highs) < 2 || count($lows) < 2) {
            return null;
        }

        $close = $this->lastClose($candles);
        $last = end($candles);
        $prev = $candles[$n - 2];
        $atr = $this->atr($candles);
        if ($atr <= 0.0) {
            return null;
        }

        $closes = array_column($candles, 'close');
        $rsi = $this->rsi($closes, 14);
        $ema20 = $this->ema($closes, 20);
        $ema50 = $this->ema($closes, 50);

        $lastHigh = (float) end($highs)['price'];
        $prevHigh = (float) prev($highs)['price'];
        $lastLow = (float) end($lows)['price'];
        $prevLow = (float) prev($lows)['price'];

        $hasBullRejection = false;
        $hasBearRejection = false;
        foreach ([$last, $prev] as $bar) {
            $range = max(1e-9, (float) $bar['high'] - (float) $bar['low']);
            $lowerWick = min((float) $bar['open'], (float) $bar['close']) - (float) $bar['low'];
            $upperWick = (float) $bar['high'] - max((float) $bar['open'], (float) $bar['close']);
            if ($lowerWick / $range >= 0.28 || ($bar['close'] > $bar['open'] && $this->candleBodyRatio($bar) >= 0.45)) {
                $hasBullRejection = true;
            }
            if ($upperWick / $range >= 0.28 || ($bar['close'] < $bar['open'] && $this->candleBodyRatio($bar) >= 0.45)) {
                $hasBearRejection = true;
            }
        }

        $bullCandidate = $this->buildBullishPlan($close, $atr, $rsi, $ema20, $ema50, $lastLow, $prevLow, $lastHigh, $prevHigh, $hasBullRejection);
        $bearCandidate = $this->buildBearishPlan($close, $atr, $rsi, $ema20, $ema50, $lastLow, $prevLow, $lastHigh, $prevHigh, $hasBearRejection);

        if ($preferredBias === 'bullish') {
            return $bullCandidate;
        }
        if ($preferredBias === 'bearish') {
            return $bearCandidate;
        }

        if ($bullCandidate && $bearCandidate) {
            return abs($close - $bullCandidate['entry']) <= abs($bearCandidate['entry'] - $close)
                ? $bullCandidate
                : $bearCandidate;
        }

        return $bullCandidate ?? $bearCandidate;
    }

    private function buildBullishPlan(float $close, float $atr, float $rsi, float $ema20, float $ema50, float $lastLow, float $prevLow, float $lastHigh, float $prevHigh, bool $hasBullRejection): ?array
    {
        $zones = [];
        if ($prevHigh < $close + 0.3 * $atr && ($close - $prevHigh) <= 6.5 * $atr) {
            $zones[] = ['price' => $prevHigh, 'label' => 'flipped R→S zone'];
        }
        if ($lastLow < $close + 0.3 * $atr && ($close - $lastLow) <= 6.5 * $atr) {
            $zones[] = ['price' => $lastLow, 'label' => 'swing support'];
        }
        if ($prevLow < $close + 0.3 * $atr && ($close - $prevLow) <= 6.5 * $atr) {
            $zones[] = ['price' => $prevLow, 'label' => 'major support'];
        }
        if ($ema20 < $close + 0.3 * $atr && ($close - $ema20) <= 3.0 * $atr && $ema20 > $ema50) {
            $zones[] = ['price' => $ema20, 'label' => 'EMA20 dynamic support'];
        }

        if ($zones === []) {
            return null;
        }

        // Pick closest support zone below/near current price
        usort($zones, fn ($a, $b) => abs($close - $a['price']) <=> abs($close - $b['price']));
        $zone = $zones[0];

        $inZone = abs($close - $zone['price']) <= 0.65 * $atr;
        if ($inZone && ! $hasBullRejection) {
            // Wait slightly deeper at exact zone as a Limit if no rejection candle yet
            $inZone = false;
        }

        $entry = $inZone ? $close : min($close - 0.15 * $atr, $zone['price'] + 0.15 * $atr);
        $stop = $zone['price'] - 0.85 * $atr;
        $risk = $entry - $stop;
        if ($risk <= 0.0) {
            return null;
        }

        $target = max($lastHigh, $entry + 2.0 * $risk);
        $rr = ($target - $entry) / $risk;
        if ($rr < 1.5) {
            return null;
        }

        $confidence = 66
            + ($ema20 > $ema50 ? 8 : 0)
            + ($inZone ? 6 : 2)
            + ($rsi >= 35 && $rsi <= 65 ? 4 : 0)
            + ($rr >= 2.0 ? 4 : 0);

        return [
            'direction' => 'buy',
            'execution' => $inZone ? 'market' : 'limit',
            'entry' => $entry,
            'stop_loss' => $stop,
            'take_profit' => $target,
            'confidence' => min(88, $confidence),
            'note' => $inZone
                ? sprintf('Price rejecting %s (%.5f) with RSI %.0f; immediate Buy setup targeting %.5f.', $zone['label'], $zone['price'], $rsi, $target)
                : sprintf('Pre-planned MSNR Buy Limit at %s (%.5f); awaiting pullback toward support.', $zone['label'], $entry),
        ];
    }

    private function buildBearishPlan(float $close, float $atr, float $rsi, float $ema20, float $ema50, float $lastLow, float $prevLow, float $lastHigh, float $prevHigh, bool $hasBearRejection): ?array
    {
        $zones = [];
        if ($prevLow > $close - 0.3 * $atr && ($prevLow - $close) <= 6.5 * $atr) {
            $zones[] = ['price' => $prevLow, 'label' => 'flipped S→R zone'];
        }
        if ($lastHigh > $close - 0.3 * $atr && ($lastHigh - $close) <= 6.5 * $atr) {
            $zones[] = ['price' => $lastHigh, 'label' => 'swing resistance'];
        }
        if ($prevHigh > $close - 0.3 * $atr && ($prevHigh - $close) <= 6.5 * $atr) {
            $zones[] = ['price' => $prevHigh, 'label' => 'major resistance'];
        }
        if ($ema20 > $close - 0.3 * $atr && ($ema20 - $close) <= 3.0 * $atr && $ema20 < $ema50) {
            $zones[] = ['price' => $ema20, 'label' => 'EMA20 dynamic resistance'];
        }

        if ($zones === []) {
            return null;
        }

        usort($zones, fn ($a, $b) => abs($a['price'] - $close) <=> abs($b['price'] - $close));
        $zone = $zones[0];

        $inZone = abs($zone['price'] - $close) <= 0.65 * $atr;
        if ($inZone && ! $hasBearRejection) {
            $inZone = false;
        }

        $entry = $inZone ? $close : max($close + 0.15 * $atr, $zone['price'] - 0.15 * $atr);
        $stop = $zone['price'] + 0.85 * $atr;
        $risk = $stop - $entry;
        if ($risk <= 0.0) {
            return null;
        }

        $target = min($lastLow, $entry - 2.0 * $risk);
        $rr = ($entry - $target) / $risk;
        if ($rr < 1.5) {
            return null;
        }

        $confidence = 66
            + ($ema20 < $ema50 ? 8 : 0)
            + ($inZone ? 6 : 2)
            + ($rsi >= 35 && $rsi <= 65 ? 4 : 0)
            + ($rr >= 2.0 ? 4 : 0);

        return [
            'direction' => 'sell',
            'execution' => $inZone ? 'market' : 'limit',
            'entry' => $entry,
            'stop_loss' => $stop,
            'take_profit' => $target,
            'confidence' => min(88, $confidence),
            'note' => $inZone
                ? sprintf('Price rejecting %s (%.5f) with RSI %.0f; immediate Sell setup targeting %.5f.', $zone['label'], $zone['price'], $rsi, $target)
                : sprintf('Pre-planned MSNR Sell Limit at %s (%.5f); awaiting pullback toward resistance.', $zone['label'], $entry),
        ];
    }
}
