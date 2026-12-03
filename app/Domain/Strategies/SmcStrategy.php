<?php

namespace App\Domain\Strategies;

use App\Domain\Strategies\Concerns\UsesSwings;

/**
 * Smart Money Concepts: detects unmitigated institutional Order Blocks formed
 * before displacement / BOS moves.
 * - If price is inside/touching the Order Block right now => immediate zone entry.
 * - If price has not pulled back to the Order Block yet => pre-planned Limit order.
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
        return 'Trades institutional order flow: identifies unmitigated order blocks after displacement/BOS — entering immediately when price taps the zone or placing a pre-planned Limit order ahead of time.';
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

        [$highs, $lows] = $this->swings($candles);
        $close = $this->lastClose($candles);
        $atr = $this->atr($candles);
        if ($atr <= 0.0) {
            return null;
        }

        $closes = array_column($candles, 'close');
        $ema20 = $this->ema($closes, 20);
        $ema50 = $this->ema($closes, 50);

        $bullCandidate = $this->findBullishOrderBlock($candles, $highs, $lows, $close, $atr, $ema20, $ema50);
        $bearCandidate = $this->findBearishOrderBlock($candles, $highs, $lows, $close, $atr, $ema20, $ema50);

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

    private function findBullishOrderBlock(array $candles, array $highs, array $lows, float $close, float $atr, float $ema20, float $ema50): ?array
    {
        $n = count($candles);
        $start = max(2, $n - 100);

        // Scan most recent bearish candle followed by strong bullish displacement
        for ($i = $n - 3; $i >= $start; $i--) {
            $ob = $candles[$i];
            if ($ob['close'] >= $ob['open']) {
                continue;
            }

            // Verify bullish displacement within next 1..3 candles
            $displaced = false;
            $impulseHigh = (float) $ob['high'];
            for ($j = $i + 1; $j <= min($n - 1, $i + 3); $j++) {
                $bar = $candles[$j];
                $impulseHigh = max($impulseHigh, (float) $bar['high']);
                if ($bar['close'] > $bar['open'] && ($bar['close'] - (float) $ob['low']) >= 1.3 * $atr && $this->candleBodyRatio($bar) >= 0.45) {
                    $displaced = true;
                }
            }
            if (! $displaced) {
                continue;
            }

            $obLow = (float) $ob['low'];
            $obHigh = (float) $ob['high'];
            $obMid = ($obLow + $obHigh) / 2;

            // Ensure OB has not been invalidated by a close below OB low
            $broken = false;
            for ($k = $i + 2; $k < $n; $k++) {
                if ($candles[$k]['close'] < $obLow) {
                    $broken = true;
                    break;
                }
            }
            if ($broken || $close < $obLow) {
                continue;
            }

            $dist = $close - $obHigh;
            if ($dist > 6.5 * $atr) {
                continue;
            }

            $inZone = $close <= $obHigh + 0.35 * $atr;
            $entry = $inZone ? $close : $obMid;
            $stop = min($obLow - 0.4 * $atr, $entry - 1.2 * $atr);
            $risk = $entry - $stop;
            if ($risk <= 0.0) {
                continue;
            }

            $recentHigh = (float) max(array_column(array_slice($candles, -60), 'high'));
            $target = max($recentHigh, $entry + 2.2 * $risk);
            $rr = ($target - $entry) / $risk;
            if ($rr < 1.5) {
                continue;
            }

            $confidence = 72 + ($ema20 > $ema50 ? 8 : 0) + ($inZone ? 6 : 2) + ($rr >= 2.2 ? 4 : 0);

            return [
                'direction' => 'buy',
                'execution' => $inZone ? 'market' : 'limit',
                'entry' => $entry,
                'stop_loss' => $stop,
                'take_profit' => $target,
                'confidence' => min(92, $confidence),
                'note' => $inZone
                    ? sprintf('Price tapping bullish SMC Order Block (%.5f–%.5f) after displacement; immediate Buy setup.', $obLow, $obHigh)
                    : sprintf('Pre-planned SMC Buy Limit at fresh bullish Order Block (%.5f–%.5f); awaiting pullback.', $obLow, $obHigh),
            ];
        }

        // Fallback to last swing low demand origin if uptrend structure exists
        if (count($lows) >= 1 && count($highs) >= 1) {
            $lastLow = (float) end($lows)['price'];
            $lastHigh = (float) end($highs)['price'];
            if ($close > $lastLow && ($close - $lastLow) <= 6.5 * $atr) {
                $inZone = $close <= $lastLow + 0.6 * $atr;
                $entry = $inZone ? $close : ($lastLow + 0.25 * $atr);
                $stop = $lastLow - 0.7 * $atr;
                $risk = $entry - $stop;
                if ($risk > 0.0) {
                    $target = max($lastHigh, $entry + 2.0 * $risk);
                    return [
                        'direction' => 'buy',
                        'execution' => $inZone ? 'market' : 'limit',
                        'entry' => $entry,
                        'stop_loss' => $stop,
                        'take_profit' => $target,
                        'confidence' => $ema20 > $ema50 ? 74 : 66,
                        'note' => $inZone
                            ? sprintf('Price tapping SMC swing demand origin near %.5f; immediate Buy setup.', $lastLow)
                            : sprintf('Pre-planned SMC Buy Limit at swing demand origin (%.5f); targeting %.5f.', $entry, $target),
                    ];
                }
            }
        }

        return null;
    }

    private function findBearishOrderBlock(array $candles, array $highs, array $lows, float $close, float $atr, float $ema20, float $ema50): ?array
    {
        $n = count($candles);
        $start = max(2, $n - 100);

        for ($i = $n - 3; $i >= $start; $i--) {
            $ob = $candles[$i];
            if ($ob['close'] <= $ob['open']) {
                continue;
            }

            $displaced = false;
            for ($j = $i + 1; $j <= min($n - 1, $i + 3); $j++) {
                $bar = $candles[$j];
                if ($bar['close'] < $bar['open'] && ((float) $ob['high'] - $bar['close']) >= 1.3 * $atr && $this->candleBodyRatio($bar) >= 0.45) {
                    $displaced = true;
                }
            }
            if (! $displaced) {
                continue;
            }

            $obLow = (float) $ob['low'];
            $obHigh = (float) $ob['high'];
            $obMid = ($obLow + $obHigh) / 2;

            $broken = false;
            for ($k = $i + 2; $k < $n; $k++) {
                if ($candles[$k]['close'] > $obHigh) {
                    $broken = true;
                    break;
                }
            }
            if ($broken || $close > $obHigh) {
                continue;
            }

            $dist = $obLow - $close;
            if ($dist > 6.5 * $atr) {
                continue;
            }

            $inZone = $close >= $obLow - 0.35 * $atr;
            $entry = $inZone ? $close : $obMid;
            $stop = max($obHigh + 0.4 * $atr, $entry + 1.2 * $atr);
            $risk = $stop - $entry;
            if ($risk <= 0.0) {
                continue;
            }

            $recentLow = (float) min(array_column(array_slice($candles, -60), 'low'));
            $target = min($recentLow, $entry - 2.2 * $risk);
            $rr = ($entry - $target) / $risk;
            if ($rr < 1.5) {
                continue;
            }

            $confidence = 72 + ($ema20 < $ema50 ? 8 : 0) + ($inZone ? 6 : 2) + ($rr >= 2.2 ? 4 : 0);

            return [
                'direction' => 'sell',
                'execution' => $inZone ? 'market' : 'limit',
                'entry' => $entry,
                'stop_loss' => $stop,
                'take_profit' => $target,
                'confidence' => min(92, $confidence),
                'note' => $inZone
                    ? sprintf('Price tapping bearish SMC Order Block (%.5f–%.5f) after displacement; immediate Sell setup.', $obLow, $obHigh)
                    : sprintf('Pre-planned SMC Sell Limit at fresh bearish Order Block (%.5f–%.5f); awaiting pullback.', $obLow, $obHigh),
            ];
        }

        if (count($highs) >= 1 && count($lows) >= 1) {
            $lastHigh = (float) end($highs)['price'];
            $lastLow = (float) end($lows)['price'];
            if ($close < $lastHigh && ($lastHigh - $close) <= 6.5 * $atr) {
                $inZone = $close >= $lastHigh - 0.6 * $atr;
                $entry = $inZone ? $close : ($lastHigh - 0.25 * $atr);
                $stop = $lastHigh + 0.7 * $atr;
                $risk = $stop - $entry;
                if ($risk > 0.0) {
                    $target = min($lastLow, $entry - 2.0 * $risk);
                    return [
                        'direction' => 'sell',
                        'execution' => $inZone ? 'market' : 'limit',
                        'entry' => $entry,
                        'stop_loss' => $stop,
                        'take_profit' => $target,
                        'confidence' => $ema20 < $ema50 ? 74 : 66,
                        'note' => $inZone
                            ? sprintf('Price tapping SMC swing supply origin near %.5f; immediate Sell setup.', $lastHigh)
                            : sprintf('Pre-planned SMC Sell Limit at swing supply origin (%.5f); targeting %.5f.', $entry, $target),
                    ];
                }
            }
        }

        return null;
    }
}
