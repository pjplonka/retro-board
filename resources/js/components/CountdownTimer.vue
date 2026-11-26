<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    endsAt: { type: String, required: true },
    serverNow: { type: String, required: true },
});

const now = ref(Date.now());
let interval = null;

/** Difference between the server clock and this browser's clock, so everyone sees the same countdown. */
const clockOffset = computed(() => Date.parse(props.serverNow) - Date.now());
const remaining = computed(() => Math.max(0, Math.round((Date.parse(props.endsAt) - (now.value + clockOffset.value)) / 1000)));
const label = computed(() => `${Math.floor(remaining.value / 60)}:${String(remaining.value % 60).padStart(2, '0')}`);

onMounted(() => (interval = setInterval(() => (now.value = Date.now()), 250)));
onBeforeUnmount(() => clearInterval(interval));
</script>

<template>
    <span
        :class="[
            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-mono text-sm font-semibold tabular-nums',
            remaining === 0 ? 'animate-pulse bg-rose-100 text-rose-700' : remaining <= 30 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700',
        ]"
    >
        ⏱ {{ remaining === 0 ? 'Czas minął' : label }}
    </span>
</template>
