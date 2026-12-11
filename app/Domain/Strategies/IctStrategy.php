<?php

namespace App\Domain\Strategies;

use App\Domain\Strategies\Concerns\UsesSwings;

/**
 * ICT (Inner Circle Trader): strict first-touch unmitigated Fair Value Gaps (FVG).
 */
class IctStrategy implements StrategyInterface
{
    use UsesSwings;

    public function code(): string
    {
        return 'ICT';
    }

    public function name(): string
    {
        return 'ICT Concepts';
    }

    public function description(): string
    {
        return 'Identifies first-touch unmitigated Fair Value Gaps (FVG) aligned with dealing range liquidity — entering at the gap or pre-planning a Limit order.';
    }

    public function concepts(): array
    {
        return ['Fair value gaps', 'First-touch imbalance', 'Premium / discount', 'Draw on liquidity', 'Limit & Zone entries'];
    }

    public function analyze(array $candles, ?string $preferredBias = null): ?array
    {
        $n = count($candles);
        if ($n < 55) {
            return null;
        }

        $recent = array_slice($candles, -60);
        $rangeHigh = (float) max(array_column($recent, 'high'));
        $rangeLow = (float) min(array_column($recent, 'low'));
        $rangeSpan = $rangeHigh - $rangeLow;
        if ($rangeSpan <= 0.0) {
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
            : $this->findBullishFvg($candles, $n, $close, $atr, $rangeHigh, $rangeLow, $rangeSpan, $ema20, $ema50, $preferredBias);

        $bearCandidate = $preferredBias === 'bullish'
            ? null
            : $this->findBearishFvg($candles, $n, $close, $atr, $rangeHigh, $rangeLow, $rangeSpan, $ema20, $ema50, $preferredBias);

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

    private function findBullishFvg(array $candles, int $n, float $close, float $atr, float $rangeHigh, float $rangeLow, float $rangeSpan, float $ema20, float $ema50, ?string $preferredBias): ?array
    {
        $rangePct = (($close - $rangeLow) / $rangeSpan) * 100;
        if ($preferredBias !== 'bullish' && $rangePct > 55) {
            return null;
        }

        for ($i = $n - 1; $i >= max(2, $n - 45); $i--) {
            $a = $candles[$i - 2];
            $b = $candles[$i - 1];
            $c = $candles[$i];

            $bullGap = (float) $c['low'] - (float) $a['high'];
            if ($bullGap < 0.22 * $atr || $bullGap > 2.5 * $atr || $b['close'] <= $b['open']) {
                continue;
            }

            $fvgLow = (float) $a['high'];
            $fvgHigh = (float) $c['low'];
            $fvgMid = ($fvgLow + $fvgHigh) / 2;

            // Require unmitigated first-touch FVG (never deeply filled or closed below prior to now)
            $alreadyUsed = false;
            for ($k = $i + 1; $k < $n - 1; $k++) {
                if ($candles[$k]['low'] <= $fvgLow + 0.25 * $bullGap || $candles[$k]['close'] < $fvgLow) {
                    $alreadyUsed = true;
                    break;
                }
            }
            if ($alreadyUsed || $close < $fvgLow || ($close - $fvgHigh) > 4.5 * $atr) {
                continue;
            }

            $inZone = $close <= $fvgHigh + 0.2 * $atr;
            $entry = $inZone ? $close : $fvgMid;
            $stop = min($fvgLow, (float) $b['low']) - 0.45 * $atr;
            $risk = $entry - $stop;
            if ($risk <= 0.0) {
                continue;
            }

            $target = max($rangeHigh, $entry + 2.0 * $risk);
            $rr = ($target - $entry) / $risk;
            if ($rr < 1.5) {
                continue;
            }

            $confidence = 71
                + ($bullGap >= 0.4 * $atr ? 6 : 2)
                + ($inZone ? 6 : 2)
                + ($ema20 > $ema50 ? 6 : 0)
                + ($rr >= 2.2 ? 3 : 0);

            return [
                'direction' => 'buy',
                'execution' => $inZone ? 'market' : 'limit',
                'entry' => $entry,
                'stop_loss' => $stop,
                'take_profit' => $target,
                'confidence' => min(90, $confidence),
                'note' => $inZone
                    ? sprintf('Price tapping unmitigated bullish FVG (%.5f–%.5f) at %.0f%% range; immediate Buy setup.', $fvgLow, $fvgHigh, $rangePct)
                    : sprintf('Pre-planned ICT Buy Limit inside unmitigated bullish FVG (%.5f–%.5f); targeting %.5f.', $fvgLow, $fvgHigh, $target),
            ];
        }

        return null;
    }

    private function findBearishFvg(array $candles, int $n, float $close, float $atr, float $rangeHigh, float $rangeLow, float $rangeSpan, float $ema20, float $ema50, ?string $preferredBias): ?array
    {
        $rangePct = (($close - $rangeLow) / $rangeSpan) * 100;
        if ($preferredBias !== 'bearish' && $rangePct < 45) {
            return null;
        }

        for ($i = $n - 1; $i >= max(2, $n - 45); $i--) {
            $a = $candles[$i - 2];
            $b = $candles[$i - 1];
            $c = $candles[$i];

            $bearGap = (float) $a['low'] - (float) $c['high'];
            if ($bearGap < 0.22 * $atr || $bearGap > 2.5 * $atr || $b['close'] >= $b['open']) {
                continue;
            }

            $fvgHigh = (float) $a['low'];
            $fvgLow = (float) $c['high'];
            $fvgMid = ($fvgLow + $fvgHigh) / 2;

            $alreadyUsed = false;
            for ($k = $i + 1; $k < $n - 1; $k++) {
                if ($candles[$k]['high'] >= $fvgHigh - 0.25 * $bearGap || $candles[$k]['close'] > $fvgHigh) {
                    $alreadyUsed = true;
                    break;
                }
            }
            if ($alreadyUsed || $close > $fvgHigh || ($fvgLow - $close) > 4.5 * $atr) {
                continue;
            }

            $inZone = $close >= $fvgLow - 0.2 * $atr;
            $entry = $inZone ? $close : $fvgMid;
            $stop = max($fvgHigh, (float) $b['high']) + 0.45 * $atr;
            $risk = $stop - $entry;
            if ($risk <= 0.0) {
                continue;
            }

            $target = min($rangeLow, $entry - 2.0 * $risk);
            $rr = ($entry - $target) / $risk;
            if ($rr < 1.5) {
                continue;
            }

            $confidence = 71
                + ($bearGap >= 0.4 * $atr ? 6 : 2)
                + ($inZone ? 6 : 2)
                + ($ema20 < $ema50 ? 6 : 0)
                + ($rr >= 2.2 ? 3 : 0);

            return [
                'direction' => 'sell',
                'execution' => $inZone ? 'market' : 'limit',
                'entry' => $entry,
                'stop_loss' => $stop,
                'take_profit' => $target,
                'confidence' => min(90, $confidence),
                'note' => $inZone
                    ? sprintf('Price tapping unmitigated bearish FVG (%.5f–%.5f) at %.0f%% range; immediate Sell setup.', $fvgLow, $fvgHigh, $rangePct)
                    : sprintf('Pre-planned ICT Sell Limit inside unmitigated bearish FVG (%.5f–%.5f); targeting %.5f.', $fvgLow, $fvgHigh, $target),
            ];
        }

        return null;
    }
}
