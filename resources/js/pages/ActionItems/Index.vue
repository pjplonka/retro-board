<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AppHeader from '../../components/AppHeader.vue';
import { copyFromUrl } from '../../lib/clipboard';

const props = defineProps({
    boards: Array,
});

const search = ref('');

/** Boards with only the action items matching the search (by text, owner or topic). */
const visibleBoards = computed(() => {
    const needle = search.value.trim().toLocaleLowerCase('pl');
    if (!needle) {
        return props.boards;
    }
    return props.boards
        .map((board) => ({
            ...board,
            action_items: board.action_items.filter((item) =>
                [item.text, item.owner, item.topic ?? ''].some((field) => field.toLocaleLowerCase('pl').includes(needle)),
            ),
        }))
        .filter((board) => board.action_items.length > 0);
});

const totalCount = computed(() => props.boards.reduce((sum, board) => sum + board.action_items.length, 0));
const visibleCount = computed(() => visibleBoards.value.reduce((sum, board) => sum + board.action_items.length, 0));

/** id of the board whose Slack summary was just copied (or failed), for inline feedback. */
const copied = ref(null);
let copiedTimeout = null;

async function copyForSlack(board) {
    let ok = true;
    try {
        await copyFromUrl(`/boards/${board.id}/action-items.slack.txt`);
    } catch {
        ok = false;
    }
    copied.value = { id: board.id, ok };
    clearTimeout(copiedTimeout);
    copiedTimeout = setTimeout(() => (copied.value = null), 2500);
}

function formatDate(iso) {
    return new Date(iso).toLocaleDateString('pl-PL', { day: 'numeric', month: 'long', year: 'numeric' });
}

function actionsLabel(count) {
    const lastDigit = count % 10;
    const lastTwo = count % 100;
    if (count === 1) {
        return '1 akcja';
    }
    return lastDigit >= 2 && lastDigit <= 4 && (lastTwo < 10 || lastTwo >= 20) ? `${count} akcje` : `${count} akcji`;
}
</script>

<template>
    <div class="min-h-screen bg-dots">
        <Head title="Ustalenia z retro" />
        <AppHeader />

        <main class="mx-auto max-w-3xl px-4 py-8 sm:py-10">
            <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-xl font-semibold text-slate-900">Ustalenia z retro</h1>
                    <p class="text-sm text-slate-500">Action itemy, czyli co i kto ma zrobić po retro. Od najnowszej tablicy.</p>
                </div>
                <input
                    v-if="totalCount"
                    v-model="search"
                    type="search"
                    placeholder="Szukaj: treść, osoba, temat…"
                    aria-label="Szukaj akcji"
                    class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 sm:w-72"
                />
            </div>

            <p v-if="totalCount === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-8 text-center text-slate-500">
                Nie ma jeszcze żadnych ustaleń. Action itemy dodaje się na tablicy, w fazie dyskusji.
            </p>
            <p v-else-if="visibleCount === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-8 text-center text-slate-500">
                Nic nie pasuje do „{{ search }}”.
            </p>

            <section v-for="board in visibleBoards" :key="board.id" class="mb-8">
                <header class="mb-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                    <Link :href="`/boards/${board.id}`" class="text-lg font-semibold text-slate-900 hover:text-indigo-700 hover:underline">{{ board.name }}</Link>
                    <span class="text-sm text-slate-500">{{ formatDate(board.created_at) }} · {{ actionsLabel(board.action_items.length) }}</span>
                    <span class="ml-auto flex items-center gap-2">
                        <span v-if="copied?.id === board.id" :class="['text-sm', copied.ok ? 'text-emerald-700' : 'text-rose-600']" role="status">
                            {{ copied.ok ? '✓ Skopiowane, wklej na Slacku' : 'Nie udało się skopiować' }}
                        </span>
                        <button
                            type="button"
                            class="rounded-lg border border-slate-300 bg-white px-3 py-1 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            title="Skopiuj action itemy tej tablicy jako wiadomość na Slacka"
                            @click="copyForSlack(board)"
                        >
                            💬 Kopiuj na Slacka
                        </button>
                    </span>
                </header>

                <ul class="space-y-2">
                    <li v-for="item in board.action_items" :key="item.id" class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                        <div class="flex items-start gap-2.5">
                            <span class="mt-0.5 size-5 shrink-0 rounded border-2 border-slate-300" />
                            <p class="min-w-0 flex-1 text-[15px] leading-snug font-medium break-words text-slate-900">{{ item.text }}</p>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 pl-7.5 text-sm">
                            <span :class="['rounded-full px-2.5 py-0.5 font-medium', item.owner ? 'bg-indigo-50 text-indigo-800' : 'bg-slate-100 text-slate-500']">
                                👤 {{ item.owner || 'nikt nie przypisany' }}
                            </span>
                            <span v-if="item.topic" class="max-w-full truncate rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-600" :title="item.topic">
                                ↳ {{ item.topic }}
                            </span>
                        </div>
                    </li>
                </ul>
            </section>
        </main>
    </div>
</template>
