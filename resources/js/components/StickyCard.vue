<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { CARD_HEIGHT, CARD_WIDTH } from '../lib/board';

const props = defineProps({
    card: { type: Object, required: true },
    colors: { type: Object, required: true },
    left: { type: Number, required: true },
    top: { type: Number, required: true },
    editing: Boolean,
    lifted: Boolean,
    draggable: Boolean,
    canEdit: Boolean,
    lockedByName: { type: String, default: null },
    /** Height of the card on the board, grown to fit its text (see cardHeight in lib/board.js). */
    height: { type: Number, default: CARD_HEIGHT },
    highlighted: Boolean,
    emphasized: Boolean,
    /** Picked on the board to be shown in the discussion panel. */
    selected: Boolean,
});

const emit = defineEmits(['grab', 'edit', 'save', 'cancel', 'delete']);

const MAX_LENGTH = 280;
const text = ref(props.card.text ?? '');

/** Short texts read a bit larger; the rest uses the size the card height estimate assumes. */
function textSizeClass(content) {
    return (content?.length ?? 0) <= 40 ? 'text-[15px] leading-snug' : 'text-[14px] leading-snug';
}
const textarea = ref(null);
let finished = false;

/**
 * Text that does not fit even on the tallest card is cut off; the expand button grows
 * the card to show everything (on top of its neighbours) until it is collapsed again.
 */
const textElement = ref(null);
const overflowing = ref(false);
const expandedByUser = ref(false);
let resizeObserver = null;

function measureOverflow() {
    const element = textElement.value;
    overflowing.value = !!element && element.scrollHeight > element.clientHeight + 1;
}

const expanded = computed(() => expandedByUser.value && overflowing.value && !props.lifted && !props.editing);

watch(textElement, (element, previous) => {
    resizeObserver ??= new ResizeObserver(() => !expanded.value && measureOverflow());
    if (previous) {
        resizeObserver.unobserve(previous);
    }
    if (element) {
        resizeObserver.observe(element);
        measureOverflow();
    }
});
watch(() => props.card.text, () => nextTick(measureOverflow));
onBeforeUnmount(() => resizeObserver?.disconnect());

async function focusEditor() {
    finished = false;
    text.value = props.card.text ?? '';
    await nextTick();
    textarea.value?.focus();
    textarea.value?.select();
}

onMounted(() => props.editing && focusEditor());
watch(() => props.editing, (editing) => editing && focusEditor());

function finish(save) {
    if (finished) {
        return;
    }
    finished = true;
    const trimmed = text.value.trim();
    if (save && trimmed && trimmed !== props.card.text) {
        emit('save', trimmed);
    } else {
        emit('cancel');
    }
}

function onKeydown(event) {
    if (event.key === 'Enter' && !event.shiftKey) {
        event.preventDefault();
        finish(true);
    } else if (event.key === 'Escape') {
        finish(false);
    }
}
</script>

<template>
    <div
        :class="[
            'group absolute flex touch-none flex-col rounded-sm border p-3 text-slate-800 select-none',
            card.is_face_down ? 'border-slate-300 bg-slate-200' : [colors.card, colors.cardBorder],
            lifted ? 'z-30 scale-105 rotate-[-1.5deg] shadow-xl shadow-slate-900/20' : expanded ? 'z-40 shadow-xl shadow-slate-900/20' : 'z-10 shadow-md shadow-slate-900/10',
            lockedByName ? 'ring-2 ring-indigo-400 ring-offset-1' : '',
            highlighted ? 'ring-4 ring-indigo-400/60' : '',
            emphasized ? 'ring-4 ring-amber-400' : selected ? 'ring-4 ring-indigo-500 ring-offset-2' : '',
            draggable && !editing ? 'cursor-grab active:cursor-grabbing' : '',
            'transition-[transform,box-shadow] duration-100',
        ]"
        :style="{ left: `${left}px`, top: `${top}px`, width: `${CARD_WIDTH}px`, height: expanded ? 'auto' : `${height}px`, minHeight: `${height}px` }"
        @pointerdown="!editing && emit('grab', $event)"
        @dblclick.stop="canEdit && !editing && emit('edit')"
    >
        <template v-if="editing">
            <textarea
                ref="textarea"
                v-model="text"
                :maxlength="MAX_LENGTH"
                rows="4"
                class="flex-1 resize-none bg-transparent text-[15px] leading-snug outline-none placeholder:text-slate-500/70"
                placeholder="Napisz coś… (Enter zapisuje)"
                @keydown="onKeydown"
                @blur="finish(true)"
                @pointerdown.stop
            />
            <div class="mt-1 text-right text-[11px] text-slate-500">{{ text.length }}/{{ MAX_LENGTH }}</div>
        </template>

        <template v-else-if="card.is_face_down">
            <div
                class="grid flex-1 place-items-center rounded-sm text-2xl text-slate-400"
                style="background-image: repeating-linear-gradient(45deg, transparent 0 8px, rgb(148 163 184 / 0.18) 8px 16px)"
                title="Zakryta karteczka innego uczestnika"
            >
                ✎
            </div>
        </template>

        <template v-else>
            <div class="relative flex min-h-0 flex-1 flex-col">
                <p ref="textElement" :class="['flex-1 overflow-hidden break-words whitespace-pre-wrap', textSizeClass(card.text)]">{{ card.text }}</p>
                <span
                    v-if="overflowing && !expanded"
                    :class="['pointer-events-none absolute inset-x-0 bottom-0 h-6 bg-gradient-to-t to-transparent', colors.fade]"
                />
            </div>
            <slot name="footer" />
        </template>

        <span
            v-if="card.carried_over && !editing"
            class="absolute -top-2 right-5 rounded-full bg-sky-600 px-1.5 py-0.5 text-[10px] font-semibold text-white shadow"
            title="Temat odłożony na poprzednim retro"
        >
            ↪ z poprzedniego retro
        </span>
        <span
            v-if="card.is_mine && !editing"
            class="absolute -top-2 -left-2 rounded-full bg-slate-800 px-1.5 py-0.5 text-[10px] font-semibold text-white shadow"
            title="Twoja karteczka"
        >
            Ty
        </span>
        <button
            v-if="canEdit && !editing"
            type="button"
            class="absolute -top-2 -right-2 hidden size-6 place-items-center rounded-full bg-white text-sm text-slate-500 shadow hover:text-rose-600 group-hover:grid"
            title="Usuń karteczkę"
            @pointerdown.stop
            @click.stop="emit('delete')"
        >
            ×
        </button>
        <button
            v-if="overflowing && !editing && !lifted"
            type="button"
            class="absolute -right-2 -bottom-2 z-10 grid size-6 place-items-center rounded-full border border-slate-200 bg-white text-slate-600 shadow hover:bg-slate-50 hover:text-slate-900"
            :title="expanded ? 'Zwiń karteczkę' : 'Rozwiń, żeby zobaczyć cały tekst'"
            :aria-expanded="expanded"
            @pointerdown.stop
            @dblclick.stop
            @click.stop="expandedByUser = !expandedByUser"
        >
            <svg viewBox="0 0 16 16" class="size-3.5 transition-transform" :class="expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M4 6l4 4 4-4" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </button>
        <span
            v-if="lockedByName"
            class="absolute -bottom-3 left-2 max-w-[160px] truncate rounded-full bg-indigo-500 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-white shadow"
        >
            {{ lockedByName }} przesuwa
        </span>
    </div>
</template>
