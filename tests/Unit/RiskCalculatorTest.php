<?php

namespace Tests\Unit;

use App\Models\Market;
use App\Services\RiskCalculatorService;
use PHPUnit\Framework\TestCase;

class RiskCalculatorTest extends TestCase
{
    private RiskCalculatorService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new RiskCalculatorService();
    }

    private function market(string $symbol, string $category): Market
    {
        $market = new Market();
        $market->symbol = $symbol;
        $market->category = $category;

        return $market;
    }

    public function test_calculates_standard_forex_pair_accurately(): void
    {
        $result = $this->service->calculate($this->market('EURUSD', 'forex'), 10000, 1.0, 1.0850, 1.0800);

        $this->assertSame(100.0, $result['risk_amount']);
        $this->assertSame(50.0, $result['stop_pips']);
        $this->assertSame(0.2, $result['lot_size']);
    }

    public function test_calculates_jpy_forex_pair_with_dynamic_pip_value(): void
    {
        $result = $this->service->calculate($this->market('USDJPY', 'forex'), 10000, 1.0, 150.00, 149.50);

        $this->assertSame(100.0, $result['risk_amount']);
        $this->assertSame(50.0, $result['stop_pips']);
        // pip value = 1000 / 150 = 6.6667 => 100 / (50 * 6.6667) = 0.300 lots
        $this->assertSame(0.3, $result['lot_size']);
    }

    public function test_calculates_xauusd_gold_100oz_contract_accurately(): void
    {
        $result = $this->service->calculate($this->market('XAUUSD', 'metals'), 10000, 1.0, 2650.00, 2640.00);

        $this->assertSame(100.0, $result['risk_amount']);
        $this->assertSame(100.0, $result['stop_pips']);
        // $10 move * 100 oz = $1000/lot => $100 risk = 0.100 lot
        $this->assertSame(0.1, $result['lot_size']);
    }

    public function test_calculates_xagusd_silver_5000oz_contract_accurately(): void
    {
        $result = $this->service->calculate($this->market('XAGUSD', 'metals'), 10000, 1.0, 31.00, 30.80);

        $this->assertSame(100.0, $result['risk_amount']);
        $this->assertSame(20.0, $result['stop_pips']);
        // $0.20 move * 5000 oz = $1000/lot => $100 risk = 0.100 lot
        $this->assertSame(0.1, $result['lot_size']);
    }

    public function test_calculates_crypto_and_indices_contracts_accurately(): void
    {
        $btc = $this->service->calculate($this->market('BTCUSD', 'crypto'), 10000, 1.0, 95000, 94000);
        $this->assertSame(1000.0, $btc['stop_pips']);
        $this->assertSame(0.1, $btc['lot_size']);

        $us30 = $this->service->calculate($this->market('US30', 'indices'), 10000, 1.0, 43000, 42800);
        $this->assertSame(200.0, $us30['stop_pips']);
        $this->assertSame(0.5, $us30['lot_size']);
    }
}
