<?php

namespace App\Domain\Strategies\Concerns;

trait UsesSwings
{
    /**
     * @return array{0: array<int, array{time:int, price:float, index:int}>, 1: array<int, array{time:int, price:float, index:int}>}
     */
    protected function swings(array $candles, int $window = 5): array
    {
        $highs = $lows = [];
        $n = count($candles);
        for ($i = $window; $i < $n - $window; $i++) {
            $isHigh = $isLow = true;
            for ($j = $i - $window; $j <= $i + $window; $j++) {
                if ($j === $i) {
                    continue;
                }
                if ($j < $i ? $candles[$j]['high'] >= $candles[$i]['high'] : $candles[$j]['high'] > $candles[$i]['high']) {
                    $isHigh = false;
                }
                if ($j < $i ? $candles[$j]['low'] <= $candles[$i]['low'] : $candles[$j]['low'] < $candles[$i]['low']) {
                    $isLow = false;
                }
            }
            if ($isHigh) {
                $highs[] = ['time' => $candles[$i]['time'], 'price' => $candles[$i]['high'], 'index' => $i];
            }
            if ($isLow) {
                $lows[] = ['time' => $candles[$i]['time'], 'price' => $candles[$i]['low'], 'index' => $i];
            }
        }

        return [$highs, $lows];
    }

    /** True Range ATR over the last $period candles. */
    protected function atr(array $candles, int $period = 14): float
    {
        $n = count($candles);
        if ($n === 0) {
            return 0.0;
        }
        $start = max(1, $n - $period);
        $sum = 0.0;
        $count = 0;

        for ($i = $start; $i < $n; $i++) {
            $high = (float) $candles[$i]['high'];
            $low = (float) $candles[$i]['low'];
            $prevClose = (float) $candles[$i - 1]['close'];
            $tr = max($high - $low, abs($high - $prevClose), abs($low - $prevClose));
            $sum += $tr;
            $count++;
        }

        if ($count === 0) {
            return (float) ($candles[0]['high'] - $candles[0]['low']);
        }

        return $sum / $count;
    }

    protected function ema(array $values, int $period): float
    {
        if ($values === []) {
            return 0.0;
        }
        $k = 2 / ($period + 1);
        $ema = (float) $values[0];
        foreach ($values as $v) {
            $ema = (float) $v * $k + $ema * (1 - $k);
        }

        return $ema;
    }

    protected function rsi(array $closes, int $period = 14): float
    {
        $n = count($closes);
        if ($n < 2) {
            return 50.0;
        }
        $gains = $losses = [];
        for ($i = 1; $i < $n; $i++) {
            $diff = (float) $closes[$i] - (float) $closes[$i - 1];
            $gains[] = max($diff, 0.0);
            $losses[] = max(-$diff, 0.0);
        }
        $gains = array_slice($gains, -$period);
        $losses = array_slice($losses, -$period);
        $avgGain = array_sum($gains) / max(1, count($gains));
        $avgLoss = array_sum($losses) / max(1, count($losses));

        if ($avgLoss == 0.0) {
            return 100.0;
        }

        return 100.0 - (100.0 / (1.0 + ($avgGain / $avgLoss)));
    }

    protected function candleBodyRatio(array $candle): float
    {
        $range = (float) $candle['high'] - (float) $candle['low'];
        if ($range <= 0.0) {
            return 0.0;
        }

        return abs((float) $candle['close'] - (float) $candle['open']) / $range;
    }

    protected function lastClose(array $candles): float
    {
        return (float) end($candles)['close'];
    }
}
