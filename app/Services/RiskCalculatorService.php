<?php

namespace App\Services;

use App\Models\Market;

class RiskCalculatorService
{
    /**
     * Calculate risk-based position size using standard contract sizes per asset class.
     * Note: Broker contract specs can vary, so always confirm in your broker terminal.
     */
    public function calculate(Market $market, float $balance, float $riskPct, float $entry, float $stop): array
    {
        $riskAmount = $balance * ($riskPct / 100);
        $distance = abs($entry - $stop);
        $symbol = strtoupper($market->symbol);

        if ($market->category === 'forex') {
            if (str_contains($symbol, 'JPY')) {
                $pipSize = 0.01;
                $pipValuePerLot = $entry > 0 ? (1000.0 / $entry) : 6.5;
            } else {
                $pipSize = 0.0001;
                $pipValuePerLot = 10.0;
            }
        } elseif ($symbol === 'XAUUSD') {
            // 1 standard lot Gold = 100 oz -> $0.10 pip = $10/lot ($1.00 move = $100/lot)
            $pipSize = 0.1;
            $pipValuePerLot = 10.0;
        } elseif ($symbol === 'XAGUSD') {
            // 1 standard lot Silver = 5,000 oz -> $0.01 move = $50/lot
            $pipSize = 0.01;
            $pipValuePerLot = 50.0;
        } elseif ($market->category === 'crypto') {
            // 1 standard lot Crypto CFD = 1 coin -> $1.00 move = $1/lot
            $pipSize = 1.0;
            $pipValuePerLot = 1.0;
        } else {
            // Indices (e.g. US30): 1 standard lot = $1 per 1.0 index point
            $pipSize = 1.0;
            $pipValuePerLot = 1.0;
        }

        $stopPips = $pipSize > 0 ? $distance / $pipSize : 0.0;
        $lots = ($stopPips > 0 && $pipValuePerLot > 0)
            ? $riskAmount / ($stopPips * $pipValuePerLot)
            : 0.0;

        return [
            'risk_amount' => round($riskAmount, 2),
            'stop_distance' => round($distance, $market->precision()),
            'stop_pips' => round($stopPips, 1),
            'lot_size' => round(max(0, $lots), 3),
        ];
    }
}
