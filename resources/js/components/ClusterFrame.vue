<script setup>
import { ref, watch } from 'vue';

const props = defineProps({
    cluster: { type: Object, required: true },
    colors: { type: Object, required: true },
    left: { type: Number, required: true },
    top: { type: Number, required: true },
    width: { type: Number, required: true },
    height: { type: Number, required: true },
    titleHeight: { type: Number, required: true },
    editable: Boolean,
    draggable: Boolean,
    lifted: Boolean,
    highlighted: Boolean,
    emphasized: Boolean,
    /** Picked on the board to be shown in the discussion panel. */
    selected: Boolean,
});

const emit = defineEmits(['grab', 'rename', 'ungroup']);

const title = ref(props.cluster.title);
watch(
    () => props.cluster.title,
    (value) => (title.value = value),
);

function saveTitle() {
    const trimmed = title.value.trim();
    if (trimmed !== props.cluster.title) {
        emit('rename', trimmed);
    }
}
</script>

<template>
    <div
        :class="[
            'absolute rounded-xl border-2 bg-white/60 backdrop-blur-[1px]',
            colors.cardBorder,
            lifted ? 'z-20 shadow-2xl shadow-slate-900/20' : 'z-[5] shadow-sm',
            highlighted ? 'ring-4 ring-indigo-400/60' : '',
            emphasized ? 'ring-4 ring-amber-400' : selected ? 'ring-4 ring-indigo-500 ring-offset-2' : '',
        ]"
        :style="{ left: `${left}px`, top: `${top}px`, width: `${width}px`, height: `${height}px` }"
    >
        <div
            :class="['flex items-center gap-1 px-2', draggable ? 'cursor-grab active:cursor-grabbing' : '']"
            :style="{ height: `${titleHeight}px` }"
            @pointerdown="emit('grab', $event)"
        >
            <span v-if="draggable" class="text-slate-400 select-none" title="Przeciągnij, aby przesunąć klaster">⠿</span>
            <input
                v-if="editable"
                v-model="title"
                maxlength="120"
                placeholder="Nazwij temat…"
                class="min-w-0 flex-1 rounded bg-transparent px-1 py-0.5 text-sm font-semibold text-slate-800 outline-none placeholder:font-normal placeholder:text-slate-400 hover:bg-white focus:bg-white focus:ring-1 focus:ring-indigo-300"
                @pointerdown.stop
                @keydown.enter="$event.target.blur()"
                @blur="saveTitle"
            />
            <span v-else class="min-w-0 flex-1 truncate px-1 text-sm font-semibold text-slate-800">{{ cluster.title || 'Bez tytułu' }}</span>
            <slot name="actions" />
            <button
                v-if="editable"
                type="button"
                class="rounded px-1 text-slate-400 hover:bg-white hover:text-rose-600"
                title="Rozgrupuj"
                @pointerdown.stop
                @click="emit('ungroup')"
            >
                ⨯
            </button>
        </div>
    </div>
</template>
