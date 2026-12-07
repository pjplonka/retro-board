<script setup>
import { computed } from 'vue';

const props = defineProps({
    /** Action items pinned to one topic. */
    items: { type: Array, required: true },
    /** Whether to spell out the count ("2 akcje") rather than show the number alone. */
    labelled: Boolean,
});

function actionsWord(count) {
    const lastDigit = count % 10;
    const lastTwo = count % 100;
    if (count === 1) {
        return 'akcja';
    }
    return lastDigit >= 2 && lastDigit <= 4 && (lastTwo < 10 || lastTwo >= 20) ? 'akcje' : 'akcji';
}

const tooltip = computed(() => props.items.map((item) => `• ${item.text}${item.owner ? ` (${item.owner})` : ''}`).join('\n'));
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-violet-600 px-2 py-0.5 text-xs leading-none font-bold whitespace-nowrap text-white shadow-sm"
        :title="`Action items:\n${tooltip}`"
        :aria-label="`${items.length} ${actionsWord(items.length)}`"
    >
        ⚑ {{ items.length }}<template v-if="labelled"> {{ actionsWord(items.length) }}</template>
    </span>
</template>
