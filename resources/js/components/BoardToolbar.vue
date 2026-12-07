<script setup>
import { computed, ref } from 'vue';
import { PHASES } from '../lib/board';
import { boardAction } from '../lib/actions';
import CountdownTimer from './CountdownTimer.vue';

const props = defineProps({
    board: { type: Object, required: true },
    members: { type: Array, required: true },
    me: { type: Object, required: true },
    isFacilitator: Boolean,
});

const emit = defineEmits(['flash']);

const TIMER_PRESETS = [3, 5, 10];

const phaseIndex = computed(() => PHASES.findIndex((phase) => phase.value === props.board.phase));
const previousPhase = computed(() => PHASES[phaseIndex.value - 1] ?? null);
const nextPhase = computed(() => PHASES[phaseIndex.value + 1] ?? null);
const facilitatorOnline = computed(() => props.board.facilitator && props.members.some((member) => member.id === props.board.facilitator.id));
const canClaim = computed(() => !props.isFacilitator && !facilitatorOnline.value);
const handOverCandidates = computed(() => props.members.filter((member) => member.id !== props.me.id));
const handOverOpen = ref(false);

const fail = (message) => emit('flash', message);

function goTo(phase) {
    const loosesVotes = phaseIndex.value >= 2 && PHASES.findIndex((candidate) => candidate.value === phase.value) < 2;
    if (loosesVotes && !confirm('Cofnięcie przed głosowanie usunie wszystkie oddane głosy. Kontynuować?')) {
        return;
    }
    boardAction('put', `/boards/${props.board.id}/phase`, { phase: phase.value }, fail);
}

function claim() {
    boardAction('post', `/boards/${props.board.id}/facilitator`, {}, fail);
}

function handOver(member) {
    handOverOpen.value = false;
    boardAction('put', `/boards/${props.board.id}/facilitator`, { participant_id: member.id }, fail);
}

function startTimer(minutes) {
    boardAction('put', `/boards/${props.board.id}/timer`, { seconds: minutes * 60 }, fail);
}

function stopTimer() {
    boardAction('delete', `/boards/${props.board.id}/timer`, {}, fail);
}

function setVotes(event) {
    const votes = Number(event.target.value);
    if (votes >= 1 && votes <= 20 && votes !== props.board.votes_per_participant) {
        boardAction('patch', `/boards/${props.board.id}/settings`, { votes_per_participant: votes }, fail);
    }
}

function setScheduledFor(event) {
    const date = event.target.value || null;
    if (date !== props.board.scheduled_for) {
        boardAction('patch', `/boards/${props.board.id}/settings`, { scheduled_for: date }, fail);
    }
}
</script>

<template>
    <div class="relative z-20 flex shrink-0 flex-wrap items-center gap-x-4 gap-y-2 border-b border-slate-200 bg-white/90 px-4 py-2 backdrop-blur">
        <ol class="flex items-center gap-1">
            <li v-for="(phase, index) in PHASES" :key="phase.value" class="flex items-center gap-1">
                <span
                    :class="[
                        'rounded-full px-2.5 py-1 text-xs font-semibold whitespace-nowrap',
                        index === phaseIndex ? 'bg-indigo-600 text-white' : index < phaseIndex ? 'bg-indigo-50 text-indigo-700' : 'text-slate-400',
                    ]"
                    :title="phase.hint"
                >
                    {{ index + 1 }}. {{ phase.label }}
                </span>
                <span v-if="index < PHASES.length - 1" class="text-slate-300">›</span>
            </li>
        </ol>

        <template v-if="isFacilitator">
            <div class="flex items-center gap-1">
                <button
                    v-if="previousPhase"
                    type="button"
                    class="rounded-md border border-slate-200 px-2.5 py-1 text-sm text-slate-600 hover:bg-slate-50"
                    @click="goTo(previousPhase)"
                >
                    ← {{ previousPhase.label }}
                </button>
                <button
                    v-if="nextPhase"
                    type="button"
                    class="rounded-md bg-indigo-600 px-3 py-1 text-sm font-medium text-white hover:bg-indigo-500"
                    @click="goTo(nextPhase)"
                >
                    {{ nextPhase.label }} →
                </button>
            </div>
        </template>

        <slot />

        <div class="ml-auto flex flex-wrap items-center gap-3">
            <label v-if="isFacilitator && board.phase === 'writing'" class="flex items-center gap-1.5 text-sm text-slate-600">
                Dzień retro
                <input type="date" :value="board.scheduled_for" class="rounded-md border border-slate-300 px-2 py-0.5 text-sm" @change="setScheduledFor" />
            </label>
            <label v-if="isFacilitator && phaseIndex < 2" class="flex items-center gap-1.5 text-sm text-slate-600">
                Głosy na osobę
                <input
                    type="number"
                    min="1"
                    max="20"
                    :value="board.votes_per_participant"
                    class="w-14 rounded-md border border-slate-300 px-2 py-0.5 text-sm"
                    @change="setVotes"
                />
            </label>

            <CountdownTimer v-if="board.timer_ends_at" :ends-at="board.timer_ends_at" :server-now="board.server_now" />
            <div v-if="isFacilitator" class="flex items-center gap-1 text-sm">
                <button
                    v-for="minutes in TIMER_PRESETS"
                    :key="minutes"
                    type="button"
                    class="rounded-md px-2 py-1 text-slate-600 hover:bg-slate-100"
                    :title="`Odliczaj ${minutes} min`"
                    @click="startTimer(minutes)"
                >
                    {{ minutes }}′
                </button>
                <button v-if="board.timer_ends_at" type="button" class="rounded-md px-2 py-1 text-slate-500 hover:bg-slate-100" @click="stopTimer">
                    Stop
                </button>
            </div>

            <div class="relative flex items-center gap-2 text-sm">
                <template v-if="isFacilitator">
                    <span class="rounded-full bg-amber-100 px-2.5 py-1 font-medium text-amber-800">👑 Prowadzisz</span>
                    <button
                        type="button"
                        class="rounded-md px-2 py-1 text-slate-600 hover:bg-slate-100 disabled:opacity-40"
                        :disabled="handOverCandidates.length === 0"
                        @click="handOverOpen = !handOverOpen"
                    >
                        Przekaż rolę ▾
                    </button>
                    <ul
                        v-if="handOverOpen"
                        class="absolute top-full right-0 z-50 mt-1 min-w-44 rounded-lg border border-slate-200 bg-white py-1 shadow-lg"
                    >
                        <li v-for="member in handOverCandidates" :key="member.id">
                            <button type="button" class="w-full max-w-72 truncate px-3 py-1.5 text-left hover:bg-slate-50" @click="handOver(member)">
                                {{ member.name }}
                            </button>
                        </li>
                    </ul>
                </template>
                <template v-else>
                    <span v-if="board.facilitator" class="text-slate-600">
                        Prowadzi: <strong class="inline-block max-w-48 truncate align-bottom font-medium text-slate-900">{{ board.facilitator.name }}</strong>
                        <span v-if="!facilitatorOnline" class="text-slate-400">(offline)</span>
                    </span>
                    <span v-else class="text-slate-500">Nikt nie prowadzi</span>
                    <button
                        v-if="canClaim"
                        type="button"
                        class="rounded-md bg-amber-400 px-3 py-1 font-medium text-amber-950 hover:bg-amber-300"
                        @click="claim"
                    >
                        Zostań prowadzącym
                    </button>
                </template>
            </div>
        </div>
    </div>
</template>
