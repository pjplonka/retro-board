<script setup>
import { computed } from 'vue';

const props = defineProps({
    /** 'concluded', 'deferred' or 'open'. */
    status: { type: String, required: true },
    /** Whether the board is closed: an open topic then was never discussed rather than still waiting. */
    closed: Boolean,
});

const STYLES = {
    concluded: { icon: '✓', label: 'Omówiony', classes: 'bg-emerald-500 text-white' },
    deferred: { icon: '↪', label: 'Na następne retro', classes: 'bg-sky-500 text-white' },
    open: { icon: '…', label: 'Do omówienia', classes: 'bg-white text-slate-500 ring-1 ring-slate-300' },
    untouched: { icon: '–', label: 'Nieomówiony', classes: 'bg-slate-300 text-slate-700' },
};

const style = computed(() => STYLES[props.status === 'open' && props.closed ? 'untouched' : props.status]);
</script>

<template>
    <span
        :class="['grid size-6 shrink-0 place-items-center rounded-full text-xs leading-none font-bold shadow-sm', style.classes]"
        :title="style.label"
        :aria-label="style.label"
    >
        {{ style.icon }}
    </span>
</template>
