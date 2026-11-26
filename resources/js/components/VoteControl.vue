<script setup>
defineProps({
    mine: { type: Number, default: 0 },
    total: { type: Number, default: null },
    canVote: Boolean,
    canAddMore: Boolean,
});

const emit = defineEmits(['add', 'remove']);
</script>

<template>
    <div class="flex items-center gap-1" @pointerdown.stop @dblclick.stop>
        <template v-if="canVote">
            <button
                type="button"
                class="grid size-6 place-items-center rounded-full bg-white/80 text-sm font-bold text-slate-600 shadow-sm hover:bg-white disabled:opacity-30"
                :disabled="mine === 0"
                title="Cofnij głos"
                @click="emit('remove')"
            >
                −
            </button>
            <span class="flex min-w-6 items-center justify-center gap-0.5" :title="`Twoje głosy: ${mine}`">
                <span v-for="index in mine" :key="index" class="size-2.5 rounded-full bg-indigo-600" />
                <span v-if="mine === 0" class="text-xs text-slate-500">0</span>
            </span>
            <button
                type="button"
                class="grid size-6 place-items-center rounded-full bg-indigo-600 text-sm font-bold text-white shadow-sm hover:bg-indigo-500 disabled:opacity-30"
                :disabled="!canAddMore"
                title="Dodaj głos"
                @click="emit('add')"
            >
                +
            </button>
        </template>
        <span
            v-else-if="total !== null"
            :class="['rounded-full px-2 py-0.5 text-xs font-bold', total > 0 ? 'bg-indigo-600 text-white' : 'bg-white/80 text-slate-500']"
            :title="`Głosy: ${total}`"
        >
            ★ {{ total }}
        </span>
    </div>
</template>
