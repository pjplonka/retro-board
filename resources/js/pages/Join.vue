<script setup>
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { onMounted } from 'vue';
import { randomNickname } from '../lib/nicknames';

const NICK_STORAGE_KEY = 'retro.nick';

const props = defineProps({
    takenNicknames: { type: Array, default: () => [] },
});

const page = usePage();
const form = useForm({ name: page.props.participant?.name ?? '' });

onMounted(() => {
    if (!form.name) {
        try {
            form.name = localStorage.getItem(NICK_STORAGE_KEY) ?? '';
        } catch {
            // Storage unavailable (private mode); fall through to a random nickname.
        }
    }
    if (!form.name) {
        form.name = randomNickname(props.takenNicknames);
    }
});

function reroll() {
    form.name = randomNickname([...props.takenNicknames, form.name]);
}

function submit() {
    try {
        localStorage.setItem(NICK_STORAGE_KEY, form.name);
    } catch {
        // Ignore: the server remembers the participant by cookie anyway.
    }
    form.post('/join');
}
</script>

<template>
    <div class="flex min-h-screen items-center justify-center bg-dots px-4">
        <Head title="Dołącz" />
        <form class="w-full max-w-sm rounded-2xl border border-slate-200 bg-white p-8 shadow-xl shadow-slate-900/5" @submit.prevent="submit">
            <div class="mb-6 flex items-center gap-3">
                <div class="grid size-10 rotate-[-4deg] place-items-center rounded-md bg-amber-200 text-lg shadow-sm">✦</div>
                <div>
                    <h1 class="text-xl font-semibold text-slate-900">Retro Board</h1>
                    <p class="text-sm text-slate-500">Jak mają cię widzieć inni?</p>
                </div>
            </div>
            <label for="name" class="mb-1 block text-sm font-medium text-slate-700">Twój nick</label>
            <div class="flex gap-2">
                <input
                    id="name"
                    v-model="form.name"
                    type="text"
                    maxlength="100"
                    autofocus
                    required
                    class="min-w-0 flex-1 rounded-lg border border-slate-300 px-3 py-2 text-slate-900 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                    placeholder="np. Ania"
                    @focus="$event.target.select()"
                />
                <button
                    type="button"
                    class="shrink-0 rounded-lg border border-slate-300 px-3 text-lg hover:bg-slate-50"
                    title="Wylosuj inny nick"
                    @click="reroll"
                >
                    🎲
                </button>
            </div>
            <p v-if="form.errors.name" class="mt-1 text-sm text-rose-600">{{ form.errors.name }}</p>
            <button
                type="submit"
                :disabled="form.processing || !form.name.trim()"
                class="mt-5 w-full rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50"
            >
                Wchodzę
            </button>
        </form>
    </div>
</template>
