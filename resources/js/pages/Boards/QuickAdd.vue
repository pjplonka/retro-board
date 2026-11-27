<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import AppHeader from '../../components/AppHeader.vue';
import { phaseInfo, zoneColor } from '../../lib/board';
import { http } from '../../lib/http';

const props = defineProps({
    board: Object,
    zones: Array,
    myCards: Array,
});

const MAX_LENGTH = 280;
const lastZoneKey = `retro:quick-zone:${props.board.id}`;

function rememberedZoneId() {
    try {
        const stored = Number(localStorage.getItem(lastZoneKey));
        return props.zones.some((zone) => zone.id === stored) ? stored : null;
    } catch {
        return null;
    }
}

const zoneId = ref(rememberedZoneId() ?? props.zones[0]?.id ?? null);
const text = ref('');
const saving = ref(false);
const error = ref(null);
const notice = ref(null);
const textarea = ref(null);

const selectedZone = computed(() => props.zones.find((zone) => zone.id === zoneId.value));
const zoneById = computed(() => Object.fromEntries(props.zones.map((zone) => [zone.id, zone])));
const cardsByZone = computed(() =>
    props.zones
        .map((zone) => ({ zone, cards: props.myCards.filter((card) => card.zone_id === zone.id) }))
        .filter((group) => group.cards.length > 0),
);

function selectZone(id) {
    zoneId.value = id;
    try {
        localStorage.setItem(lastZoneKey, String(id));
    } catch {
        // Storage unavailable; the choice just isn't remembered.
    }
    textarea.value?.focus();
}

function reloadCards() {
    router.reload({ only: ['myCards'] });
}

let noticeTimeout = null;
function showNotice(message) {
    notice.value = message;
    clearTimeout(noticeTimeout);
    noticeTimeout = setTimeout(() => (notice.value = null), 2500);
}

async function save() {
    const content = text.value.trim();
    if (!content || !zoneId.value || saving.value) {
        return;
    }

    saving.value = true;
    error.value = null;
    try {
        await http.post(`/boards/${props.board.id}/cards`, { zone_id: zoneId.value, text: content });
        text.value = '';
        showNotice(`Zapisano w „${selectedZone.value.name}”.`);
        reloadCards();
        await nextTick();
        textarea.value?.focus();
    } catch (exception) {
        error.value = exception.message;
    } finally {
        saving.value = false;
    }
}

const editingId = ref(null);
const editingText = ref('');

function startEditing(card) {
    editingId.value = card.id;
    editingText.value = card.text;
}

async function saveEdit(card) {
    const content = editingText.value.trim();
    if (!content) {
        return;
    }
    try {
        await http.patch(`/cards/${card.id}`, { text: content });
        editingId.value = null;
        reloadCards();
    } catch (exception) {
        error.value = exception.message;
    }
}

async function remove(card) {
    if (!confirm('Usunąć tę karteczkę?')) {
        return;
    }
    try {
        await http.delete(`/cards/${card.id}`);
        reloadCards();
    } catch (exception) {
        error.value = exception.message;
    }
}

function formatDate(iso) {
    return new Date(iso).toLocaleString('pl-PL', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
}
</script>

<template>
    <div class="min-h-screen bg-dots">
        <Head :title="`Szybkie dodawanie · ${board.name}`" />
        <AppHeader>
            <span class="hidden text-slate-300 sm:inline">/</span>
            <h1 class="hidden truncate font-medium text-slate-900 sm:block">{{ board.name }}</h1>
        </AppHeader>

        <main class="mx-auto max-w-2xl space-y-6 px-4 py-6 sm:py-10">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <div>
                    <h2 class="text-xl font-semibold text-slate-900">Zapisz, zanim zapomnisz</h2>
                    <p class="text-sm text-slate-500">
                        {{ board.name }} · {{ phaseInfo(board.phase).label }}. Inni zobaczą twoje karteczki dopiero na retro.
                    </p>
                </div>
                <Link :href="`/boards/${board.id}`" class="text-sm text-indigo-600 hover:underline">Otwórz tablicę →</Link>
            </div>

            <form
                v-if="board.can_add_cards"
                class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6"
                @submit.prevent="save"
            >
                <fieldset>
                    <legend class="mb-2 text-sm font-medium text-slate-700">Gdzie to pasuje?</legend>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="zone in zones"
                            :key="zone.id"
                            type="button"
                            :aria-pressed="zone.id === zoneId"
                            :class="[
                                'flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm font-medium transition',
                                zone.id === zoneId ? 'border-slate-800 bg-slate-800 text-white' : 'border-slate-200 bg-white text-slate-700 hover:border-slate-400',
                            ]"
                            @click="selectZone(zone.id)"
                        >
                            <span :class="['size-2.5 rounded-full', zoneColor(zone.color).dot]" />
                            {{ zone.name }}
                        </button>
                    </div>
                    <p v-if="selectedZone?.description" class="mt-2 text-sm text-slate-500">{{ selectedZone.description }}</p>
                </fieldset>

                <div :class="['mt-4 rounded-xl border p-3', selectedZone ? zoneColor(selectedZone.color).card : 'bg-amber-200', selectedZone ? zoneColor(selectedZone.color).cardBorder : '']">
                    <textarea
                        ref="textarea"
                        v-model="text"
                        :maxlength="MAX_LENGTH"
                        rows="4"
                        autofocus
                        placeholder="Co ci właśnie przyszło do głowy?"
                        aria-label="Treść karteczki"
                        class="w-full resize-none bg-transparent text-slate-900 outline-none placeholder:text-slate-600/60"
                        @keydown.enter.ctrl.prevent="save"
                        @keydown.enter.meta.prevent="save"
                    />
                    <div class="text-right text-xs text-slate-600/70">{{ text.length }}/{{ MAX_LENGTH }}</div>
                </div>

                <div class="mt-4 flex items-center gap-3">
                    <button
                        type="submit"
                        :disabled="saving || !text.trim()"
                        class="rounded-lg bg-indigo-600 px-4 py-2 font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50"
                    >
                        Zapisz karteczkę
                    </button>
                    <span class="hidden text-xs text-slate-400 sm:inline">Ctrl + Enter</span>
                    <span v-if="notice" class="text-sm text-emerald-700" role="status">✓ {{ notice }}</span>
                </div>
                <p v-if="error" class="mt-3 text-sm text-rose-600" role="alert">{{ error }}</p>
            </form>

            <p v-else class="rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-600 shadow-sm">
                Ta tablica jest już w fazie „{{ phaseInfo(board.phase).label }}”, więc nie można dodawać nowych karteczek.
            </p>

            <section>
                <h3 class="mb-3 font-semibold text-slate-900">
                    Moje karteczki <span class="font-normal text-slate-500">({{ myCards.length }})</span>
                </h3>

                <p v-if="myCards.length === 0" class="rounded-2xl border border-dashed border-slate-300 bg-white/60 p-6 text-center text-sm text-slate-500">
                    Jeszcze nic tu nie ma.
                </p>

                <div v-for="group in cardsByZone" :key="group.zone.id" class="mb-5">
                    <h4 :class="['mb-2 flex items-center gap-2 text-sm font-semibold', zoneColor(group.zone.color).title]">
                        <span :class="['size-2.5 rounded-full', zoneColor(group.zone.color).dot]" />
                        {{ group.zone.name }}
                    </h4>
                    <ul class="space-y-2">
                        <li
                            v-for="card in group.cards"
                            :key="card.id"
                            :class="['rounded-xl border p-3 shadow-sm', zoneColor(zoneById[card.zone_id].color).card, zoneColor(zoneById[card.zone_id].color).cardBorder]"
                        >
                            <template v-if="editingId === card.id">
                                <textarea
                                    v-model="editingText"
                                    :maxlength="MAX_LENGTH"
                                    rows="3"
                                    aria-label="Edytuj karteczkę"
                                    class="w-full resize-none rounded bg-white/60 p-2 text-slate-900 outline-none"
                                    @keydown.enter.ctrl.prevent="saveEdit(card)"
                                    @keydown.esc="editingId = null"
                                />
                                <div class="mt-2 flex gap-2 text-sm">
                                    <button type="button" class="rounded-md bg-slate-800 px-3 py-1 text-white hover:bg-slate-700" @click="saveEdit(card)">Zapisz</button>
                                    <button type="button" class="rounded-md px-3 py-1 text-slate-700 hover:bg-white/60" @click="editingId = null">Anuluj</button>
                                </div>
                            </template>
                            <template v-else>
                                <p class="whitespace-pre-line break-words text-slate-900">{{ card.text }}</p>
                                <div class="mt-2 flex items-center gap-3 text-xs text-slate-600">
                                    <span>{{ formatDate(card.created_at) }}</span>
                                    <template v-if="board.can_edit_cards">
                                        <button type="button" class="ml-auto hover:text-slate-900 hover:underline" @click="startEditing(card)">Edytuj</button>
                                        <button type="button" class="hover:text-rose-700 hover:underline" @click="remove(card)">Usuń</button>
                                    </template>
                                </div>
                            </template>
                        </li>
                    </ul>
                </div>
            </section>
        </main>
    </div>
</template>
