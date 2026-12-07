<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { boardAction } from '../lib/actions';
import { copyFromUrl } from '../lib/clipboard';
import ActionItemBadge from './ActionItemBadge.vue';

const props = defineProps({
    board: { type: Object, required: true },
    isFacilitator: Boolean,
    canManageActionItems: Boolean,
    /** A topic clicked on the board: { type, id, at }. */
    selectedTopic: { type: Object, default: null },
});

const emit = defineEmits(['flash', 'focus-topic']);

const fail = (message) => emit('flash', message);

/** Which tab of the panel is open: 'topics' or 'actions'. */
const activeTab = ref('topics');

const topics = computed(() => props.board.ranked_topics ?? []);
const discussed = computed(() => props.board.discussed);

function votesWord(count) {
    const lastDigit = count % 10;
    const lastTwo = count % 100;
    if (count === 1) {
        return 'głos';
    }
    return lastDigit >= 2 && lastDigit <= 4 && (lastTwo < 10 || lastTwo >= 20) ? 'głosy' : 'głosów';
}

function cardsLabel(count) {
    const lastDigit = count % 10;
    const lastTwo = count % 100;
    if (count === 1) {
        return '1 karteczka';
    }
    return lastDigit >= 2 && lastDigit <= 4 && (lastTwo < 10 || lastTwo >= 20) ? `${count} karteczki` : `${count} karteczek`;
}

function isSelected(topic) {
    return props.selectedTopic?.type === topic.type && props.selectedTopic?.id === topic.id;
}

const topicList = ref(null);

// A topic clicked on the board opens the topics tab and scrolls to it.
watch(
    () => props.selectedTopic,
    async (topic) => {
        if (!topic) {
            return;
        }
        activeTab.value = 'topics';
        await nextTick();
        topicList.value?.querySelector(`[data-topic="${topic.type}-${topic.id}"]`)?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    },
);

function isDiscussed(topic) {
    return discussed.value?.type === topic.type && discussed.value?.id === topic.id;
}

const concludedCount = computed(() => topics.value.filter((topic) => topic.concluded).length);
const deferredCount = computed(() => topics.value.filter((topic) => topic.deferred).length);
const isClosed = computed(() => props.board.phase === 'closed');
const untouchedCount = computed(() => topics.value.filter((topic) => !topic.concluded && !topic.deferred).length);

/** outcome: 'concluded', 'deferred', or null to reopen the topic. */
function setOutcome(topic, outcome) {
    boardAction('put', `/boards/${props.board.id}/topic-outcomes`, { type: topic.type, id: topic.id, outcome }, fail);
}

const isClosedOff = (topic) => topic.concluded || topic.deferred;

function actionItemsOf(topic) {
    return props.board.action_items.filter((item) => (topic.type === 'cluster' ? item.cluster_id === topic.id : !item.cluster_id && item.card_id === topic.id));
}

function topicTitle(type, id) {
    return topics.value.find((topic) => topic.type === type && topic.id === id)?.title ?? null;
}

function selectTopic(topic) {
    emit('focus-topic', topic);
    if (props.isFacilitator && props.canManageActionItems) {
        const next = isDiscussed(topic) ? { type: null, id: null } : { type: topic.type, id: topic.id };
        boardAction('put', `/boards/${props.board.id}/discussed`, next, fail);
    }
}

/* ---------------------------------------------------------- action items */

const newItem = ref({ text: '', owner: '' });
const newItemInput = ref(null);

/**
 * The topic a new action item will be pinned to: one picked with "+ Akcja do tego tematu",
 * otherwise the topic being discussed. `false` means explicitly unpinned.
 */
const chosenTopic = ref(null);
const targetTopic = computed(() => {
    if (chosenTopic.value === false) {
        return null;
    }
    const pointer = chosenTopic.value ?? discussed.value;
    return pointer ? (topics.value.find((topic) => topic.type === pointer.type && topic.id === pointer.id) ?? null) : null;
});

// A newly discussed topic becomes the default target again.
watch(
    () => (discussed.value ? `${discussed.value.type}:${discussed.value.id}` : null),
    () => (chosenTopic.value = null),
);

async function addActionFor(topic) {
    chosenTopic.value = { type: topic.type, id: topic.id };
    activeTab.value = 'actions';
    await nextTick();
    newItemInput.value?.focus();
}

async function addActionItem() {
    const text = newItem.value.text.trim();
    if (!text) {
        return;
    }
    const topic = targetTopic.value ? { [`${targetTopic.value.type}_id`]: targetTopic.value.id } : {};
    const failure = await boardAction('post', `/boards/${props.board.id}/action-items`, { text, owner: newItem.value.owner.trim(), ...topic }, fail);
    if (!failure) {
        newItem.value = { text: '', owner: '' };
        chosenTopic.value = null;
    }
}

const editingItem = ref(null); // { id, text, owner }

function startEditing(item) {
    editingItem.value = { id: item.id, text: item.text, owner: item.owner };
}

async function saveEditing(item) {
    const draft = editingItem.value;
    if (!draft?.text.trim()) {
        return;
    }
    const changes = {};
    if (draft.text.trim() !== item.text) {
        changes.text = draft.text.trim();
    }
    if (draft.owner.trim() !== item.owner) {
        changes.owner = draft.owner.trim();
    }
    const failure = Object.keys(changes).length ? await boardAction('patch', `/action-items/${item.id}`, changes, fail) : null;
    if (!failure) {
        editingItem.value = null;
    }
}

function deleteActionItem(item) {
    if (confirm(`Usunąć akcję „${item.text}”?`)) {
        boardAction('delete', `/action-items/${item.id}`, {}, fail);
    }
}

function itemTopic(item) {
    if (item.cluster_id) {
        return topicTitle('cluster', item.cluster_id);
    }
    return item.card_id ? topicTitle('card', item.card_id) : null;
}

/* ---------------------------------------------------------------- export */

const exportUrl = computed(() => `/boards/${props.board.id}/export.md`);

async function copyMarkdown() {
    try {
        await copyFromUrl(exportUrl.value);
        emit('flash', 'Podsumowanie skopiowane do schowka.');
    } catch {
        emit('flash', 'Nie udało się skopiować. Użyj „Pobierz .md”.');
    }
}

async function copyForSlack() {
    try {
        await copyFromUrl(`/boards/${props.board.id}/action-items.slack.txt`);
        emit('flash', 'Skopiowane. Wklej na Slacku (Ctrl+V).');
    } catch {
        emit('flash', 'Nie udało się skopiować.');
    }
}
</script>

<template>
    <aside class="flex w-[440px] shrink-0 flex-col overflow-hidden border-l border-slate-200 bg-slate-50">
        <nav class="flex shrink-0 border-b border-slate-200 bg-white px-3" role="tablist">
            <button
                v-for="tab in [
                    { key: 'topics', label: 'Tematy', count: topics.length },
                    { key: 'actions', label: 'Action Items', count: board.action_items.length },
                ]"
                :key="tab.key"
                type="button"
                role="tab"
                :aria-selected="activeTab === tab.key"
                :class="[
                    '-mb-px flex flex-1 items-center justify-center gap-2 border-b-2 px-3 py-3 text-[15px] font-semibold transition',
                    activeTab === tab.key ? 'border-indigo-600 text-indigo-700' : 'border-transparent text-slate-500 hover:text-slate-800',
                ]"
                @click="activeTab = tab.key"
            >
                {{ tab.label }}
                <span
                    :class="[
                        'rounded-full px-2 py-0.5 text-xs font-bold',
                        activeTab === tab.key ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-600',
                    ]"
                >
                    {{ tab.count }}
                </span>
            </button>
        </nav>

        <section v-if="activeTab === 'topics'" class="min-h-0 flex-1 overflow-y-auto px-5 py-5" role="tabpanel">
            <header class="mb-3">
                <div>
                    <h2 class="text-lg font-semibold text-slate-900">Tematy według głosów</h2>
                    <span v-if="topics.length" class="text-sm font-medium text-slate-700">
                        Omówione: {{ concludedCount }}/{{ topics.length }}<template v-if="deferredCount"> · odłożone: {{ deferredCount }}</template
                        ><template v-if="isClosed && untouchedCount"> · nieomówione: {{ untouchedCount }}</template>
                    </span>
                </div>
                <p v-if="isFacilitator && canManageActionItems" class="mt-0.5 text-sm text-slate-500">Kliknij temat, aby oznaczyć go jako omawiany teraz.</p>
                <p v-else class="mt-0.5 text-sm text-slate-500">Kliknij temat, aby pokazać go na tablicy.</p>
            </header>

            <ol ref="topicList" class="space-y-2">
                <li v-for="(topic, index) in topics" :key="`${topic.type}-${topic.id}`" :data-topic="`${topic.type}-${topic.id}`" class="group scroll-my-4">
                    <button
                        type="button"
                        :class="[
                            'flex w-full items-center gap-3 rounded-xl border px-3.5 py-3 text-left shadow-sm transition',
                            isDiscussed(topic)
                                ? 'border-amber-400 bg-white ring-2 ring-amber-300'
                                : isSelected(topic)
                                  ? 'border-indigo-500 bg-indigo-50 ring-2 ring-indigo-400'
                                  : 'border-slate-200 hover:border-indigo-300 hover:shadow',
                            isClosedOff(topic) && !isDiscussed(topic) && !isSelected(topic) ? 'bg-slate-100 opacity-70' : isSelected(topic) && !isDiscussed(topic) ? '' : 'bg-white',
                        ]"
                        @click="selectTopic(topic)"
                    >
                        <span
                            :class="[
                                'grid size-8 shrink-0 place-items-center rounded-full text-sm font-bold',
                                isDiscussed(topic)
                                    ? 'bg-amber-400 text-amber-950'
                                    : topic.concluded
                                      ? 'bg-emerald-500 text-white'
                                      : topic.deferred
                                        ? 'bg-sky-500 text-white'
                                        : 'bg-slate-100 text-slate-600',
                            ]"
                            :title="topic.concluded ? 'Omówiony' : topic.deferred ? 'Na następne retro' : null"
                        >
                            {{ topic.concluded ? '✓' : topic.deferred ? '↪' : index + 1 }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span :class="['line-clamp-2 text-[15px] leading-snug font-medium', topic.concluded ? 'text-slate-500 line-through decoration-slate-400' : 'text-slate-900']">{{ topic.title }}</span>
                            <span class="mt-0.5 flex items-center gap-2 text-sm text-slate-500">
                                {{ topic.type === 'cluster' ? `Klaster · ${cardsLabel(topic.card_count)}` : 'Karteczka' }}
                                <span v-if="isDiscussed(topic)" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                    Omawiany teraz
                                </span>
                                <span v-else-if="topic.concluded" class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-800">Omówiony</span>
                                <span v-else-if="topic.deferred" class="rounded-full bg-sky-100 px-2 py-0.5 text-xs font-semibold text-sky-800">Na następne retro</span>
                                <span v-else-if="isClosed" class="rounded-full bg-slate-200 px-2 py-0.5 text-xs font-semibold text-slate-600">Nieomówiony</span>
                                <ActionItemBadge v-if="actionItemsOf(topic).length" :items="actionItemsOf(topic)" labelled />
                            </span>
                        </span>
                        <span
                            :class="[
                                'flex shrink-0 flex-col items-center rounded-lg px-2.5 py-1 leading-none',
                                topic.votes > 0 ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-400',
                            ]"
                            :title="`Głosy: ${topic.votes}`"
                        >
                            <span class="text-lg font-bold">{{ topic.votes }}</span>
                            <span class="text-[10px] font-medium uppercase">{{ votesWord(topic.votes) }}</span>
                        </span>
                    </button>
                    <div
                        v-if="canManageActionItems"
                        :class="['mt-1 ml-9 flex-wrap gap-1', isDiscussed(topic) || isSelected(topic) ? 'flex' : 'hidden group-focus-within:flex group-hover:flex']"
                    >
                        <button type="button" class="rounded-md px-2.5 py-1 text-sm font-medium whitespace-nowrap text-indigo-700 hover:bg-indigo-50" @click="addActionFor(topic)">
                            + Akcja do tego tematu
                        </button>
                        <template v-if="isFacilitator">
                            <button
                                v-if="isClosedOff(topic)"
                                type="button"
                                class="rounded-md px-2.5 py-1 text-sm font-medium whitespace-nowrap text-slate-500 hover:bg-slate-100"
                                @click="setOutcome(topic, null)"
                            >
                                ↺ Przywróć do omówienia
                            </button>
                            <template v-else>
                                <button
                                    type="button"
                                    class="rounded-md border border-emerald-300 bg-white px-2.5 py-1 text-sm font-medium whitespace-nowrap text-emerald-700 hover:bg-emerald-50"
                                    :title="isDiscussed(topic) ? 'Oznacz jako omówiony i przejdź do następnego tematu' : 'Oznacz jako omówiony'"
                                    @click="setOutcome(topic, 'concluded')"
                                >
                                    ✓ Oznacz jako omówiony
                                </button>
                                <button
                                    type="button"
                                    class="rounded-md border border-sky-300 bg-white px-2.5 py-1 text-sm font-medium whitespace-nowrap text-sky-700 hover:bg-sky-50"
                                    title="Nie zdążyliśmy: temat trafi na następną tablicę"
                                    @click="setOutcome(topic, 'deferred')"
                                >
                                    ↪ Przenieś na następne retro
                                </button>
                            </template>
                        </template>
                    </div>
                </li>
            </ol>
        </section>

        <section v-else class="min-h-0 flex-1 overflow-y-auto px-5 py-5" role="tabpanel">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h2 class="text-lg font-semibold text-slate-900">Action Items</h2>
                <button
                    v-if="board.action_items.length"
                    type="button"
                    class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50"
                    title="Skopiuj listę akcji jako wiadomość na Slacka"
                    @click="copyForSlack"
                >
                    💬 Kopiuj na Slacka
                </button>
            </div>

            <p v-if="board.action_items.length === 0" class="mb-4 rounded-lg border border-dashed border-slate-300 px-4 py-3 text-sm text-slate-500">
                Jeszcze nic nie ustaliliście. Dopisz pierwszą akcję poniżej.
            </p>

            <ul class="mb-4 space-y-2.5">
                <li v-for="item in board.action_items" :key="item.id" class="rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                    <form v-if="editingItem?.id === item.id" class="space-y-2" @submit.prevent="saveEditing(item)">
                        <input
                            v-model="editingItem.text"
                            maxlength="280"
                            class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-[15px] outline-none focus:border-indigo-500"
                        />
                        <input
                            v-model="editingItem.owner"
                            maxlength="60"
                            placeholder="Kto odpowiada?"
                            class="w-full rounded-md border border-slate-300 px-2.5 py-1.5 text-sm outline-none focus:border-indigo-500"
                        />
                        <div class="flex justify-end gap-2">
                            <button type="button" class="rounded-md px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-100" @click="editingItem = null">Anuluj</button>
                            <button type="submit" class="rounded-md bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-indigo-500">Zapisz</button>
                        </div>
                    </form>

                    <template v-else>
                        <div class="flex items-start gap-2.5">
                            <span class="mt-0.5 grid size-5 shrink-0 place-items-center rounded border-2 border-slate-300" />
                            <p class="min-w-0 flex-1 text-[15px] leading-snug font-medium break-words text-slate-900">{{ item.text }}</p>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 pl-7.5 text-sm">
                            <span
                                :class="['rounded-full px-2.5 py-0.5 font-medium', item.owner ? 'bg-indigo-50 text-indigo-800' : 'bg-slate-100 text-slate-500']"
                            >
                                👤 {{ item.owner || 'nikt nie przypisany' }}
                            </span>
                            <span v-if="itemTopic(item)" class="max-w-full truncate rounded-full bg-slate-100 px-2.5 py-0.5 text-slate-600" :title="itemTopic(item)">
                                ↳ {{ itemTopic(item) }}
                            </span>
                        </div>
                        <div v-if="canManageActionItems" class="mt-2 flex justify-end gap-1 text-sm">
                            <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100 hover:text-slate-800" @click="startEditing(item)">Edytuj</button>
                            <button type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-rose-50 hover:text-rose-700" @click="deleteActionItem(item)">Usuń</button>
                        </div>
                    </template>
                </li>
            </ul>

            <form v-if="canManageActionItems" class="space-y-2 rounded-xl border border-indigo-100 bg-indigo-50/60 p-3.5" @submit.prevent="addActionItem">
                <label class="block text-sm font-semibold text-slate-700" for="new-action-item">Nowa akcja</label>
                <input
                    id="new-action-item"
                    ref="newItemInput"
                    v-model="newItem.text"
                    maxlength="280"
                    placeholder="Co robimy?"
                    class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-2 text-[15px] outline-none focus:border-indigo-500"
                />
                <div class="flex gap-2">
                    <input
                        v-model="newItem.owner"
                        maxlength="60"
                        placeholder="Kto odpowiada?"
                        class="min-w-0 flex-1 rounded-md border border-slate-300 bg-white px-2.5 py-2 text-sm outline-none focus:border-indigo-500"
                    />
                    <button type="submit" class="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:opacity-50" :disabled="!newItem.text.trim()">
                        Dodaj
                    </button>
                </div>
                <p v-if="targetTopic" class="flex items-center gap-1.5 text-sm text-slate-600">
                    <span class="min-w-0 truncate">↳ Temat: <strong class="font-medium text-slate-800">{{ targetTopic.title }}</strong></span>
                    <button type="button" class="shrink-0 rounded px-1.5 text-slate-400 hover:bg-white hover:text-slate-700" title="Nie przypinaj do tematu" @click="chosenTopic = false">
                        ×
                    </button>
                </p>
                <p v-else class="text-sm text-slate-500">Bez tematu.</p>
            </form>
        </section>

        <footer class="flex gap-2 border-t border-slate-200 bg-white px-5 py-3">
            <button type="button" class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50" @click="copyMarkdown">
                📋 Kopiuj podsumowanie
            </button>
            <a :href="`${exportUrl}?download=1`" class="rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50">
                ⬇ Pobierz .md
            </a>
        </footer>
    </aside>
</template>
