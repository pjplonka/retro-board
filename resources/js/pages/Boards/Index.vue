<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import AppHeader from '../../components/AppHeader.vue';
import { phaseInfo } from '../../lib/board';

const props = defineProps({
    boards: Array,
    templates: Array,
    showArchived: Boolean,
    carryOverSources: Array,
});

function localToday() {
    const now = new Date();
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
}

function nameFor(date) {
    return `Retro ${new Date(`${date}T00:00:00`).toLocaleDateString('pl-PL', { day: 'numeric', month: 'long' })}`;
}

const form = useForm({
    name: nameFor(localToday()),
    scheduled_for: localToday(),
    template: props.templates[0].value,
    carry_over_from: props.carryOverSources[0]?.id ?? null,
});

/** Keeps the suggested name in step with the chosen day, until someone types their own name. */
watch(
    () => form.scheduled_for,
    (date, previous) => {
        if (date && previous && form.name === nameFor(previous)) {
            form.name = nameFor(date);
        }
    },
);

function toggleArchived(board) {
    router.visit(`/boards/${board.id}/archive`, { method: board.archived ? 'delete' : 'post', preserveScroll: true });
}

function formatDate(iso) {
    return new Date(iso).toLocaleDateString('pl-PL', { day: 'numeric', month: 'short', year: 'numeric' });
}

function formatDay(date) {
    return new Date(`${date}T00:00:00`).toLocaleDateString('pl-PL', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
}

function daysUntil(date) {
    const days = Math.round((new Date(`${date}T00:00:00`) - new Date(`${localToday()}T00:00:00`)) / 86400000);
    return days === 1 ? 'jutro' : `za ${days} dni`;
}
</script>

<template>
    <div class="min-h-screen bg-dots">
        <Head title="Tablice" />
        <AppHeader />

        <main class="mx-auto grid max-w-5xl gap-8 px-4 py-10 lg:grid-cols-[380px_1fr]">
            <form class="h-fit rounded-2xl border border-slate-200 bg-white p-6 shadow-sm" @submit.prevent="form.post('/boards')">
                <h2 class="mb-4 text-lg font-semibold text-slate-900">Nowa tablica</h2>

                <label for="board-name" class="mb-1 block text-sm font-medium text-slate-700">Nazwa</label>
                <input
                    id="board-name"
                    v-model="form.name"
                    maxlength="120"
                    required
                    class="mb-1 w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                />
                <p v-if="form.errors.name" class="text-sm text-rose-600">{{ form.errors.name }}</p>

                <label for="board-scheduled-for" class="mt-4 mb-1 block text-sm font-medium text-slate-700">Dzień retro</label>
                <input
                    id="board-scheduled-for"
                    v-model="form.scheduled_for"
                    type="date"
                    class="mb-1 w-full rounded-lg border border-slate-300 px-3 py-2 outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200"
                />
                <p v-if="form.errors.scheduled_for" class="text-sm text-rose-600">{{ form.errors.scheduled_for }}</p>
                <p v-else-if="form.scheduled_for > localToday()" class="text-xs text-slate-500">
                    Tablica będzie oznaczona jako zaplanowane retro — do tego dnia każdy może dopisywać karteczki.
                </p>

                <fieldset class="mt-4">
                    <legend class="mb-2 text-sm font-medium text-slate-700">Szablon</legend>
                    <div class="space-y-2">
                        <label
                            v-for="template in templates"
                            :key="template.value"
                            :class="[
                                'block cursor-pointer rounded-lg border px-3 py-2 transition',
                                form.template === template.value ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-500' : 'border-slate-200 hover:border-slate-300',
                            ]"
                        >
                            <input v-model="form.template" type="radio" :value="template.value" class="sr-only" />
                            <span class="block text-sm font-medium text-slate-900">{{ template.label }}</span>
                            <span class="block text-xs text-slate-500">{{ template.zones.join(' · ') }}</span>
                        </label>
                    </div>
                </fieldset>

                <fieldset v-if="carryOverSources.length" class="mt-4 rounded-lg border border-sky-200 bg-sky-50 p-3">
                    <legend class="px-1 text-sm font-medium text-sky-900">Tematy odłożone na to retro</legend>
                    <label v-for="source in carryOverSources" :key="source.id" class="mt-1 flex cursor-pointer gap-2 text-sm text-slate-700">
                        <input v-model="form.carry_over_from" type="radio" :value="source.id" class="mt-1" />
                        <span>
                            <span class="font-medium text-slate-900">Z „{{ source.name }}”</span>
                            <span class="block text-xs text-slate-500">{{ source.deferred_topics.join(' · ') }}</span>
                        </span>
                    </label>
                    <label class="mt-2 flex cursor-pointer gap-2 text-sm text-slate-700">
                        <input v-model="form.carry_over_from" type="radio" :value="null" />
                        Nie przenoś
                    </label>
                </fieldset>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="mt-6 w-full rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50"
                >
                    Utwórz tablicę
                </button>
            </form>

            <section>
                <div class="mb-4 flex items-baseline justify-between">
                    <h2 class="text-lg font-semibold text-slate-900">{{ showArchived ? 'Archiwum' : 'Tablice' }}</h2>
                    <div class="flex gap-4">
                        <Link href="/action-items" class="text-sm text-indigo-600 hover:underline sm:hidden">Ustalenia z retro</Link>
                        <Link href="/releases" class="text-sm text-indigo-600 hover:underline sm:hidden">Wdrożenia</Link>
                        <Link :href="showArchived ? '/' : '/?archived=1'" class="text-sm text-indigo-600 hover:underline">
                            {{ showArchived ? '← Aktywne tablice' : 'Archiwum' }}
                        </Link>
                    </div>
                </div>

                <p v-if="boards.length === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-8 text-center text-slate-500">
                    {{ showArchived ? 'Archiwum jest puste.' : 'Nie ma jeszcze żadnej tablicy. Utwórz pierwszą!' }}
                </p>

                <ul class="space-y-2">
                    <li v-for="board in boards" :key="board.id" class="group relative">
                        <Link
                            :href="`/boards/${board.id}`"
                            :class="[
                                'flex items-center gap-4 rounded-xl border bg-white py-3 pr-48 pl-4 shadow-sm transition hover:border-indigo-300 hover:shadow',
                                board.upcoming ? 'border-dashed border-amber-300' : 'border-slate-200',
                            ]"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium text-slate-900">{{ board.name }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ board.scheduled_for ? formatDay(board.scheduled_for) : formatDate(board.created_at) }} · {{ board.cards_count }} karteczek
                                </div>
                            </div>
                            <span
                                v-if="board.upcoming"
                                class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium whitespace-nowrap text-amber-800"
                                :title="`Retro zaplanowane na ${formatDay(board.scheduled_for)}`"
                            >
                                Zaplanowane · {{ daysUntil(board.scheduled_for) }}
                            </span>
                            <span v-else class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-600">
                                {{ phaseInfo(board.phase).label }}
                            </span>
                        </Link>
                        <div class="absolute top-1/2 right-3 flex -translate-y-1/2 items-center gap-1">
                            <Link
                                v-if="board.phase === 'writing' && !board.archived"
                                :href="`/boards/${board.id}/quick`"
                                class="rounded-md px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50"
                                title="Zapisz myśl bez otwierania tablicy"
                            >
                                ✎ Dopisz
                            </Link>
                            <button
                                type="button"
                                class="rounded-md px-2 py-1 text-xs text-slate-500 opacity-0 transition group-hover:opacity-100 hover:bg-slate-100 hover:text-slate-800 focus:opacity-100"
                                @click="toggleArchived(board)"
                            >
                                {{ board.archived ? 'Przywróć' : 'Archiwizuj' }}
                            </button>
                        </div>
                    </li>
                </ul>
            </section>
        </main>
    </div>
</template>
