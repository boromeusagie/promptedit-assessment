<?php

namespace App\Jobs;

use App\Models\Generation;
use App\Services\Pixelforge;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends a generation to Pixelforge. Retries rate limits, concurrency limits, overloads and
 * network errors with backoff; the Idempotency-Key makes every retry safe (never a second generation).
 */
class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    private const RETRYABLE = ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded'];

    public function __construct(public Generation $generation) {}

    public function backoff(): array
    {
        return [2, 5, 10, 20, 40, 60, 60];
    }

    public function handle(Pixelforge $pixelforge): void
    {
        $generation = $this->generation->fresh();
        if ($generation->status !== 'submitting') {
            return; // a webhook already told us it was accepted
        }

        $response = $pixelforge->createGeneration([
            'prompt' => $generation->prompt,
            'size' => $generation->size,
            'quality' => $generation->quality,
            'reference_images' => $generation->reference_images,
            'metadata' => ['generation_id' => (string) $generation->id],
        ], $generation->idempotency_key);

        if ($response->successful()) {
            Generation::syncFromRemote($response->json(), $generation->id);

            return;
        }

        $error = $response->json('error') ?? [];
        $code = $error['code'] ?? 'http_'.$response->status();

        if (in_array($code, self::RETRYABLE, true) || $response->serverError()) {
            // Back off further each attempt, never sooner than Pixelforge asks.
            $wait = max((int) $response->header('Retry-After'), $this->backoff()[$this->attempts() - 1] ?? 60);
            $this->release($wait);

            return;
        }

        // Anything else (content policy, validation, daily limit, bad key) won't succeed on retry.
        $generation->reject($code, $error['message'] ?? 'Pixelforge rejected the request.');
    }

    public function failed(?Throwable $e): void
    {
        $generation = $this->generation->fresh();
        if ($generation->status === 'submitting') {
            $generation->reject('unavailable', 'Pixelforge stayed busy or unreachable after several retries. You were not charged; please try again.');
        }
    }
}
