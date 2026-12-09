<script setup>
import { Link, useForm } from '@inertiajs/vue3';

const form = useForm({ name: '', email: '', password: '' });
</script>

<template>
    <main class="flex min-h-dvh items-center justify-center px-4 py-12">
        <div class="w-full max-w-sm">
        <p class="mb-8 text-center font-display text-xl font-extrabold tracking-[-0.04em]">Pixelforge <span class="text-accent">Studio</span></p>
        <div class="card p-6 sm:p-8">
        <h1 class="mb-6 text-3xl font-extrabold tracking-[-0.05em]">Create an account</h1>
        <form class="space-y-5" @submit.prevent="form.post('/register')">
            <label v-for="(type, field) in { name: 'text', email: 'email', password: 'password' }" :key="field" class="block">
                <span class="label capitalize">{{ field }}</span>
                <input v-model="form[field]" :type="type" required class="input" />
                <span v-if="form.errors[field]" class="mt-1 block text-sm text-red-400">{{ form.errors[field] }}</span>
            </label>
            <button class="btn mt-2 w-full" :disabled="form.processing">Register</button>
        </form>
        </div>
        <p class="mt-6 text-center text-sm text-white/62">Have an account? <Link href="/login" class="link">Sign in</Link></p>
        </div>
    </main>
</template>
