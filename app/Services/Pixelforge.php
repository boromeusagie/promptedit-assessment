<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class Pixelforge
{
    public function createGeneration(array $params, string $idempotencyKey): Response
    {
        return $this->http()->withHeader('Idempotency-Key', $idempotencyKey)->post('generations', $params);
    }

    public function getGeneration(string $id): Response
    {
        return $this->http()->get("generations/{$id}");
    }

    public function usage(string $startDate, string $endDate): Response
    {
        return $this->http()->get('usage', ['start_date' => $startDate, 'end_date' => $endDate]);
    }

    /** Public price list; rates can change, so cache briefly instead of hardcoding. */
    public function pricing(): array
    {
        return Cache::remember('pixelforge.pricing', now()->addMinutes(10),
            fn () => Http::baseUrl(config('services.pixelforge.base_url'))->acceptJson()->timeout(10)->get('pricing')->throw()->json());
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.pixelforge.base_url'))
            ->withToken(config('services.pixelforge.key'))
            ->acceptJson()
            ->timeout(15);
    }
}
