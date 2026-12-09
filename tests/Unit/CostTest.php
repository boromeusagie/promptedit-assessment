<?php

namespace Tests\Unit;

use App\Billing\Cost;
use Tests\TestCase;

class CostTest extends TestCase
{
    private const RATES = ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'];

    public function test_provider_cost_matches_the_documented_worked_example(): void
    {
        $usage = ['input_text_tokens' => 115, 'input_image_tokens' => 1530, 'output_tokens' => 6450, 'reasoning_tokens' => 8000];

        $this->assertSame('0.37387500000', Cost::provider($usage, self::RATES));
    }

    public function test_markup_is_exact_even_below_a_nanodollar(): void
    {
        $this->assertSame('0.00000000125', Cost::withMarkup('0.000000001'));
        $this->assertSame('0.46734375000', Cost::withMarkup('0.373875000'));
    }

    public function test_estimate_max_is_the_documented_maximum_plus_markup(): void
    {
        $pricing = json_decode(file_get_contents(__DIR__.'/../fixtures/pricing.json'), true);

        $estimate = Cost::estimate($pricing, str_repeat('a', 400), '1536x1024', 'high', 2);

        $this->assertSame('0.46734375000', $estimate['max']);
        $this->assertSame(-1, bccomp($estimate['min'], $estimate['max'], 11));
    }
}
