<script setup>
import { Head, useForm } from '@inertiajs/vue3';

const form = useForm({ password: '' });

function submit() {
    form.post('/access', { onFinish: () => form.reset('password') });
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-dots px-4">
        <Head title="Hasło" />
        <form class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-8 shadow-xl shadow-slate-900/5" @submit.prevent="submit">
            <div class="mb-6 flex items-center gap-3">
                <div class="grid size-10 rotate-[-4deg] place-items-center rounded-md bg-amber-200 text-lg shadow-sm">🔒</div>
                <div>
                    <h1 class="text-xl font-semibold text-slate-900">Retro Board</h1>
                    <p class="text-sm text-slate-500">Podaj hasło, aby wejść.</p>
                </div>
            </div>
            <label for="password" class="mb-1 block text-sm font-medium text-slate-700">Hasło</label>
            <input
                id="password"
                v-model="form.password"
                type="password"
                autocomplete="current-password"
                autofocus
                required
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
            />
            <p v-if="form.errors.password" class="mt-1 text-sm text-rose-600">{{ form.errors.password }}</p>
            <button
                type="submit"
                :disabled="form.processing || !form.password"
                class="mt-5 w-full rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50"
            >
                Wejdź
            </button>
        </form>
    </div>
</template>
