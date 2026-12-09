<?php

use App\Models\Generation;
use App\Services\Pixelforge;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Webhook delivery isn't guaranteed: poll anything that has sat unfinished for a while.
Artisan::command('pixelforge:poll', function (Pixelforge $pixelforge) {
    Generation::whereIn('status', ['queued', 'processing'])
        ->whereNotNull('pixelforge_id')
        ->where('updated_at', '<', now()->subMinutes(2))
        ->limit(20) // stay well under 60 requests/minute
        ->get()
        ->each(function (Generation $generation) use ($pixelforge) {
            $response = $pixelforge->getGeneration($generation->pixelforge_id);
            if ($response->successful()) {
                Generation::syncFromRemote($response->json());
                $this->info("{$generation->pixelforge_id}: {$response->json('status')}");
            }
        });
})->purpose('Reconcile unfinished generations with Pixelforge');

Schedule::command('pixelforge:poll')->everyMinute()->withoutOverlapping();
