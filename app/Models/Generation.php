<?php

namespace App\Models;

use App\Billing\Cost;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class Generation extends Model
{
    /** Local states: submitting = not yet accepted by Pixelforge; rejected = Pixelforge refused it (nothing created). */
    public const RANK = ['submitting' => 0, 'queued' => 1, 'processing' => 2, 'succeeded' => 3, 'failed' => 3, 'rejected' => 3];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reference_images' => 'array',
            'usage' => 'array',
            'rates' => 'array',
            'error' => 'array',
            'image_url_expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinal(): bool
    {
        return self::RANK[$this->status] === 3;
    }

    /**
     * Apply a Pixelforge generation object (from webhook, POST response or polling) under a row lock.
     * Safe for duplicates and out-of-order delivery: status only moves forward, and the cost is
     * recorded exactly once, on the transition into a final state.
     */
    public static function syncFromRemote(array $remote, ?int $localId = null): ?self
    {
        $localId ??= isset($remote['metadata']['generation_id']) ? (int) $remote['metadata']['generation_id'] : null;

        return DB::transaction(function () use ($remote, $localId) {
            $generation = self::query()
                ->where('pixelforge_id', $remote['id'])
                ->when($localId, fn ($q) => $q->orWhere('id', $localId))
                ->lockForUpdate()
                ->first();

            $generation?->applyRemote($remote);

            return $generation;
        });
    }

    private function applyRemote(array $remote): void
    {
        $this->pixelforge_id ??= $remote['id'];

        if (! $this->isFinal() && self::RANK[$remote['status']] > self::RANK[$this->status]) {
            $this->status = $remote['status'];

            if ($remote['status'] === 'succeeded') {
                $this->usage = $remote['usage'];
                $this->rates = $remote['rates'];
                $this->provider_cost = Cost::provider($remote['usage'], $remote['rates']);
                $this->charged_cost = Cost::withMarkup($this->provider_cost);
                $this->image_url = $remote['image_url'];
                $this->image_url_expires_at = Carbon::parse($remote['image_url_expires_at']);
                $this->completed_at = Carbon::parse($remote['completed_at']);
            }

            if ($remote['status'] === 'failed') {
                $this->error = $remote['error'];
                $this->provider_cost = '0';
                $this->charged_cost = '0';
                $this->completed_at = isset($remote['completed_at']) ? Carbon::parse($remote['completed_at']) : now();
            }
        }

        $this->save();
    }

    public function reject(string $code, string $message): void
    {
        $this->update(['status' => 'rejected', 'error' => compact('code', 'message'), 'provider_cost' => '0', 'charged_cost' => '0']);
    }
}
