<?php

namespace Tests\Feature;

use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Services\Pixelforge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PixelforgeFlowTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.pixelforge.webhook_secret' => self::SECRET, 'services.pixelforge.base_url' => 'https://pf.test/v1']);
        Http::preventStrayRequests();
    }

    private function remote(Generation $g, string $status, array $extra = []): array
    {
        return [
            'id' => 'gen_1', 'object' => 'generation', 'status' => $status,
            'metadata' => ['generation_id' => (string) $g->id],
            'usage' => null, 'rates' => null, 'image_url' => null, 'image_url_expires_at' => null, 'error' => null,
            'completed_at' => null, ...$extra,
        ];
    }

    private function succeeded(Generation $g): array
    {
        return $this->remote($g, 'succeeded', [
            'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'total_tokens' => 10411],
            'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
            'image_url' => 'https://pf.test/img.png', 'image_url_expires_at' => '2026-11-05T14:03:29Z', 'completed_at' => '2026-11-04T14:03:29Z',
        ]);
    }

    private function deliver(string $eventId, string $type, array $object, ?int $timestamp = null, ?string $secret = null)
    {
        $body = json_encode(['id' => $eventId, 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $t = $timestamp ?? time();
        $sig = hash_hmac('sha256', "{$t}.{$body}", $secret ?? self::SECRET);

        return $this->call('POST', '/webhooks/pixelforge', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => "t={$t},v1={$sig}",
        ], $body);
    }

    private function generation(string $status = 'queued'): Generation
    {
        return User::factory()->create()->generations()->create([
            'idempotency_key' => fake()->uuid(), 'status' => $status, 'prompt' => 'a cat', 'size' => '1536x1024',
            'quality' => 'high', 'reference_images' => [], 'estimated_cost' => '0.5',
        ]);
    }

    public function test_rejects_bad_or_stale_signatures(): void
    {
        $g = $this->generation();

        $this->deliver('evt_1', 'generation.succeeded', $this->succeeded($g), secret: 'whsec_wrong')->assertStatus(400);
        $this->deliver('evt_1', 'generation.succeeded', $this->succeeded($g), timestamp: time() - 301)->assertStatus(400);

        $this->assertSame('queued', $g->fresh()->status);
    }

    public function test_succeeded_records_exact_cost_with_markup_once(): void
    {
        $g = $this->generation();

        $this->deliver('evt_1', 'generation.succeeded', $this->succeeded($g))->assertOk()->assertJson(['duplicate' => false]);
        $this->deliver('evt_1', 'generation.succeeded', $this->succeeded($g))->assertOk()->assertJson(['duplicate' => true]);

        $g->refresh();
        $this->assertSame('succeeded', $g->status);
        // 12*5 + 765*10 + 6450*40 + 3184*12.5 = 305510 micro-dollars-per-million => $0.30551
        $this->assertSame('0.30551000000', $g->provider_cost);
        $this->assertSame('0.38188750000', $g->charged_cost);
    }

    public function test_out_of_order_processing_never_moves_back_or_changes_cost(): void
    {
        $g = $this->generation();

        $this->deliver('evt_2', 'generation.succeeded', $this->succeeded($g));
        $this->deliver('evt_1', 'generation.processing', $this->remote($g, 'processing'));
        $this->deliver('evt_3', 'generation.failed', $this->remote($g, 'failed', ['error' => ['code' => 'internal_error', 'message' => 'x']]));

        $g->refresh();
        $this->assertSame('succeeded', $g->status);
        $this->assertSame('0.38188750000', $g->charged_cost);
    }

    public function test_failed_generation_is_free(): void
    {
        $g = $this->generation();

        $this->deliver('evt_1', 'generation.failed', $this->remote($g, 'failed', ['error' => ['code' => 'generation_failed', 'message' => 'nope']]));

        $g->refresh();
        $this->assertSame('failed', $g->status);
        $this->assertSame(0, bccomp($g->charged_cost, '0', 11));
    }

    public function test_webhook_before_post_returns_is_matched_by_metadata(): void
    {
        $g = $this->generation('submitting');

        $this->deliver('evt_1', 'generation.processing', $this->remote($g, 'processing'));

        $this->assertSame(['processing', 'gen_1'], [$g->fresh()->status, $g->fresh()->pixelforge_id]);
    }

    public function test_submission_retries_overload_with_same_idempotency_key_then_succeeds(): void
    {
        Http::fake(['pf.test/v1/pricing' => Http::response(json_decode(file_get_contents(__DIR__.'/../fixtures/pricing.json'), true))]);
        $user = User::factory()->create();

        // The sync queue runs the job inline; a release() on the sync driver doesn't retry, so drive attempts by hand.
        Http::fake([
            'pf.test/v1/generations' => Http::sequence()
                ->push(['error' => ['code' => 'overloaded', 'type' => 'api_error', 'message' => 'busy']], 503, ['Retry-After' => '2'])
                ->push(['id' => 'gen_1', 'status' => 'queued', 'metadata' => []], 202),
        ]);
        $this->actingAs($user)->post('/generations', ['prompt' => 'a cat', 'size' => '1024x1024', 'quality' => 'low'])->assertRedirect();
        $g = $user->generations()->first();
        $this->assertSame('submitting', $g->status);

        (new SubmitGeneration($g))->handle(app(Pixelforge::class));

        $this->assertSame(['queued', 'gen_1'], [$g->fresh()->status, $g->fresh()->pixelforge_id]);
        $keys = collect(Http::recorded())->map(fn ($r) => $r[0]->header('Idempotency-Key')[0] ?? null)->filter()->unique();
        $this->assertSame([$g->idempotency_key], $keys->values()->all());
    }

    public function test_content_policy_rejection_is_final_and_free(): void
    {
        Http::fake([
            'pf.test/v1/pricing' => Http::response(json_decode(file_get_contents(__DIR__.'/../fixtures/pricing.json'), true)),
            'pf.test/v1/generations' => Http::response(['error' => ['code' => 'content_policy_violation', 'message' => 'Prompt rejected']], 400),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post('/generations', ['prompt' => '[blocked]', 'size' => '1024x1024', 'quality' => 'low']);

        $g = $user->generations()->first();
        $this->assertSame('rejected', $g->status);
        $this->assertSame('content_policy_violation', $g->error['code']);
    }
}
