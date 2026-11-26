<script setup>
import { nextTick, onMounted, ref, watch } from 'vue';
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
    highlighted: Boolean,
    emphasized: Boolean,
});

const emit = defineEmits(['grab', 'edit', 'save', 'cancel', 'delete']);

const MAX_LENGTH = 280;
const text = ref(props.card.text ?? '');

/** Long texts get a smaller font so they still fit on a card of fixed size. */
function textSizeClass(content) {
    const length = content?.length ?? 0;
    if (length > 180) {
        return 'text-[12px] leading-tight';
    }
    if (length > 100) {
        return 'text-[13px] leading-snug';
    }
    return 'text-[15px] leading-snug';
}
const textarea = ref(null);
let finished = false;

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
            lifted ? 'z-30 scale-105 rotate-[-1.5deg] shadow-xl shadow-slate-900/20' : 'z-10 shadow-md shadow-slate-900/10',
            lockedByName ? 'ring-2 ring-indigo-400 ring-offset-1' : '',
            highlighted ? 'ring-4 ring-indigo-400/60' : '',
            emphasized ? 'ring-4 ring-amber-400' : '',
            draggable && !editing ? 'cursor-grab active:cursor-grabbing' : '',
            'transition-[transform,box-shadow] duration-100',
        ]"
        :style="{ left: `${left}px`, top: `${top}px`, width: `${CARD_WIDTH}px`, height: `${CARD_HEIGHT}px` }"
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
            <p :class="['flex-1 overflow-hidden break-words whitespace-pre-wrap', textSizeClass(card.text)]" :title="card.text">{{ card.text }}</p>
            <slot name="footer" />
        </template>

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
        <span
            v-if="lockedByName"
            class="absolute -bottom-3 left-2 rounded-full bg-indigo-500 px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-white shadow"
        >
            {{ lockedByName }} przesuwa
        </span>
    </div>
</template>
