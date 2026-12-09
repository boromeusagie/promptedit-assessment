<?php

namespace App\Http\Controllers;

use App\Models\Generation;
use App\Models\WebhookEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PixelforgeWebhookController extends Controller
{
    private const TOLERANCE_SECONDS = 300;

    public function __invoke(Request $request)
    {
        $body = $request->getContent();

        if (! $this->validSignature($body, (string) $request->header('Pixelforge-Signature'))) {
            return response()->json(['error' => 'invalid signature'], 400);
        }

        $event = json_decode($body, true);
        if (($event['type'] ?? null) === 'ping') {
            return response()->json(['ok' => true]);
        }

        // Recording the event id and applying it share one transaction: a duplicate is a no-op,
        // and if applying fails the id is rolled back so Pixelforge's retry is processed.
        $duplicate = DB::transaction(function () use ($event) {
            if (WebhookEvent::insertOrIgnore(['id' => $event['id'], 'type' => $event['type'], 'received_at' => now()]) === 0) {
                return true;
            }

            if (! Generation::syncFromRemote($event['data']['object'])) {
                Log::warning('Pixelforge webhook for unknown generation', ['event' => $event['id']]);
            }

            return false;
        });

        return response()->json(['ok' => true, 'duplicate' => $duplicate]);
    }

    private function validSignature(string $body, string $header): bool
    {
        parse_str(str_replace(',', '&', $header), $parts);
        $timestamp = (int) ($parts['t'] ?? 0);
        $signature = (string) ($parts['v1'] ?? '');

        if ($signature === '' || abs(time() - $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$timestamp}.{$body}", (string) config('services.pixelforge.webhook_secret'));

        return hash_equals($expected, $signature);
    }
}
