<?php

namespace App\Billing;

/**
 * Exact money math on USD decimal strings via bcmath. Nothing is ever rounded:
 * the provider's cost has 9 decimals and the 25% markup adds at most 2 more.
 */
class Cost
{
    public const SCALE = 11;

    private const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /** What Pixelforge charges: sum of tokens x rate (USD per 1M tokens). */
    public static function provider(array $usage, array $rates): string
    {
        $micro = '0';
        foreach (self::TOKEN_TYPES as $type) {
            $micro = bcadd($micro, bcmul((string) ($usage[$type] ?? 0), (string) $rates[$type], self::SCALE), self::SCALE);
        }

        return bcdiv($micro, '1000000', self::SCALE);
    }

    /** What we charge the user. */
    public static function withMarkup(string $providerCost): string
    {
        return bcmul($providerCost, config('services.pixelforge.markup'), self::SCALE);
    }

    /**
     * User price range before submitting. Text and reasoning tokens are only known after
     * completion, so we bound them with the documented ranges; the max is what we quote.
     *
     * @return array{min: string, max: string}
     */
    public static function estimate(array $pricing, string $prompt, string $size, string $quality, int $referenceImages): array
    {
        $tokens = $pricing['tokens'];
        $textTokens = (int) ceil(mb_strlen($prompt) / $tokens['characters_per_text_token']);
        $variance = $tokens['text_token_variance'];

        $usage = fn (int $text, int $reasoning) => [
            'input_text_tokens' => $text,
            'input_image_tokens' => $referenceImages * $tokens['per_reference_image'],
            'output_tokens' => $tokens['output'][$quality][$size],
            'reasoning_tokens' => $reasoning,
        ];

        $min = $usage((int) floor($textTokens * (1 - $variance)), $tokens['reasoning'][$quality]['min']);
        $max = $usage((int) ceil($textTokens * (1 + $variance)), $tokens['reasoning'][$quality]['max']);

        return [
            'min' => self::withMarkup(self::provider($min, $pricing['rates'])),
            'max' => self::withMarkup(self::provider($max, $pricing['rates'])),
        ];
    }
}
