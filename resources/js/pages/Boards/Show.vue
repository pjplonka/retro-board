<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import ActionItemBadge from '../../components/ActionItemBadge.vue';
import AppHeader from '../../components/AppHeader.vue';
import BoardToolbar from '../../components/BoardToolbar.vue';
import ClusterFrame from '../../components/ClusterFrame.vue';
import DiscussionPanel from '../../components/DiscussionPanel.vue';
import PresenceAvatars from '../../components/PresenceAvatars.vue';
import StickyCard from '../../components/StickyCard.vue';
import TopicStatusIcon from '../../components/TopicStatusIcon.vue';
import VoteControl from '../../components/VoteControl.vue';
import ZoneHeader from '../../components/ZoneHeader.vue';
import {
    CANVAS_PADDING,
    CARD_HEIGHT,
    cardHeightOf,
    CARD_WIDTH,
    CLUSTER_CARD_GAP,
    CLUSTER_PADDING,
    CLUSTER_TITLE_HEIGHT,
    CLUSTER_WIDTH,
    MAX_COORDINATE,
    MIN_ZONE_HEIGHT,
    ZONE_COLORS,
    ZONE_GAP,
    ZONE_HEADER_HEIGHT,
    ZONE_WIDTH,
    clamp,
    clusterHeight,
    contains,
    cursorColor,
    phaseInfo,
    phaseRules,
    throttle,
    zoneColor,
    zoneLeft,
} from '../../lib/board';
import { boardAction } from '../../lib/actions';
import { http } from '../../lib/http';
import { isMuted, playChime } from '../../lib/sound';

const props = defineProps({
    board: { type: Object, required: true },
});

/** Distance (px) the pointer must travel before a press becomes a drag. */
const DRAG_THRESHOLD = 4;
/** Top of the zones' card area, in canvas coordinates. */
const BODY_TOP = CANVAS_PADDING + ZONE_HEADER_HEIGHT;
/** How often the facilitator's browser confirms they are still here (well under the server's grace period). */
const HEARTBEAT_INTERVAL_MS = 10_000;

const page = usePage();
const me = computed(() => page.props.participant);

/* Local, mutable copies of the board state: optimistic updates and live broadcasts land here. */
const cards = ref([]);
const clusters = ref([]);
const myVotes = ref({ cards: {}, clusters: {} });
/** participant id => votes spent, during Voting (counts only, never targets). */
const votesUsedBy = ref({});
watch(
    () => props.board,
    (board) => {
        cards.value = board.cards.map((card) => ({ ...card }));
        clusters.value = board.clusters.map((cluster) => ({ ...cluster }));
        myVotes.value = board.my_votes;
        votesUsedBy.value = { ...(board.votes_used ?? {}) };
    },
    { immediate: true },
);

const zones = computed(() => props.board.zones);
const rules = computed(() => phaseRules(props.board.phase));
const phase = computed(() => phaseInfo(props.board.phase));
const isFacilitator = computed(() => props.board.facilitator?.id === me.value.id);
const canEditZones = computed(() => isFacilitator.value && rules.value.canEditZones);

/* ---------------------------------------------------------------- geometry */

function zoneIndex(zoneId) {
    return Math.max(0, zones.value.findIndex((zone) => zone.id === zoneId));
}

function zoneAt(canvasX) {
    const index = clamp(Math.floor((canvasX - CANVAS_PADDING + ZONE_GAP / 2) / (ZONE_WIDTH + ZONE_GAP)), 0, zones.value.length - 1);
    return { index, zone: zones.value[index] };
}

function cardsOf(cluster) {
    return cards.value.filter((card) => card.cluster_id === cluster.id).sort((a, b) => a.id - b.id);
}

const zoneHeight = computed(() => {
    const cardBottoms = cards.value.filter((card) => !card.cluster_id).map((card) => card.y + cardHeightOf(card));
    const clusterBottoms = clusters.value.map((cluster) => cluster.y + clusterHeight(cardsOf(cluster)));
    return Math.max(MIN_ZONE_HEIGHT, ...cardBottoms.map((bottom) => bottom + 240), ...clusterBottoms.map((bottom) => bottom + 240));
});
const canvasWidth = computed(() => zoneLeft(zones.value.length) - ZONE_GAP + CANVAS_PADDING + (canEditZones.value ? 200 : 0));
const canvasHeight = computed(() => BODY_TOP + zoneHeight.value + CANVAS_PADDING);

const canvas = ref(null);

function canvasPoint(event) {
    const rect = canvas.value.getBoundingClientRect();
    return { x: event.clientX - rect.left, y: event.clientY - rect.top };
}

/** Converts the top-left corner of something `width` wide into a position inside the zone it lands in. */
function placementAt(left, top, width = CARD_WIDTH) {
    const { index, zone } = zoneAt(left + width / 2);
    return {
        zone_id: zone.id,
        x: Math.round(clamp(left - zoneLeft(index), 0, ZONE_WIDTH - width)),
        y: Math.round(clamp(top - BODY_TOP, 0, MAX_COORDINATE)),
    };
}

/* -------------------------------------------------------------- live state */

const members = ref([]);
const remoteDrags = reactive({}); // "card:12" / "cluster:3" -> { left, top, by }
const cursors = reactive({}); // participantId -> { x, y }
const drag = ref(null);
const draft = ref(null);
const editingId = ref(null);
const notice = ref(null);
let noticeTimer = null;

/* The facilitator renames the board by clicking its name in the header. */
const nameDraft = ref(null);
const nameInput = ref(null);

async function startRenaming() {
    nameDraft.value = props.board.name;
    await nextTick();
    nameInput.value?.select();
}

function finishRenaming(save) {
    const name = nameDraft.value?.trim();
    nameDraft.value = null;
    if (save && name && name !== props.board.name) {
        boardAction('patch', `/boards/${props.board.id}/settings`, { name }, flash);
    }
}

const scheduledForInput = ref(null);
const scheduledForLabel = computed(() => {
    if (!props.board.scheduled_for) {
        return 'Ustaw dzień retro';
    }
    const day = new Date(`${props.board.scheduled_for}T00:00:00`).toLocaleDateString('pl-PL', { weekday: 'long', day: 'numeric', month: 'long' });
    return props.board.upcoming ? `Zaplanowane na ${day}` : day;
});

function pickScheduledFor() {
    scheduledForInput.value?.showPicker?.() ?? scheduledForInput.value?.focus();
}

function setScheduledFor(event) {
    const date = event.target.value || null;
    if (date !== props.board.scheduled_for) {
        boardAction('patch', `/boards/${props.board.id}/settings`, { scheduled_for: date }, flash);
    }
}

function flash(message) {
    notice.value = message;
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => (notice.value = null), 3500);
}

function memberName(participantId) {
    return members.value.find((member) => member.id === participantId)?.name ?? 'Ktoś';
}

function isBeingDragged(kind, id) {
    return drag.value?.active && drag.value.kind === kind && drag.value.id === id;
}

function clusterPosition(cluster) {
    if (isBeingDragged('cluster', cluster.id)) {
        return { left: drag.value.left, top: drag.value.top };
    }
    if (remoteDrags[`cluster:${cluster.id}`]) {
        return remoteDrags[`cluster:${cluster.id}`];
    }
    return { left: zoneLeft(zoneIndex(cluster.zone_id)) + cluster.x, top: BODY_TOP + cluster.y };
}

function cardPosition(card) {
    if (isBeingDragged('card', card.id)) {
        return { left: drag.value.left, top: drag.value.top };
    }
    if (remoteDrags[`card:${card.id}`]) {
        return remoteDrags[`card:${card.id}`];
    }
    const cluster = card.cluster_id && clusters.value.find((candidate) => candidate.id === card.cluster_id);
    if (cluster) {
        const origin = clusterPosition(cluster);
        const siblings = cardsOf(cluster);
        const above = siblings.slice(0, siblings.findIndex((candidate) => candidate.id === card.id));
        return {
            left: origin.left + CLUSTER_PADDING,
            top: origin.top + CLUSTER_TITLE_HEIGHT + above.reduce((sum, candidate) => sum + cardHeightOf(candidate) + CLUSTER_CARD_GAP, 0),
        };
    }
    return { left: zoneLeft(zoneIndex(card.zone_id)) + card.x, top: BODY_TOP + card.y };
}

function clusterRect(cluster) {
    return { ...clusterPosition(cluster), width: CLUSTER_WIDTH, height: clusterHeight(cardsOf(cluster)) };
}

function lockHolder(card) {
    const holder = remoteDrags[`card:${card.id}`]?.by ?? card.locked_by;
    return holder && holder !== me.value.id ? holder : null;
}

function canEdit(card) {
    return !rules.value.isReadOnly && !card.is_face_down && (card.is_mine || isFacilitator.value);
}

function cardColors(card) {
    return zoneColor(zones.value[zoneIndex(card.zone_id)]?.color);
}

/**
 * Where the dragged card would go if dropped now: into a cluster, onto a free card
 * (forming a new cluster), or nowhere special. Only while grouping.
 */
const dropTarget = computed(() => {
    const current = drag.value;
    if (!current?.active || current.kind !== 'card' || !rules.value.canCluster) {
        return null;
    }
    const dragged = cards.value.find((card) => card.id === current.id);
    const center = { x: current.left + CARD_WIDTH / 2, y: current.top + (dragged ? cardHeightOf(dragged) : CARD_HEIGHT) / 2 };

    const cluster = clusters.value.find((candidate) => contains(clusterRect(candidate), center));
    if (cluster) {
        return cluster.id === dragged?.cluster_id ? null : { kind: 'cluster', id: cluster.id };
    }
    const card = cards.value.find(
        (candidate) => candidate.id !== current.id && !candidate.cluster_id && contains({ ...cardPosition(candidate), width: CARD_WIDTH, height: cardHeightOf(candidate) }, center),
    );
    return card ? { kind: 'card', id: card.id } : null;
});

/**
 * Merges a card as broadcast to "someone who is not the author" into local state.
 * Our own cards keep their text and ownership even when the broadcast hides them.
 */
function upsertCard(incoming) {
    delete remoteDrags[`card:${incoming.id}`];
    const existing = cards.value.find((card) => card.id === incoming.id);

    if (!existing) {
        cards.value.push(incoming);
    } else if (existing.is_mine) {
        Object.assign(existing, { ...incoming, text: incoming.text ?? existing.text, is_face_down: false, is_mine: true });
    } else {
        Object.assign(existing, incoming);
    }
}

function removeCard(id) {
    cards.value = cards.value.filter((card) => card.id !== id);
    delete remoteDrags[`card:${id}`];
}

function reloadBoard() {
    router.reload({ only: ['board'] });
}

/* --------------------------------------------------------------- channel */

const channelName = `board.${props.board.id}`;
let channel = null;

const whisperCursor = throttle((point) => channel?.whisper('cursor', { id: me.value.id, ...point }), 40);
const whisperDrag = throttle((payload) => channel?.whisper('drag', payload), 30);

function forgetMember(member) {
    delete cursors[member.id];
    for (const [key, remote] of Object.entries(remoteDrags)) {
        if (remote.by === member.id) {
            delete remoteDrags[key];
        }
    }
    cards.value.filter((card) => card.locked_by === member.id).forEach((card) => (card.locked_by = null));
}

onMounted(() => {
    channel = window.Echo.join(channelName)
        .here((present) => (members.value = present))
        .joining((member) => {
            if (!members.value.some((existing) => existing.id === member.id)) {
                members.value.push(member);
            }
        })
        .leaving((member) => {
            members.value = members.value.filter((existing) => existing.id !== member.id);
            forgetMember(member);
        })
        .listen('.card.saved', upsertCard)
        .listen('.card.deleted', ({ id }) => removeCard(id))
        .listen('.card.lock', ({ id, locked_by }) => {
            const card = cards.value.find((candidate) => candidate.id === id);
            if (card) {
                card.locked_by = locked_by;
            }
            if (!locked_by) {
                delete remoteDrags[`card:${id}`];
            }
        })
        .listen('.board.changed', reloadBoard)
        .listen('.votes.counted', ({ participant_id, votes_used }) => (votesUsedBy.value[participant_id] = votes_used))
        .listenForWhisper('cursor', ({ id, x, y }) => (cursors[id] = { x, y }))
        .listenForWhisper('drag', ({ kind, id, left, top, by }) => (remoteDrags[`${kind}:${id}`] = { left, top, by }))
        .listenForWhisper('drop', ({ kind, id }) => delete remoteDrags[`${kind}:${id}`]);

    window.addEventListener('pointermove', onPointerMove);
    window.addEventListener('pointerup', onPointerUp);
    window.addEventListener('pointercancel', onPointerUp);
    window.addEventListener('keydown', deselectOnEscape);
});

onBeforeUnmount(() => {
    window.Echo.leave(channelName);
    window.removeEventListener('pointermove', onPointerMove);
    window.removeEventListener('pointerup', onPointerUp);
    window.removeEventListener('pointercancel', onPointerUp);
    window.removeEventListener('keydown', deselectOnEscape);
});

/* ----------------------------------------------------------- facilitator */

let heartbeat = null;

watch(
    isFacilitator,
    (facilitating) => {
        clearInterval(heartbeat);
        if (facilitating) {
            const beat = () => http.post(`/boards/${props.board.id}/facilitator/heartbeat`).catch(() => {});
            beat();
            heartbeat = setInterval(beat, HEARTBEAT_INTERVAL_MS);
        }
    },
    { immediate: true },
);

onBeforeUnmount(() => clearInterval(heartbeat));

/* ----------------------------------------------------------------- zones */

function updateZone(zone, changes) {
    boardAction('patch', `/zones/${zone.id}`, changes, flash);
}

function deleteZone(zone) {
    if (confirm(`Usunąć strefę „${zone.name}”?`)) {
        boardAction('delete', `/zones/${zone.id}`, {}, flash);
    }
}

function addZone() {
    const used = zones.value.map((zone) => zone.color);
    const color = Object.keys(ZONE_COLORS).find((candidate) => !used.includes(candidate)) ?? 'yellow';
    boardAction('post', `/boards/${props.board.id}/zones`, { name: 'Nowa strefa', color }, flash);
}

/* ------------------------------------------------------------------ drag */

function startDrag(kind, id, position, event) {
    const point = canvasPoint(event);
    drag.value = {
        kind,
        id,
        offsetX: point.x - position.left,
        offsetY: point.y - position.top,
        left: position.left,
        top: position.top,
        startX: event.clientX,
        startY: event.clientY,
        active: false,
        lock: Promise.resolve(),
    };
}

function grabCard(card, event) {
    if (event.button !== 0 || !rules.value.canRearrange || lockHolder(card) || editingId.value === card.id) {
        return;
    }
    startDrag('card', card.id, cardPosition(card), event);
}

function grabCluster(cluster, event) {
    if (event.button !== 0 || !rules.value.canRearrange) {
        return;
    }
    startDrag('cluster', cluster.id, clusterPosition(cluster), event);
}

function onPointerMove(event) {
    if (canvas.value) {
        whisperCursor(canvasPoint(event));
    }

    const current = drag.value;
    if (!current) {
        return;
    }

    if (!current.active) {
        if (Math.hypot(event.clientX - current.startX, event.clientY - current.startY) < DRAG_THRESHOLD) {
            return;
        }
        current.active = true;
        if (current.kind === 'card') {
            current.lock = http.post(`/cards/${current.id}/lock`).catch((error) => {
                abortDrag(current, error.message);
                throw error;
            });
        }
    }

    const width = current.kind === 'card' ? CARD_WIDTH : CLUSTER_WIDTH;
    const point = canvasPoint(event);
    current.left = clamp(point.x - current.offsetX, 0, canvasWidth.value - width);
    current.top = clamp(point.y - current.offsetY, BODY_TOP, BODY_TOP + MAX_COORDINATE);
    whisperDrag({ kind: current.kind, id: current.id, left: current.left, top: current.top, by: me.value.id });
}

function abortDrag(aborted, message) {
    if (drag.value === aborted) {
        drag.value = null;
    }
    channel?.whisper('drop', { kind: aborted.kind, id: aborted.id });
    flash(message);
}

async function onPointerUp() {
    const current = drag.value;
    if (!current) {
        return;
    }
    const target = dropTarget.value;
    drag.value = null;
    if (!current.active) {
        return;
    }
    channel?.whisper('drop', { kind: current.kind, id: current.id });

    if (current.kind === 'cluster') {
        dropCluster(current);
    } else {
        await dropCard(current, target);
    }
}

function dropCluster(current) {
    const cluster = clusters.value.find((candidate) => candidate.id === current.id);
    if (!cluster) {
        return;
    }
    const placement = placementAt(current.left, current.top, CLUSTER_WIDTH);
    Object.assign(cluster, placement);
    cardsOf(cluster).forEach((card) => (card.zone_id = placement.zone_id));
    boardAction('patch', `/clusters/${cluster.id}`, placement, (message) => {
        flash(message);
        reloadBoard();
    });
}

async function dropCard(current, target) {
    const card = cards.value.find((candidate) => candidate.id === current.id);
    if (!card) {
        return;
    }

    const previous = { zone_id: card.zone_id, x: card.x, y: card.y, cluster_id: card.cluster_id };

    try {
        if (target?.kind === 'cluster') {
            const cluster = clusters.value.find((candidate) => candidate.id === target.id);
            Object.assign(card, { cluster_id: cluster.id, zone_id: cluster.zone_id });
            await current.lock;
            await http.put(`/cards/${card.id}/position`, { cluster_id: cluster.id });
        } else if (target?.kind === 'card') {
            const targetCard = cards.value.find((candidate) => candidate.id === target.id);
            Object.assign(card, { zone_id: targetCard.zone_id, x: targetCard.x, y: targetCard.y + 24 });
            await current.lock;
            const failure = await boardAction('post', `/boards/${props.board.id}/clusters`, { card_id: card.id, target_card_id: targetCard.id });
            if (failure) {
                throw new Error(failure);
            }
        } else {
            const placement = placementAt(current.left, current.top);
            Object.assign(card, placement, { cluster_id: null });
            await current.lock;
            const saved = await http.put(`/cards/${card.id}/position`, placement);
            upsertCard(saved);
        }
    } catch (error) {
        Object.assign(card, previous);
        flash(error.message);
    }
}

/* -------------------------------------------------------------- clusters */

function renameCluster(cluster, title) {
    cluster.title = title;
    boardAction('patch', `/clusters/${cluster.id}`, { title }, flash);
}

function ungroup(cluster) {
    boardAction('delete', `/clusters/${cluster.id}`, {}, flash);
}

/* ---------------------------------------------------------------- voting */

const votesUsed = computed(() => [...Object.values(myVotes.value.cards), ...Object.values(myVotes.value.clusters)].reduce((sum, count) => sum + count, 0));
const votesLeft = computed(() => props.board.votes_per_participant - votesUsed.value);

/** For the facilitator: which of the people present have spent all their votes. */
const votingProgress = computed(() => {
    const usedBy = { ...votesUsedBy.value, [me.value.id]: votesUsed.value };
    const done = members.value.filter((member) => (usedBy[member.id] ?? 0) >= props.board.votes_per_participant);
    const pending = members.value.filter((member) => !done.includes(member));
    return { done: done.length, total: members.value.length, pending, allDone: members.value.length > 0 && pending.length === 0 };
});

watch(
    () => rules.value.canVote && isFacilitator.value && votingProgress.value.allDone,
    (everyoneVoted, before) => {
        if (everyoneVoted && before === false) {
            flash('Wszyscy obecni oddali już wszystkie głosy. Możesz przejść do dyskusji.');
            if (!isMuted()) {
                playChime();
            }
        }
    },
);

/** A cluster, or a card that is not in a cluster, is what votes are given to. */
function isVotable(card) {
    return !card.cluster_id && !card.is_face_down;
}

function myVotesFor(kind, id) {
    return myVotes.value[kind === 'cluster' ? 'clusters' : 'cards'][id] ?? 0;
}

function totalVotesFor(kind, id) {
    const totals = props.board.vote_totals;
    return totals ? (totals[kind === 'cluster' ? 'clusters' : 'cards'][id] ?? 0) : null;
}

async function vote(kind, id, adding) {
    const target = kind === 'cluster' ? { cluster_id: id } : { card_id: id };
    try {
        const response = adding ? await http.post(`/boards/${props.board.id}/votes`, target) : await http.delete(`/boards/${props.board.id}/votes?${new URLSearchParams(target)}`);
        myVotes.value = response.my_votes;
    } catch (error) {
        flash(error.message);
    }
}

/* ------------------------------------------------------------ discussion */

const showDiscussionPanel = computed(() => rules.value.revealsVoteTotals);

/** The topic last clicked on the board, to be shown in the discussion panel; `at` makes a repeated click count again. */
const selectedTopic = ref(null);

/** A click anywhere on the board but a card or cluster lets go of the selected topic. */
function deselectOnEmptyClick(event) {
    if (!event.target.closest('[data-board-item]')) {
        selectedTopic.value = null;
    }
}

function deselectOnEscape(event) {
    if (event.key === 'Escape' && selectedTopic.value && !event.target.closest('input, textarea, [contenteditable]')) {
        selectedTopic.value = null;
    }
}

function isSelectedOnBoard(kind, id) {
    return selectedTopic.value?.type === kind && selectedTopic.value?.id === id;
}

function selectTopicOnBoard(kind, id) {
    if (showDiscussionPanel.value) {
        selectedTopic.value = { type: kind, id, at: Date.now() };
    }
}
const scroller = ref(null);

function isDiscussed(kind, id) {
    return props.board.discussed?.type === kind && props.board.discussed?.id === id;
}

/** How a topic ended in the discussion ('concluded', 'deferred' or 'open'), or null before the discussion. */
/** Action items pinned to a topic (a cluster, or a card that is not in a cluster). */
function actionItemsFor(kind, id) {
    return (props.board.action_items ?? []).filter((item) => (kind === 'cluster' ? item.cluster_id === id : !item.cluster_id && item.card_id === id));
}

function topicStatus(kind, id) {
    const topic = props.board.ranked_topics?.find((candidate) => candidate.type === kind && candidate.id === id);
    if (!topic) {
        return null;
    }
    return topic.concluded ? 'concluded' : topic.deferred ? 'deferred' : 'open';
}

/** A topic clicked in the discussion panel: marked and brought into view on the board. */
function selectTopicInPanel(topic) {
    selectedTopic.value = { type: topic.type, id: topic.id, at: Date.now() };
    focusTopic(topic);
}

/** Scrolls the canvas so a topic (cluster or free card) is in view. */
function focusTopic(topic) {
    const subject = topic.type === 'cluster' ? clusters.value.find((cluster) => cluster.id === topic.id) : cards.value.find((card) => card.id === topic.id);
    if (!subject || !scroller.value) {
        return;
    }
    const position = topic.type === 'cluster' ? clusterPosition(subject) : cardPosition(subject);
    scroller.value.scrollTo({
        left: Math.max(0, position.left - scroller.value.clientWidth / 2 + CLUSTER_WIDTH / 2),
        top: Math.max(0, position.top - 120),
        behavior: 'smooth',
    });
}

watch(
    () => (props.board.discussed ? `${props.board.discussed.type}:${props.board.discussed.id}` : null),
    (key) => key && focusTopic(props.board.discussed),
);

/* ------------------------------------------------------- create and edit */

function startDraftAt(event) {
    if (!rules.value.canCreateCards || event.target !== event.currentTarget) {
        return;
    }
    const point = canvasPoint(event);
    draft.value = placementAt(point.x - CARD_WIDTH / 2, point.y - 24);
}

/** Finds the first spot in a zone (two columns, top to bottom) not covered by a card or cluster. */
function startDraftInZone(zone) {
    const obstacles = [
        ...cards.value.filter((card) => card.zone_id === zone.id && !card.cluster_id).map((card) => ({ x: card.x, y: card.y, width: CARD_WIDTH, height: cardHeightOf(card) })),
        ...clusters.value
            .filter((cluster) => cluster.zone_id === zone.id)
            .map((cluster) => ({ x: cluster.x, y: cluster.y, width: CLUSTER_WIDTH, height: clusterHeight(cardsOf(cluster)) })),
    ];
    const columns = [16, ZONE_WIDTH - CARD_WIDTH - 16];

    const spacing = 16;
    for (let y = spacing; y < MAX_COORDINATE; y += 4) {
        for (const x of columns) {
            const overlaps = obstacles.some(
                (obstacle) =>
                    x < obstacle.x + obstacle.width && x + CARD_WIDTH > obstacle.x && y < obstacle.y + obstacle.height + spacing && y + CARD_HEIGHT + spacing > obstacle.y,
            );
            if (!overlaps) {
                // The server picks the final spot (others may be adding cards at the same moment).
                draft.value = { zone_id: zone.id, x, y, autoPlaced: true };
                return;
            }
        }
    }
}

async function saveDraft(text) {
    const { autoPlaced, ...placement } = draft.value;
    draft.value = null;
    const position = autoPlaced ? { zone_id: placement.zone_id } : placement;
    try {
        upsertCard(await http.post(`/boards/${props.board.id}/cards`, { ...position, text }));
    } catch (error) {
        flash(error.message);
    }
}

async function saveEdit(card, text) {
    editingId.value = null;
    const previous = card.text;
    card.text = text;
    try {
        upsertCard(await http.patch(`/cards/${card.id}`, { text }));
    } catch (error) {
        card.text = previous;
        flash(error.message);
    }
}

async function deleteCard(card) {
    if (!confirm('Usunąć tę karteczkę?')) {
        return;
    }
    try {
        await http.delete(`/cards/${card.id}`);
        removeCard(card.id);
    } catch (error) {
        flash(error.message);
    }
}

const draftCard = { id: 'draft', text: '', is_mine: true, is_face_down: false };
</script>

<template>
    <div class="flex h-screen flex-col overflow-hidden bg-dots">
        <Head :title="board.name" />

        <AppHeader>
            <span class="text-slate-300">/</span>
            <input
                v-if="nameDraft !== null"
                ref="nameInput"
                v-model="nameDraft"
                maxlength="120"
                aria-label="Nazwa tablicy"
                class="min-w-0 rounded-md border border-indigo-400 px-2 py-0.5 font-medium text-slate-900 outline-none focus:ring-2 focus:ring-indigo-200"
                @keydown.enter.prevent="finishRenaming(true)"
                @keydown.esc="finishRenaming(false)"
                @blur="finishRenaming(true)"
            />
            <h1 v-else-if="!isFacilitator" class="truncate font-medium text-slate-900">{{ board.name }}</h1>
            <h1 v-else class="min-w-0">
                <button
                    type="button"
                    class="group/name flex max-w-full items-center gap-1.5 rounded-md px-1 font-medium text-slate-900 hover:bg-slate-100"
                    title="Zmień nazwę tablicy"
                    @click="startRenaming"
                >
                    <span class="truncate">{{ board.name }}</span>
                    <span class="text-sm text-slate-400 opacity-0 group-hover/name:opacity-100" aria-hidden="true">✎</span>
                </button>
            </h1>
            <span v-if="isFacilitator" class="relative shrink-0">
                <button
                    type="button"
                    :class="[
                        'rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap transition',
                        board.upcoming ? 'bg-amber-100 text-amber-800 hover:bg-amber-200' : 'bg-slate-100 text-slate-600 hover:bg-slate-200',
                    ]"
                    title="Zmień dzień retro"
                    @click="pickScheduledFor"
                >
                    📅 {{ scheduledForLabel }}
                </button>
                <input
                    ref="scheduledForInput"
                    type="date"
                    :value="board.scheduled_for"
                    aria-label="Dzień retro"
                    class="pointer-events-none absolute inset-0 opacity-0"
                    tabindex="-1"
                    @change="setScheduledFor"
                />
            </span>
            <span
                v-else-if="board.scheduled_for"
                :class="[
                    'shrink-0 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap',
                    board.upcoming ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600',
                ]"
                :title="board.upcoming ? 'Retro jeszcze się nie odbyło — dopisuj karteczki do tego dnia' : 'Dzień retro'"
            >
                📅 {{ scheduledForLabel }}
            </span>
            <span class="hidden truncate text-sm text-slate-500 lg:inline">— {{ phase.hint }}</span>
            <template #right>
                <Link
                    v-if="board.phase === 'writing'"
                    :href="`/boards/${board.id}/quick`"
                    class="hidden rounded-md px-2 py-1 text-sm text-indigo-600 hover:bg-indigo-50 sm:block"
                    title="Prosty widok do zapisywania myśli w trakcie sprintu, z listą twoich karteczek"
                >
                    ✎ Moje karteczki
                </Link>
                <PresenceAvatars :members="members" :me-id="me.id" :facilitator-id="board.facilitator?.id ?? null" />
            </template>
        </AppHeader>
        <BoardToolbar :board="board" :members="members" :me="me" :is-facilitator="isFacilitator" @flash="flash">
            <div v-if="rules.canVote" class="flex items-center gap-2 rounded-full bg-indigo-50 px-3 py-1 text-sm text-indigo-900">
                Twoje głosy:
                <span class="flex gap-0.5">
                    <span
                        v-for="index in board.votes_per_participant"
                        :key="index"
                        :class="['size-2.5 rounded-full', index <= votesUsed ? 'bg-indigo-600' : 'bg-indigo-200']"
                    />
                </span>
                <strong>zostało {{ votesLeft }}</strong>
            </div>
            <div
                v-if="rules.canVote && isFacilitator"
                :class="[
                    'flex items-center gap-1.5 rounded-full px-3 py-1 text-sm font-medium',
                    votingProgress.allDone ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700',
                ]"
                :title="votingProgress.pending.length ? `Jeszcze głosują: ${votingProgress.pending.map((member) => member.name).join(', ')}` : 'Wszyscy obecni skończyli głosować'"
            >
                <template v-if="votingProgress.allDone">✓ Wszyscy zagłosowali</template>
                <template v-else>Skończyło: {{ votingProgress.done }}/{{ votingProgress.total }}</template>
            </div>
        </BoardToolbar>

        <div v-if="rules.isReadOnly" class="shrink-0 bg-slate-800 px-4 py-1.5 text-center text-sm text-slate-100">
            Retro zakończone, tablica jest tylko do odczytu.
        </div>

        <div class="flex min-h-0 flex-1">
        <div ref="scroller" class="relative isolate flex-1 overflow-auto" @click="deselectOnEmptyClick">
            <div ref="canvas" class="relative" :style="{ width: `${canvasWidth}px`, height: `${canvasHeight}px` }">
                <section
                    v-for="(zone, index) in zones"
                    :key="zone.id"
                    :class="['absolute rounded-2xl border-2', zoneColor(zone.color).zone]"
                    :style="{ left: `${zoneLeft(index)}px`, top: `${CANVAS_PADDING}px`, width: `${ZONE_WIDTH}px`, height: `${ZONE_HEADER_HEIGHT + zoneHeight}px` }"
                >
                    <div :style="{ height: `${ZONE_HEADER_HEIGHT}px` }">
                        <ZoneHeader
                            :zone="zone"
                            :editable="canEditZones"
                            :can-add-cards="rules.canCreateCards"
                            @add-card="startDraftInZone(zone)"
                            @update="updateZone(zone, $event)"
                            @delete="deleteZone(zone)"
                        />
                    </div>
                    <div
                        class="absolute inset-x-0 bottom-0"
                        :style="{ top: `${ZONE_HEADER_HEIGHT}px` }"
                        :title="rules.canCreateCards ? 'Kliknij dwukrotnie, aby dodać karteczkę' : ''"
                        @dblclick="startDraftAt"
                    />
                </section>

                <button
                    v-if="canEditZones"
                    type="button"
                    class="absolute grid place-items-center rounded-2xl border-2 border-dashed border-slate-300 text-slate-500 hover:border-indigo-400 hover:text-indigo-600"
                    :style="{ left: `${zoneLeft(zones.length)}px`, top: `${CANVAS_PADDING}px`, width: '160px', height: '120px' }"
                    @click="addZone"
                >
                    + Strefa
                </button>

                <ClusterFrame
                    v-for="cluster in clusters"
                    :key="`cluster-${cluster.id}`"
                    :cluster="cluster"
                    :colors="zoneColor(zones[zoneIndex(cluster.zone_id)]?.color)"
                    :left="clusterPosition(cluster).left"
                    :top="clusterPosition(cluster).top"
                    :width="CLUSTER_WIDTH"
                    :height="clusterHeight(cardsOf(cluster))"
                    :title-height="CLUSTER_TITLE_HEIGHT"
                    :editable="rules.canCluster"
                    :draggable="rules.canRearrange"
                    :lifted="isBeingDragged('cluster', cluster.id)"
                    :highlighted="dropTarget?.kind === 'cluster' && dropTarget.id === cluster.id"
                    :selected="isSelectedOnBoard('cluster', cluster.id)"
                    data-board-item
                    :emphasized="isDiscussed('cluster', cluster.id)"
                    :class="showDiscussionPanel ? 'cursor-pointer' : ''"
                    @click="selectTopicOnBoard('cluster', cluster.id)"
                    @grab="grabCluster(cluster, $event)"
                    @rename="renameCluster(cluster, $event)"
                    @ungroup="ungroup(cluster)"
                >
                    <template #actions>
                        <ActionItemBadge v-if="actionItemsFor('cluster', cluster.id).length" :items="actionItemsFor('cluster', cluster.id)" />
                        <TopicStatusIcon v-if="topicStatus('cluster', cluster.id)" :status="topicStatus('cluster', cluster.id)" :closed="board.phase === 'closed'" />
                        <VoteControl
                            :mine="myVotesFor('cluster', cluster.id)"
                            :total="totalVotesFor('cluster', cluster.id)"
                            :can-vote="rules.canVote"
                            :can-add-more="votesLeft > 0"
                            @add="vote('cluster', cluster.id, true)"
                            @remove="vote('cluster', cluster.id, false)"
                        />
                    </template>
                </ClusterFrame>

                <StickyCard
                    v-for="card in cards"
                    :key="card.id"
                    :card="card"
                    :height="cardHeightOf(card)"
                    :colors="cardColors(card)"
                    :left="cardPosition(card).left"
                    :top="cardPosition(card).top"
                    :editing="editingId === card.id"
                    :lifted="isBeingDragged('card', card.id) || isBeingDragged('cluster', card.cluster_id)"
                    :draggable="rules.canRearrange && !lockHolder(card)"
                    :can-edit="canEdit(card)"
                    :locked-by-name="lockHolder(card) ? memberName(lockHolder(card)) : null"
                    :highlighted="dropTarget?.kind === 'card' && dropTarget.id === card.id"
                    :selected="!card.cluster_id && isSelectedOnBoard('card', card.id)"
                    data-board-item
                    :emphasized="isDiscussed('card', card.id)"
                    :class="showDiscussionPanel && !card.is_face_down ? 'cursor-pointer' : ''"
                    @click="!card.is_face_down && selectTopicOnBoard(card.cluster_id ? 'cluster' : 'card', card.cluster_id ?? card.id)"
                    @grab="grabCard(card, $event)"
                    @edit="editingId = card.id"
                    @save="saveEdit(card, $event)"
                    @cancel="editingId = null"
                    @delete="deleteCard(card)"
                >
                    <template v-if="isVotable(card) && (rules.canVote || board.vote_totals || actionItemsFor('card', card.id).length)" #footer>
                        <div class="flex items-center justify-end gap-1.5">
                            <TopicStatusIcon v-if="topicStatus('card', card.id)" :status="topicStatus('card', card.id)" :closed="board.phase === 'closed'" />
                            <ActionItemBadge v-if="actionItemsFor('card', card.id).length" :items="actionItemsFor('card', card.id)" />
                            <span class="flex-1" />
                            <VoteControl
                                :mine="myVotesFor('card', card.id)"
                                :total="totalVotesFor('card', card.id)"
                                :can-vote="rules.canVote"
                                :can-add-more="votesLeft > 0"
                                @add="vote('card', card.id, true)"
                                @remove="vote('card', card.id, false)"
                            />
                        </div>
                    </template>
                </StickyCard>

                <StickyCard
                    v-if="draft"
                    :card="draftCard"
                    :colors="zoneColor(zones[zoneIndex(draft.zone_id)]?.color)"
                    :left="zoneLeft(zoneIndex(draft.zone_id)) + draft.x"
                    :top="BODY_TOP + draft.y"
                    editing
                    lifted
                    @save="saveDraft"
                    @cancel="draft = null"
                />

                <div
                    v-for="(cursor, participantId) in cursors"
                    v-show="members.some((member) => member.id === Number(participantId))"
                    :key="`cursor-${participantId}`"
                    class="pointer-events-none absolute top-0 left-0 z-40 transition-transform duration-75 ease-linear"
                    :style="{ transform: `translate(${cursor.x}px, ${cursor.y}px)` }"
                >
                    <svg width="18" height="18" viewBox="0 0 18 18" class="drop-shadow">
                        <path d="M1 1l6.5 15 2.2-6.3L16 7.5z" :fill="cursorColor(Number(participantId))" stroke="white" stroke-width="1.2" />
                    </svg>
                    <span
                        class="ml-3 block max-w-40 truncate rounded-full px-2 py-0.5 text-[11px] font-medium whitespace-nowrap text-white"
                        :style="{ backgroundColor: cursorColor(Number(participantId)) }"
                    >
                        {{ memberName(Number(participantId)) }}
                    </span>
                </div>
            </div>
        </div>

        <DiscussionPanel
            v-if="showDiscussionPanel"
            :board="board"
            :is-facilitator="isFacilitator"
            :can-manage-action-items="rules.canManageActionItems"
            :selected-topic="selectedTopic"
            @flash="flash"
            @focus-topic="selectTopicInPanel"
        />
        </div>

        <Transition
            enter-from-class="translate-y-4 opacity-0"
            leave-to-class="translate-y-4 opacity-0"
            enter-active-class="transition"
            leave-active-class="transition"
        >
            <div
                v-if="notice"
                class="fixed bottom-6 left-1/2 z-50 -translate-x-1/2 rounded-lg bg-slate-900 px-4 py-2 text-sm text-white shadow-lg"
            >
                {{ notice }}
            </div>
        </Transition>
    </div>
</template>
