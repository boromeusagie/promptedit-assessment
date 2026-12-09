<script setup>
import { computed, ref, watch } from 'vue';
import { router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { usd } from '../../money';

const props = defineProps({ pricing: Object, sizes: Array, qualities: Array, generations: Array });
const user = computed(() => usePage().props.auth.user);

const form = useForm({ prompt: '', size: '1024x1024', quality: 'medium', reference_images: [] });

// Live estimate from the server, so the quoted price uses exactly the same formula we store.
const estimate = ref(null);
let timer;
watch(
    () => [form.prompt, form.size, form.quality, form.reference_images.filter(Boolean).length],
    () => {
        clearTimeout(timer);
        timer = setTimeout(async () => {
            const params = new URLSearchParams({ prompt: form.prompt, size: form.size, quality: form.quality });
            form.reference_images.filter(Boolean).forEach((url) => params.append('reference_images[]', url));
            const res = await fetch(`/estimate?${params}`, { headers: { Accept: 'application/json' } });
            estimate.value = res.ok ? await res.json() : null;
        }, 250);
    },
    { immediate: true },
);

function submit() {
    form.post('/generations', { preserveScroll: true, onSuccess: () => form.reset('prompt', 'reference_images') });
}

// Poll while anything is still in flight; webhooks update the DB, polling updates the page.
const inFlight = computed(() => props.generations.some((g) => ['submitting', 'queued', 'processing'].includes(g.status)));
const { start, stop } = usePoll(2000, { only: ['generations'] }, { autoStart: false });
watch(inFlight, (active) => (active ? start() : stop()), { immediate: true });

const statusStyle = {
    submitting: 'bg-white/10 text-white/80 ring-white/20',
    queued: 'bg-amber-400/15 text-amber-300 ring-amber-400/30',
    processing: 'bg-sky-400/15 text-sky-300 ring-sky-400/30',
    succeeded: 'bg-accent/15 text-accent ring-accent/30',
    failed: 'bg-red-500/15 text-red-300 ring-red-400/30',
    rejected: 'bg-red-500/15 text-red-300 ring-red-400/30',
};
const statusHint = {
    submitting: 'Sending to Pixelforge (retries automatically if it is busy)',
    queued: 'Waiting in Pixelforge’s queue',
    processing: 'Generating your image',
};
const expired = (g) => g.image_url_expires_at && new Date(g.image_url_expires_at) < new Date();
const totalCharged = computed(() => props.generations.reduce((sum, g) => sum + Number(g.charged_cost ?? 0), 0));

// Native <dialog>: Esc to close, focus trapping and backdrop come for free.
const viewer = ref(null);
const viewing = ref(null);
function view(g) {
    viewing.value = g;
    viewer.value.showModal();
}
</script>

<template>
    <div class="mx-auto max-w-5xl px-4 pb-16 sm:px-6">
        <header class="flex items-center justify-between gap-4 py-5">
            <h1 class="font-display text-xl font-extrabold tracking-[-0.04em] sm:text-2xl">
                Pixelforge <span class="text-accent">Studio</span>
            </h1>
            <div class="flex min-w-0 items-center gap-3 text-sm text-white/62">
                <span class="truncate">{{ user.name }}</span>
                <button type="button" class="btn-secondary shrink-0" @click="router.post('/logout')">Sign out</button>
            </div>
        </header>

        <div class="mb-6 mt-4 sm:mt-6">
            <h2 class="text-4xl font-extrabold leading-[1.05] tracking-[-0.05em] sm:text-5xl">
                Create an <span class="text-accent">image.</span>
            </h2>
            <p class="mt-2 text-base text-white/62">Describe it, pick a size and quality, and see the price before you spend a cent.</p>
        </div>

        <form class="card mb-14 p-5 sm:p-7" @submit.prevent="submit">
            <label class="block">
                <span class="label">Prompt</span>
                <textarea v-model="form.prompt" rows="3" maxlength="4000" required class="input resize-y" placeholder="A lighthouse on a cliff at dawn, oil painting" />
                <span class="mt-1.5 flex justify-between gap-4 text-xs text-white/62">
                    <span class="text-red-400">{{ form.errors.prompt }}</span>
                    <span class="tabular-nums">{{ form.prompt.length }} / 4000</span>
                </span>
            </label>

            <div class="mt-5 grid gap-5 sm:grid-cols-2">
                <label class="block">
                    <span class="label">Size</span>
                    <select v-model="form.size" class="input cursor-pointer">
                        <option v-for="s in sizes" :key="s" :value="s">{{ s }}</option>
                    </select>
                </label>
                <fieldset>
                    <legend class="label">Quality</legend>
                    <div class="mt-1.5 flex gap-1 rounded-xl border border-white/15 bg-raised p-1">
                        <label v-for="q in qualities" :key="q"
                            class="flex min-h-9 flex-1 cursor-pointer items-center justify-center rounded-lg px-3 text-center text-sm capitalize transition-colors duration-150 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-accent"
                            :class="form.quality === q ? 'bg-accent font-bold text-on-accent' : 'font-medium text-white/62 hover:bg-white/5 hover:text-white'">
                            <input v-model="form.quality" type="radio" :value="q" class="sr-only" />{{ q }}
                        </label>
                    </div>
                </fieldset>
            </div>

            <div class="mt-5">
                <span class="label block">Reference images <span class="font-normal text-white/62">(optional, up to 4 URLs)</span></span>
                <div v-for="(url, i) in form.reference_images" :key="i" class="mt-1.5 flex gap-2">
                    <input v-model="form.reference_images[i]" type="url" class="input !mt-0" placeholder="https://…" :aria-label="`Reference image ${i + 1}`" />
                    <button type="button" class="btn-secondary shrink-0 hover:border-red-400/60 hover:text-red-300" @click="form.reference_images.splice(i, 1)">Remove</button>
                </div>
                <p v-for="(msg, key) in form.errors" v-show="key.startsWith('reference_images')" :key="key" class="mt-1 text-sm text-red-400">{{ msg }}</p>
                <button v-if="form.reference_images.length < 4" type="button"
                    class="mt-3 inline-flex min-h-11 cursor-pointer items-center rounded-full border border-white/15 bg-raised px-4 text-sm font-semibold text-white transition-colors duration-150 hover:border-white/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                    @click="form.reference_images.push('')">
                    + Add reference image
                </button>
            </div>

            <div class="mt-6 flex flex-wrap items-center justify-between gap-4 border-t border-white/10 pt-5">
                <div class="min-w-0 flex-1 basis-64 text-sm" aria-live="polite">
                    <template v-if="estimate">
                        <div class="text-white/62">
                            Estimated cost:
                            <strong class="text-base font-bold text-white" :title="`${estimate.min} – ${estimate.max} USD`">{{ usd(estimate.min) }} – {{ usd(estimate.max) }}</strong>
                        </div>
                        <div class="mt-0.5 text-xs text-white/62">
                            Final price depends on the exact text and reasoning tokens used, and is never more than {{ usd(estimate.max) }}. Failed images are free.
                        </div>
                    </template>
                </div>
                <button class="btn w-full sm:w-auto" :disabled="form.processing || !form.prompt.trim()" :aria-busy="form.processing">
                    <svg v-if="form.processing" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25" />
                        <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" stroke-width="4" stroke-linecap="round" />
                    </svg>
                    {{ form.processing ? 'Submitting…' : 'Generate' }}
                    <svg v-if="!form.processing" class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                        <path d="M4 10h11m-4-4 4 4-4 4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
            </div>
        </form>

        <section>
            <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-2xl font-extrabold tracking-[-0.04em]">History</h2>
                <span class="rounded-full border border-white/15 bg-raised px-3 py-1 text-sm text-white/62">Total charged: <strong class="font-bold text-white">{{ usd(totalCharged) }}</strong></span>
            </div>
            <p v-if="!generations.length" class="card px-6 py-10 text-center text-sm text-white/62">No generations yet. Your images will show up here.</p>
            <ul class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="g in generations" :key="g.id"
                    class="card overflow-hidden hover:border-white/25 motion-safe:transition motion-safe:duration-200 motion-safe:hover:-translate-y-0.5">
                    <div class="flex aspect-square items-center justify-center bg-sunken text-center text-sm text-white/62">
                        <button v-if="g.image_url && !expired(g)" type="button" class="h-full w-full cursor-zoom-in focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent" :aria-label="`View image: ${g.prompt}`" @click="view(g)">
                            <img :src="g.image_url" :alt="g.prompt" class="h-full w-full object-contain" />
                        </button>
                        <span v-else-if="g.status === 'succeeded'" class="px-6">Image link expired (Pixelforge keeps images for 24 hours)</span>
                        <span v-else-if="statusHint[g.status]" class="px-6 motion-safe:animate-pulse">{{ statusHint[g.status] }}…</span>
                        <span v-else class="px-6 text-red-300">{{ g.error?.message ?? 'Failed' }}</span>
                    </div>
                    <div class="space-y-3 p-4 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold capitalize ring-1 ring-inset" :class="statusStyle[g.status]">{{ g.status }}</span>
                            <span class="text-xs text-white/62">{{ g.size }} · {{ g.quality }}</span>
                        </div>
                        <p class="line-clamp-2 text-white" :title="g.prompt">{{ g.prompt }}</p>
                        <dl class="grid grid-cols-2 gap-x-2 gap-y-1 border-t border-white/10 pt-3 text-xs">
                            <dt class="text-white/62">Estimated (max)</dt>
                            <dd class="text-right tabular-nums" :title="g.estimated_cost">{{ usd(g.estimated_cost) }}</dd>
                            <dt class="text-white/62">Charged</dt>
                            <dd class="text-right font-bold tabular-nums" :title="g.charged_cost">
                                {{ g.charged_cost === null ? 'pending' : usd(g.charged_cost) }}
                                <span v-if="['failed', 'rejected'].includes(g.status)" class="font-normal text-white/62">(not charged)</span>
                            </dd>
                        </dl>
                    </div>
                </li>
            </ul>
        </section>

        <dialog ref="viewer" class="m-auto max-h-[95vh] max-w-[95vw] overflow-hidden rounded-3xl border border-white/10 bg-raised p-0 text-white shadow-2xl backdrop:bg-black/80 backdrop:backdrop-blur-sm"
            @click.self="viewer.close()" @close="viewing = null">
            <figure v-if="viewing" class="flex flex-col">
                <img :src="viewing.image_url" :alt="viewing.prompt" class="max-h-[78vh] w-auto bg-sunken object-contain" />
                <figcaption class="flex flex-wrap items-center justify-between gap-4 p-4 text-sm">
                    <span class="min-w-0 flex-1 basis-60 text-white/62">{{ viewing.prompt }}</span>
                    <span class="flex shrink-0 gap-2">
                        <a :href="viewing.image_url" target="_blank" rel="noopener" class="btn-secondary">Open full size</a>
                        <button type="button" class="btn" autofocus @click="viewer.close()">Close</button>
                    </span>
                </figcaption>
            </figure>
        </dialog>
    </div>
</template>
