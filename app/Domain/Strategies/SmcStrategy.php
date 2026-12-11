<?php

namespace App\Domain\Strategies;

use App\Domain\Strategies\Concerns\UsesSwings;

/**
 * Smart Money Concepts: strict unmitigated institutional Order Block detection.
 * Fires ONLY when a clean displacement + BOS/CHoCH Order Block exists within
 * actionable distance (no artificial fallbacks).
 */
class SmcStrategy implements StrategyInterface
{
    use UsesSwings;

    public function code(): string
    {
        return 'SMC';
    }

    public function name(): string
    {
        return 'Smart Money Concepts';
    }

    public function description(): string
    {
        return 'Trades institutional order flow: fresh unmitigated order blocks backed by BOS/CHoCH displacement — entering immediately at the zone or placing a Limit order.';
    }

    public function concepts(): array
    {
        return ['BOS / CHoCH', 'Order blocks', 'Liquidity sweeps', 'Displacement', 'Limit & Zone entries'];
    }

    public function analyze(array $candles, ?string $preferredBias = null): ?array
    {
        $n = count($candles);
        if ($n < 55) {
            return null;
        }

        $close = $this->lastClose($candles);
        $atr = $this->atr($candles);
        if ($atr <= 0.0) {
            return null;
        }

        $closes = array_column($candles, 'close');
        $ema20 = $this->ema($closes, 20);
        $ema50 = $this->ema($closes, 50);

        $bullCandidate = $preferredBias === 'bearish'
            ? null
            : $this->findBullishOrderBlock($candles, $close, $atr, $ema20, $ema50);

        $bearCandidate = $preferredBias === 'bullish'
            ? null
            : $this->findBearishOrderBlock($candles, $close, $atr, $ema20, $ema50);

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

    private function findBullishOrderBlock(array $candles, float $close, float $atr, float $ema20, float $ema50): ?array
    {
        $n = count($candles);
        $start = max(5, $n - 50);

        for ($i = $n - 3; $i >= $start; $i--) {
            $ob = $candles[$i];
            if ($ob['close'] >= $ob['open']) {
                continue;
            }

            $obLow = (float) $ob['low'];
            $obHigh = (float) $ob['high'];
            $obHeight = $obHigh - $obLow;

            // Reject oversized anomaly candles (must be a tight institutional OB)
            if ($obHeight <= 0.0 || $obHeight > 2.2 * $atr) {
                continue;
            }

            // Require strong bullish displacement breaking above local pre-OB highs
            $localHigh = max((float) $candles[$i - 1]['high'], (float) $candles[$i - 2]['high'], $obHigh);
            $displaced = false;
            $maxBodyRatio = 0.0;
            for ($j = $i + 1; $j <= min($n - 1, $i + 3); $j++) {
                $bar = $candles[$j];
                $ratio = $this->candleBodyRatio($bar);
                if ($bar['close'] > $bar['open'] && $bar['close'] > $localHigh && ($bar['close'] - $obLow) >= 1.5 * $atr && $ratio >= 0.48) {
                    $displaced = true;
                    $maxBodyRatio = max($maxBodyRatio, $ratio);
                }
            }
            if (! $displaced) {
                continue;
            }

            // Ensure OB is fresh (not already mitigated or broken)
            $touchedOrBroken = false;
            for ($k = $i + 2; $k < $n - 1; $k++) {
                if ($candles[$k]['low'] <= $obHigh && $candles[$k]['close'] < $obHigh) {
                    $touchedOrBroken = true;
                    break;
                }
                if ($candles[$k]['close'] < $obLow) {
                    $touchedOrBroken = true;
                    break;
                }
            }
            if ($touchedOrBroken || $close < $obLow) {
                continue;
            }

            $dist = $close - $obHigh;
            if ($dist > 4.0 * $atr) {
                continue;
            }

            $inZone = $close <= $obHigh + 0.25 * $atr;
            $obMid = ($obLow + $obHigh) / 2;
            $entry = $inZone ? $close : $obHigh;
            $stop = min($obLow - 0.35 * $atr, $entry - 1.1 * $atr);
            $risk = $entry - $stop;
            if ($risk <= 0.0) {
                continue;
            }

            $recentHigh = (float) max(array_column(array_slice($candles, -45), 'high'));
            $target = max($recentHigh, $entry + 2.2 * $risk);
            $rr = ($target - $entry) / $risk;
            if ($rr < 1.5) {
                continue;
            }

            $confidence = 73 + ($ema20 > $ema50 ? 7 : 0) + ($inZone ? 6 : 2) + ($maxBodyRatio >= 0.65 ? 4 : 0);

            return [
                'direction' => 'buy',
                'execution' => $inZone ? 'market' : 'limit',
                'entry' => $entry,
                'stop_loss' => $stop,
                'take_profit' => $target,
                'confidence' => min(92, $confidence),
                'note' => $inZone
                    ? sprintf('Price tapping fresh bullish Order Block (%.5f–%.5f) after BOS displacement; immediate Buy setup.', $obLow, $obHigh)
                    : sprintf('Pre-planned SMC Buy Limit at fresh bullish Order Block (%.5f–%.5f, mid %.5f); awaiting first pullback.', $obLow, $obHigh, $obMid),
            ];
        }

        return null;
    }

    private function findBearishOrderBlock(array $candles, float $close, float $atr, float $ema20, float $ema50): ?array
    {
        $n = count($candles);
        $start = max(5, $n - 50);

        for ($i = $n - 3; $i >= $start; $i--) {
            $ob = $candles[$i];
            if ($ob['close'] <= $ob['open']) {
                continue;
            }

            $obLow = (float) $ob['low'];
            $obHigh = (float) $ob['high'];
            $obHeight = $obHigh - $obLow;

            if ($obHeight <= 0.0 || $obHeight > 2.2 * $atr) {
                continue;
            }

            $localLow = min((float) $candles[$i - 1]['low'], (float) $candles[$i - 2]['low'], $obLow);
            $displaced = false;
            $maxBodyRatio = 0.0;
            for ($j = $i + 1; $j <= min($n - 1, $i + 3); $j++) {
                $bar = $candles[$j];
                $ratio = $this->candleBodyRatio($bar);
                if ($bar['close'] < $bar['open'] && $bar['close'] < $localLow && ($obHigh - $bar['close']) >= 1.5 * $atr && $ratio >= 0.48) {
                    $displaced = true;
                    $maxBodyRatio = max($maxBodyRatio, $ratio);
                }
            }
            if (! $displaced) {
                continue;
            }

            $touchedOrBroken = false;
            for ($k = $i + 2; $k < $n - 1; $k++) {
                if ($candles[$k]['high'] >= $obLow && $candles[$k]['close'] > $obLow) {
                    $touchedOrBroken = true;
                    break;
                }
                if ($candles[$k]['close'] > $obHigh) {
                    $touchedOrBroken = true;
                    break;
                }
            }
            if ($touchedOrBroken || $close > $obHigh) {
                continue;
            }

            $dist = $obLow - $close;
            if ($dist > 4.0 * $atr) {
                continue;
            }

            $inZone = $close >= $obLow - 0.25 * $atr;
            $obMid = ($obLow + $obHigh) / 2;
            $entry = $inZone ? $close : $obLow;
            $stop = max($obHigh + 0.35 * $atr, $entry + 1.1 * $atr);
            $risk = $stop - $entry;
            if ($risk <= 0.0) {
                continue;
            }

            $recentLow = (float) min(array_column(array_slice($candles, -45), 'low'));
            $target = min($recentLow, $entry - 2.2 * $risk);
            $rr = ($entry - $target) / $risk;
            if ($rr < 1.5) {
                continue;
            }

            $confidence = 73 + ($ema20 < $ema50 ? 7 : 0) + ($inZone ? 6 : 2) + ($maxBodyRatio >= 0.65 ? 4 : 0);

            return [
                'direction' => 'sell',
                'execution' => $inZone ? 'market' : 'limit',
                'entry' => $entry,
                'stop_loss' => $stop,
                'take_profit' => $target,
                'confidence' => min(92, $confidence),
                'note' => $inZone
                    ? sprintf('Price tapping fresh bearish Order Block (%.5f–%.5f) after BOS displacement; immediate Sell setup.', $obLow, $obHigh)
                    : sprintf('Pre-planned SMC Sell Limit at fresh bearish Order Block (%.5f–%.5f, mid %.5f); awaiting first pullback.', $obLow, $obHigh, $obMid),
            ];
        }

        return null;
    }
}
