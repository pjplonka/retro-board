<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppHeader from '../../components/AppHeader.vue';
import { copyFromUrl } from '../../lib/clipboard';

const props = defineProps({
    planned: Array,
    released: Array,
});

const today = () => new Date().toLocaleDateString('sv-SE'); // YYYY-MM-DD in local time

/* ------------------------------------------------------------------ adding */

const form = useForm({ title: '', owner: '', link: '', description: '', status: 'planned', date: '' });

function submit() {
    form.transform((data) => ({
        title: data.title,
        owner: data.owner,
        link: data.link || null,
        description: data.description || null,
        planned_for: data.status === 'planned' ? data.date || null : null,
        released_on: data.status === 'released' ? data.date || today() : null,
    })).post('/releases', {
        preserveScroll: true,
        onSuccess: () => form.reset('title', 'link', 'description', 'date'),
    });
}

/* ---------------------------------------------------------------- changing */

function send(method, url, data = {}) {
    router.visit(url, { method, data, preserveScroll: true, preserveState: true });
}

const markReleased = (item) => send('patch', `/releases/${item.id}`, { released_on: today() });
const markPlanned = (item) => send('patch', `/releases/${item.id}`, { released_on: null });

function remove(item) {
    if (confirm(`Usunąć „${item.title}”?`)) {
        send('delete', `/releases/${item.id}`);
    }
}

const editing = ref(null); // a copy of the item being edited

function startEditing(item) {
    editing.value = { ...item, link: item.link ?? '' };
}

function saveEditing() {
    const item = editing.value;
    if (!item.title.trim()) {
        return;
    }
    router.patch(
        `/releases/${item.id}`,
        {
            title: item.title,
            owner: item.owner,
            link: item.link || null,
            description: item.description || null,
            planned_for: item.released_on ? undefined : item.planned_for || null,
            released_on: item.released_on || null,
        },
        { preserveScroll: true, onSuccess: () => (editing.value = null) },
    );
}

/* ----------------------------------------------------------------- display */

const releasedByDay = computed(() => {
    const days = [];
    for (const item of props.released) {
        const day = days.at(-1);
        if (day?.date === item.released_on) {
            day.items.push(item);
        } else {
            days.push({ date: item.released_on, items: [item] });
        }
    }
    return days;
});

function formatDay(date) {
    if (date === today()) {
        return 'Dziś';
    }
    return new Date(`${date}T12:00:00`).toLocaleDateString('pl-PL', { weekday: 'long', day: 'numeric', month: 'long' });
}

function formatShort(date) {
    return new Date(`${date}T12:00:00`).toLocaleDateString('pl-PL', { day: 'numeric', month: 'short' });
}

function linkLabel(url) {
    try {
        const { hostname, pathname } = new URL(url);
        const last = pathname.split('/').filter(Boolean).at(-1);
        return last && last.length <= 24 ? last : hostname;
    } catch {
        return 'link';
    }
}

/* ------------------------------------------------------------------- slack */

const slackDays = ref(7);
const copied = ref(null);

async function copyForSlack() {
    try {
        await copyFromUrl(`/releases/slack.txt?days=${slackDays.value}`);
        copied.value = '✓ Skopiowane, wklej na Slacku';
    } catch {
        copied.value = 'Nie udało się skopiować';
    }
    setTimeout(() => (copied.value = null), 2500);
}

const inputClass = 'w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200';
</script>

<template>
    <div class="min-h-screen bg-dots">
        <Head title="Wdrożenia" />
        <AppHeader />

        <main class="mx-auto max-w-4xl space-y-8 px-4 py-8 sm:py-10">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-xl font-semibold text-slate-900">Wdrożenia</h1>
                    <p class="text-sm text-slate-500">Co weszło na produkcję i co niedługo wejdzie. Update dla całej firmy.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span v-if="copied" class="text-sm text-emerald-700" role="status">{{ copied }}</span>
                    <select v-model.number="slackDays" aria-label="Okres updatu" class="rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm">
                        <option :value="7">ostatnie 7 dni</option>
                        <option :value="14">ostatnie 14 dni</option>
                        <option :value="30">ostatnie 30 dni</option>
                    </select>
                    <button type="button" class="rounded-lg bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-500" @click="copyForSlack">
                        💬 Kopiuj update na Slacka
                    </button>
                </div>
            </div>

            <form class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-5" @submit.prevent="submit">
                <h2 class="mb-3 font-semibold text-slate-900">Dodaj</h2>
                <div class="grid gap-3 sm:grid-cols-[1fr_200px]">
                    <input v-model="form.title" maxlength="200" required placeholder="Co? np. Nowy eksport faktur do PDF" aria-label="Co" :class="inputClass" />
                    <input v-model="form.owner" maxlength="100" placeholder="Kto? (opcjonalnie)" aria-label="Kto" :class="inputClass" />
                    <input v-model="form.link" type="url" maxlength="500" placeholder="Link do taska, np. Jira (opcjonalnie)" aria-label="Link" :class="inputClass" />
                    <div class="flex items-center gap-2">
                        <select v-model="form.status" aria-label="Status" :class="inputClass">
                            <option value="planned">🔜 Będzie</option>
                            <option value="released">✅ Już weszło</option>
                        </select>
                    </div>
                    <textarea v-model="form.description" maxlength="2000" rows="2" placeholder="Opis dla firmy: co to zmienia? (opcjonalnie)" aria-label="Opis" :class="[inputClass, 'resize-y']" />
                    <label class="text-sm text-slate-600">
                        {{ form.status === 'planned' ? 'Planowana data' : 'Data wdrożenia' }}
                        <input v-model="form.date" type="date" :class="[inputClass, 'mt-1']" :placeholder="form.status === 'released' ? 'dziś' : ''" />
                    </label>
                </div>
                <p v-if="Object.keys(form.errors).length" class="mt-2 text-sm text-rose-600">{{ Object.values(form.errors)[0] }}</p>
                <button type="submit" :disabled="form.processing || !form.title.trim()" class="mt-3 rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700 disabled:opacity-50">
                    Dodaj
                </button>
            </form>

            <div class="grid gap-8 lg:grid-cols-2">
                <section>
                    <h2 class="mb-3 font-semibold text-slate-900">🔜 Będzie na produkcji <span class="font-normal text-slate-500">({{ planned.length }})</span></h2>
                    <p v-if="!planned.length" class="rounded-xl border border-dashed border-slate-300 bg-white/60 p-5 text-center text-sm text-slate-500">Nic zaplanowanego.</p>
                    <ul class="space-y-2">
                        <li v-for="item in planned" :key="item.id" class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                            <template v-if="editing?.id === item.id">
                                <div class="space-y-2">
                                    <input v-model="editing.title" maxlength="200" aria-label="Co" :class="inputClass" />
                                    <input v-model="editing.owner" maxlength="100" placeholder="Kto?" aria-label="Kto" :class="inputClass" />
                                    <input v-model="editing.link" type="url" placeholder="Link" aria-label="Link" :class="inputClass" />
                                    <textarea v-model="editing.description" rows="2" placeholder="Opis" aria-label="Opis" :class="inputClass" />
                                    <input v-model="editing.planned_for" type="date" aria-label="Planowana data" :class="inputClass" />
                                </div>
                                <div class="mt-2 flex justify-end gap-2 text-sm">
                                    <button type="button" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100" @click="editing = null">Anuluj</button>
                                    <button type="button" class="rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-500" @click="saveEditing">Zapisz</button>
                                </div>
                            </template>
                            <template v-else>
                                <p class="font-medium break-words text-slate-900">{{ item.title }}</p>
                                <p v-if="item.description" class="mt-1 text-sm whitespace-pre-line text-slate-600">{{ item.description }}</p>
                                <div class="mt-2 flex flex-wrap items-center gap-1.5 text-sm">
                                    <span v-if="item.owner" class="rounded-full bg-indigo-50 px-2.5 py-0.5 font-medium text-indigo-800">👤 {{ item.owner }}</span>
                                    <span v-if="item.planned_for" class="rounded-full bg-amber-50 px-2.5 py-0.5 text-amber-800">📅 {{ formatShort(item.planned_for) }}</span>
                                    <a v-if="item.link" :href="item.link" target="_blank" rel="noopener" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-700 hover:bg-slate-200">🔗 {{ linkLabel(item.link) }}</a>
                                </div>
                                <div class="mt-2 flex flex-wrap justify-end gap-1 text-sm">
                                    <button type="button" class="rounded-md px-2 py-1 font-medium text-emerald-700 hover:bg-emerald-50" @click="markReleased(item)">✅ Weszło dziś</button>
                                    <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800" @click="startEditing(item)">Edytuj</button>
                                    <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-rose-50 hover:text-rose-700" @click="remove(item)">Usuń</button>
                                </div>
                            </template>
                        </li>
                    </ul>
                </section>

                <section>
                    <h2 class="mb-3 font-semibold text-slate-900">✅ Weszło na produkcję</h2>
                    <p v-if="!released.length" class="rounded-xl border border-dashed border-slate-300 bg-white/60 p-5 text-center text-sm text-slate-500">
                        Nic w ostatnich 90 dniach.
                    </p>
                    <div v-for="day in releasedByDay" :key="day.date" class="mb-4">
                        <h3 class="mb-1.5 text-sm font-semibold text-slate-500 first-letter:uppercase">{{ formatDay(day.date) }}</h3>
                        <ul class="space-y-2">
                            <li v-for="item in day.items" :key="item.id" class="rounded-xl border border-emerald-200 bg-white p-3.5 shadow-sm">
                                <template v-if="editing?.id === item.id">
                                    <div class="space-y-2">
                                        <input v-model="editing.title" maxlength="200" aria-label="Co" :class="inputClass" />
                                        <input v-model="editing.owner" maxlength="100" placeholder="Kto?" aria-label="Kto" :class="inputClass" />
                                        <input v-model="editing.link" type="url" placeholder="Link" aria-label="Link" :class="inputClass" />
                                        <textarea v-model="editing.description" rows="2" placeholder="Opis" aria-label="Opis" :class="inputClass" />
                                        <input v-model="editing.released_on" type="date" required aria-label="Data wdrożenia" :class="inputClass" />
                                    </div>
                                    <div class="mt-2 flex justify-end gap-2 text-sm">
                                        <button type="button" class="rounded-md px-3 py-1.5 text-slate-600 hover:bg-slate-100" @click="editing = null">Anuluj</button>
                                        <button type="button" class="rounded-md bg-indigo-600 px-3 py-1.5 font-medium text-white hover:bg-indigo-500" @click="saveEditing">Zapisz</button>
                                    </div>
                                </template>
                                <template v-else>
                                    <p class="font-medium break-words text-slate-900">{{ item.title }}</p>
                                    <p v-if="item.description" class="mt-1 text-sm whitespace-pre-line text-slate-600">{{ item.description }}</p>
                                    <div class="mt-2 flex flex-wrap items-center gap-1.5 text-sm">
                                        <span v-if="item.owner" class="rounded-full bg-indigo-50 px-2.5 py-0.5 font-medium text-indigo-800">👤 {{ item.owner }}</span>
                                        <a v-if="item.link" :href="item.link" target="_blank" rel="noopener" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-700 hover:bg-slate-200">🔗 {{ linkLabel(item.link) }}</a>
                                    </div>
                                    <div class="mt-2 flex flex-wrap justify-end gap-1 text-sm">
                                        <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800" title="Jednak jeszcze nie weszło" @click="markPlanned(item)">↺ Cofnij</button>
                                        <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800" @click="startEditing(item)">Edytuj</button>
                                        <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-rose-50 hover:text-rose-700" @click="remove(item)">Usuń</button>
                                    </div>
                                </template>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </main>
    </div>
</template>
