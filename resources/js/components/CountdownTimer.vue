<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { isMuted, playChime, setMuted } from '../lib/sound';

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

const muted = ref(isMuted());

function toggleMuted() {
    muted.value = !muted.value;
    setMuted(muted.value);
}

/** Chime only when the countdown reaches zero while the board is open, not when opening an already finished one. */
watch(remaining, (value, previous) => {
    if (value === 0 && previous > 0 && !muted.value) {
        playChime();
    }
});

onMounted(() => (interval = setInterval(() => (now.value = Date.now()), 250)));
onBeforeUnmount(() => clearInterval(interval));
</script>

<template>
    <button
        type="button"
        :class="[
            'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 font-mono text-sm font-semibold tabular-nums',
            remaining === 0 ? 'animate-pulse bg-rose-100 text-rose-700' : remaining <= 30 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-700',
        ]"
        :title="muted ? 'Dźwięk na koniec czasu wyłączony — kliknij, żeby włączyć' : 'Na koniec czasu zabrzmi sygnał — kliknij, żeby wyciszyć'"
        :aria-pressed="!muted"
        @click="toggleMuted"
    >
        ⏱ {{ remaining === 0 ? 'Czas minął' : label }}
        <span class="text-xs" aria-hidden="true">{{ muted ? '🔕' : '🔔' }}</span>
    </button>
</template>
