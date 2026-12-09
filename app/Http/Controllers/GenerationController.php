<?php

namespace App\Http\Controllers;

use App\Billing\Cost;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Services\Pixelforge;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;

class GenerationController extends Controller
{
    private const SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    private const QUALITIES = ['low', 'medium', 'high'];

    public function index(Request $request, Pixelforge $pixelforge)
    {
        return Inertia::render('Generations/Index', [
            'pricing' => $pixelforge->pricing(),
            'sizes' => self::SIZES,
            'qualities' => self::QUALITIES,
            'generations' => $request->user()->generations()->latest('id')->limit(50)->get()
                ->map(fn (Generation $g) => [
                    ...$g->only('id', 'status', 'prompt', 'size', 'quality', 'reference_images', 'estimated_cost', 'charged_cost', 'usage', 'error', 'image_url'),
                    'image_url_expires_at' => $g->image_url_expires_at?->toIso8601String(),
                    'created_at' => $g->created_at->toIso8601String(),
                    'completed_at' => $g->completed_at?->toIso8601String(),
                ]),
        ]);
    }

    public function estimate(Request $request, Pixelforge $pixelforge)
    {
        $data = $this->validated($request);

        return Cost::estimate($pixelforge->pricing(), $data['prompt'] ?? '', $data['size'], $data['quality'], count($data['reference_images'] ?? []));
    }

    public function store(Request $request, Pixelforge $pixelforge)
    {
        $data = $this->validated($request, promptRequired: true);
        $references = array_values(array_filter($data['reference_images'] ?? []));

        $generation = $request->user()->generations()->create([
            'idempotency_key' => (string) Str::uuid(),
            'status' => 'submitting',
            'prompt' => $data['prompt'],
            'size' => $data['size'],
            'quality' => $data['quality'],
            'reference_images' => $references,
            'estimated_cost' => Cost::estimate($pixelforge->pricing(), $data['prompt'], $data['size'], $data['quality'], count($references))['max'],
        ]);

        SubmitGeneration::dispatch($generation);

        return back();
    }

    private function validated(Request $request, bool $promptRequired = false): array
    {
        return $request->validate([
            'prompt' => [$promptRequired ? 'required' : 'nullable', 'string', 'max:4000'],
            'size' => ['required', 'in:'.implode(',', self::SIZES)],
            'quality' => ['required', 'in:'.implode(',', self::QUALITIES)],
            'reference_images' => ['nullable', 'array', 'max:4'],
            'reference_images.*' => ['nullable', 'url:http,https', 'max:2048'],
        ]);
    }
}
