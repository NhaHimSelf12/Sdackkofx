<?php

namespace App\Domain\Strategies;

use App\Domain\Strategies\Concerns\UsesSwings;

/**
 * MSNR: Market Structure + horizontal Support & Resistance (including role-reversal flip zones).
 * Fires ONLY on real horizontal S/R or flip zones with either:
 * - Immediate wick/candle rejection at the zone right now (NOW), or
 * - Confirmed HH/HL or LL/LH trend structure waiting for pullback to S/R (LIMIT).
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
        return 'Maps horizontal Support/Resistance and role-reversal flip zones — entering immediately on confirmed zone rejections or setting a Limit order in clear trends.';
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

        // Ignore tight flat chop where swing span is smaller than 1.8x ATR
        if (($lastHigh - $lastLow) < 1.8 * $atr) {
            return null;
        }

        $uptrend = $lastHigh > $prevHigh && $lastLow > $prevLow;
        $downtrend = $lastHigh < $prevHigh && $lastLow < $prevLow;

        $hasBullRejection = $this->hasRejection($last, $prev, 'buy', $uptrend);
        $hasBearRejection = $this->hasRejection($last, $prev, 'sell', $downtrend);

        $bullCandidate = $preferredBias === 'bearish'
            ? null
            : $this->buildBullishPlan($close, $atr, $rsi, $ema20, $ema50, $lastLow, $prevLow, $lastHigh, $prevHigh, $uptrend, $hasBullRejection);

        $bearCandidate = $preferredBias === 'bullish'
            ? null
            : $this->buildBearishPlan($close, $atr, $rsi, $ema20, $ema50, $lastLow, $prevLow, $lastHigh, $prevHigh, $downtrend, $hasBearRejection);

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

    private function hasRejection(array $last, array $prev, string $side, bool $withTrend): bool
    {
        $minWickRatio = $withTrend ? 0.32 : 0.42;
        foreach ([$last, $prev] as $bar) {
            $range = max(1e-9, (float) $bar['high'] - (float) $bar['low']);
            if ($side === 'buy') {
                $lowerWick = min((float) $bar['open'], (float) $bar['close']) - (float) $bar['low'];
                if ($lowerWick / $range >= $minWickRatio || ($withTrend && $bar['close'] > $bar['open'] && $this->candleBodyRatio($bar) >= 0.55)) {
                    return true;
                }
            } else {
                $upperWick = (float) $bar['high'] - max((float) $bar['open'], (float) $bar['close']);
                if ($upperWick / $range >= $minWickRatio || ($withTrend && $bar['close'] < $bar['open'] && $this->candleBodyRatio($bar) >= 0.55)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function buildBullishPlan(float $close, float $atr, float $rsi, float $ema20, float $ema50, float $lastLow, float $prevLow, float $lastHigh, float $prevHigh, bool $uptrend, bool $hasBullRejection): ?array
    {
        $zones = [];
        if ($prevHigh < $close + 0.25 * $atr && ($close - $prevHigh) <= 3.5 * $atr) {
            $zones[] = ['price' => $prevHigh, 'label' => 'flipped R→S zone'];
        }
        if ($lastLow < $close + 0.25 * $atr && ($close - $lastLow) <= 3.5 * $atr) {
            $zones[] = ['price' => $lastLow, 'label' => 'swing support'];
        }
        if ($prevLow < $close + 0.25 * $atr && ($close - $prevLow) <= 3.5 * $atr) {
            $zones[] = ['price' => $prevLow, 'label' => 'major support'];
        }

        if ($zones === []) {
            return null;
        }

        usort($zones, fn ($a, $b) => abs($close - $a['price']) <=> abs($close - $b['price']));
        $zone = $zones[0];

        $atZone = abs($close - $zone['price']) <= 0.55 * $atr;

        // Require either immediate rejection at the zone (and not overbought) OR clean HH/HL uptrend for a pre-planned Limit
        if ($atZone && $hasBullRejection && $rsi < 70) {
            $inZone = true;
        } elseif ($uptrend && $close > $zone['price'] + 0.15 * $atr) {
            $inZone = false;
        } else {
            return null;
        }

        $entry = $inZone ? $close : ($zone['price'] + 0.15 * $atr);
        $stop = $zone['price'] - 0.8 * $atr;
        $risk = $entry - $stop;
        if ($risk <= 0.0) {
            return null;
        }

        $target = max($lastHigh, $entry + 2.0 * $risk);
        $rr = ($target - $entry) / $risk;
        if ($rr < 1.5) {
            return null;
        }

        $confidence = 68 + ($ema20 > $ema50 ? 8 : 0) + ($inZone ? 6 : 2) + ($uptrend ? 4 : 0);

        return [
            'direction' => 'buy',
            'execution' => $inZone ? 'market' : 'limit',
            'entry' => $entry,
            'stop_loss' => $stop,
            'take_profit' => $target,
            'confidence' => min(88, $confidence),
            'note' => $inZone
                ? sprintf('Price rejecting %s (%.5f) with RSI %.0f; immediate Buy setup targeting %.5f.', $zone['label'], $zone['price'], $rsi, $target)
                : sprintf('Uptrend (HH/HL) pre-planned Buy Limit at %s (%.5f); awaiting pullback.', $zone['label'], $entry),
        ];
    }

    private function buildBearishPlan(float $close, float $atr, float $rsi, float $ema20, float $ema50, float $lastLow, float $prevLow, float $lastHigh, float $prevHigh, bool $downtrend, bool $hasBearRejection): ?array
    {
        $zones = [];
        if ($prevLow > $close - 0.25 * $atr && ($prevLow - $close) <= 3.5 * $atr) {
            $zones[] = ['price' => $prevLow, 'label' => 'flipped S→R zone'];
        }
        if ($lastHigh > $close - 0.25 * $atr && ($lastHigh - $close) <= 3.5 * $atr) {
            $zones[] = ['price' => $lastHigh, 'label' => 'swing resistance'];
        }
        if ($prevHigh > $close - 0.25 * $atr && ($prevHigh - $close) <= 3.5 * $atr) {
            $zones[] = ['price' => $prevHigh, 'label' => 'major resistance'];
        }

        if ($zones === []) {
            return null;
        }

        usort($zones, fn ($a, $b) => abs($a['price'] - $close) <=> abs($b['price'] - $close));
        $zone = $zones[0];

        $atZone = abs($zone['price'] - $close) <= 0.55 * $atr;

        if ($atZone && $hasBearRejection && $rsi > 30) {
            $inZone = true;
        } elseif ($downtrend && $close < $zone['price'] - 0.15 * $atr) {
            $inZone = false;
        } else {
            return null;
        }

        $entry = $inZone ? $close : ($zone['price'] - 0.15 * $atr);
        $stop = $zone['price'] + 0.8 * $atr;
        $risk = $stop - $entry;
        if ($risk <= 0.0) {
            return null;
        }

        $target = min($lastLow, $entry - 2.0 * $risk);
        $rr = ($entry - $target) / $risk;
        if ($rr < 1.5) {
            return null;
        }

        $confidence = 68 + ($ema20 < $ema50 ? 8 : 0) + ($inZone ? 6 : 2) + ($downtrend ? 4 : 0);

        return [
            'direction' => 'sell',
            'execution' => $inZone ? 'market' : 'limit',
            'entry' => $entry,
            'stop_loss' => $stop,
            'take_profit' => $target,
            'confidence' => min(88, $confidence),
            'note' => $inZone
                ? sprintf('Price rejecting %s (%.5f) with RSI %.0f; immediate Sell setup targeting %.5f.', $zone['label'], $zone['price'], $rsi, $target)
                : sprintf('Downtrend (LL/LH) pre-planned Sell Limit at %s (%.5f); awaiting pullback.', $zone['label'], $entry),
        ];
    }
}
