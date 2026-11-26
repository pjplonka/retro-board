<script setup>
import { computed } from 'vue';
import { avatarColor, initials } from '../lib/board';

const props = defineProps({
    members: { type: Array, required: true },
    meId: { type: Number, required: true },
    facilitatorId: { type: Number, default: null },
});

const MAX_VISIBLE = 6;

const others = computed(() => props.members.filter((member) => member.id !== props.meId));
const visible = computed(() => others.value.slice(0, MAX_VISIBLE));
const hiddenCount = computed(() => others.value.length - visible.value.length);
</script>

<template>
    <div class="flex items-center gap-2">
        <div class="flex -space-x-2">
            <span
                v-for="member in visible"
                :key="member.id"
                :class="[avatarColor(member.id), 'relative grid size-8 place-items-center rounded-full text-xs font-semibold text-white ring-2 ring-white']"
                :title="member.id === facilitatorId ? `${member.name} (prowadzący)` : member.name"
            >
                {{ initials(member.name) }}
                <span v-if="member.id === facilitatorId" class="absolute -top-1.5 -right-1 text-[11px]">👑</span>
            </span>
            <span v-if="hiddenCount > 0" class="grid size-8 place-items-center rounded-full bg-slate-200 text-xs font-semibold text-slate-600 ring-2 ring-white">
                +{{ hiddenCount }}
            </span>
        </div>
        <span class="text-xs text-slate-500">{{ members.length }} online</span>
    </div>
</template>
