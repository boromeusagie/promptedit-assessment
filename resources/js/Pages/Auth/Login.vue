<script setup>
import { Link, useForm } from '@inertiajs/vue3';

const form = useForm({ email: '', password: '' });
</script>

<template>
    <main class="flex min-h-dvh items-center justify-center px-4 py-12">
        <div class="w-full max-w-sm">
        <p class="mb-8 text-center font-display text-xl font-extrabold tracking-[-0.04em]">Pixelforge <span class="text-accent">Studio</span></p>
        <div class="card p-6 sm:p-8">
        <h1 class="mb-6 text-3xl font-extrabold tracking-[-0.05em]">Sign in</h1>
        <form class="space-y-5" @submit.prevent="form.post('/login')">
            <label class="block">
                <span class="label">Email</span>
                <input v-model="form.email" type="email" autocomplete="email" required class="input" />
                <span v-if="form.errors.email" class="mt-1 block text-sm text-red-400">{{ form.errors.email }}</span>
            </label>
            <label class="block">
                <span class="label">Password</span>
                <input v-model="form.password" type="password" autocomplete="current-password" required class="input" />
            </label>
            <button class="btn mt-2 w-full" :disabled="form.processing">Sign in</button>
        </form>
        </div>
        <p class="mt-6 text-center text-sm text-white/62">No account? <Link href="/register" class="link">Register</Link></p>
        </div>
    </main>
</template>
