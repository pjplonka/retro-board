/** Geometry of the board canvas, in pixels. Card x/y are relative to their zone's body. Card and cluster sizes must match App\Models\Card and App\Models\Cluster. */
export const ZONE_WIDTH = 440;
export const ZONE_GAP = 24;
export const CANVAS_PADDING = 24;
export const ZONE_HEADER_HEIGHT = 88;
export const CARD_WIDTH = 180;
/** Smallest card; also the size of a new, empty card. */
export const CARD_HEIGHT = 120;
export const CARD_MAX_HEIGHT = 200;
export const MIN_ZONE_HEIGHT = 720;
export const CLUSTER_PADDING = 12;
export const CLUSTER_TITLE_HEIGHT = 40;
export const CLUSTER_CARD_GAP = 10;
export const CLUSTER_WIDTH = CARD_WIDTH + 2 * CLUSTER_PADDING;

const CARD_CHARS_PER_LINE = 19;
const CARD_LINE_HEIGHT = 19.25;
/** Padding plus room for the footer (vote control) below the text. */
const CARD_CHROME_HEIGHT = 52;

/**
 * A card grows with its text from CARD_HEIGHT up to CARD_MAX_HEIGHT; longer texts are cut off
 * and expanded on demand. Must match App\Models\Card::heightFor().
 */
export function cardHeight(text) {
    const lines = (text ?? '')
        .split(/\r\n|\r|\n/)
        .reduce((sum, paragraph) => sum + Math.max(1, Math.ceil([...paragraph].length / CARD_CHARS_PER_LINE)), 0);
    return Math.min(CARD_MAX_HEIGHT, Math.max(CARD_HEIGHT, Math.ceil(CARD_CHROME_HEIGHT + lines * CARD_LINE_HEIGHT)));
}

/** Height of a card on the board; face-down cards come with their height from the server. */
export function cardHeightOf(card) {
    return card.text != null ? cardHeight(card.text) : (card.height ?? CARD_HEIGHT);
}

/** Height of a cluster stacking the given cards. Must match App\Models\Cluster::heightFor(). */
export function clusterHeight(cards) {
    const stacked = cards.reduce((sum, card) => sum + cardHeightOf(card) + CLUSTER_CARD_GAP, 0);
    return CLUSTER_TITLE_HEIGHT + stacked - (cards.length ? CLUSTER_CARD_GAP : 0) + CLUSTER_PADDING;
}

export function contains(rect, point) {
    return point.x >= rect.left && point.x <= rect.left + rect.width && point.y >= rect.top && point.y <= rect.top + rect.height;
}
export const MAX_COORDINATE = 4000;

export const PHASES = [
    { value: 'writing', label: 'Pisanie', hint: 'Każdy pisze swoje karteczki. Cudze są zakryte.' },
    { value: 'grouping', label: 'Grupowanie', hint: 'Karteczki są odkryte. Przesuwajcie je i łączcie w klastry.' },
    { value: 'voting', label: 'Głosowanie', hint: 'Rozdaj swoje głosy na najważniejsze tematy.' },
    { value: 'discussion', label: 'Dyskusja', hint: 'Omawiamy tematy od najwyżej ocenionych i spisujemy akcje.' },
    { value: 'closed', label: 'Zamknięta', hint: 'Retro zakończone. Tablica jest tylko do odczytu.' },
];

export function phaseInfo(value) {
    return PHASES.find((phase) => phase.value === value) ?? PHASES[0];
}

/** What a phase allows; mirrors App\Enums\Phase on the server. */
export function phaseRules(phase) {
    return {
        hidesOthersCards: phase === 'writing',
        canCreateCards: phase === 'writing' || phase === 'grouping',
        canRearrange: phase === 'writing' || phase === 'grouping',
        canCluster: phase === 'grouping',
        canEditZones: phase === 'writing',
        canVote: phase === 'voting',
        revealsVoteTotals: phase === 'discussion' || phase === 'closed',
        canManageActionItems: phase === 'discussion',
        isReadOnly: phase === 'closed',
    };
}

/** Full class strings (kept literal so Tailwind can see them). */
export const ZONE_COLORS = {
    green: { zone: 'bg-emerald-50/70 border-emerald-200', title: 'text-emerald-900', dot: 'bg-emerald-400', card: 'bg-emerald-200', cardBorder: 'border-emerald-300', fade: 'from-emerald-200' },
    pink: { zone: 'bg-rose-50/70 border-rose-200', title: 'text-rose-900', dot: 'bg-rose-400', card: 'bg-rose-200', cardBorder: 'border-rose-300', fade: 'from-rose-200' },
    blue: { zone: 'bg-sky-50/70 border-sky-200', title: 'text-sky-900', dot: 'bg-sky-400', card: 'bg-sky-200', cardBorder: 'border-sky-300', fade: 'from-sky-200' },
    yellow: { zone: 'bg-amber-50/70 border-amber-200', title: 'text-amber-900', dot: 'bg-amber-400', card: 'bg-amber-200', cardBorder: 'border-amber-300', fade: 'from-amber-200' },
    purple: { zone: 'bg-violet-50/70 border-violet-200', title: 'text-violet-900', dot: 'bg-violet-400', card: 'bg-violet-200', cardBorder: 'border-violet-300', fade: 'from-violet-200' },
    orange: { zone: 'bg-orange-50/70 border-orange-200', title: 'text-orange-900', dot: 'bg-orange-400', card: 'bg-orange-200', cardBorder: 'border-orange-300', fade: 'from-orange-200' },
};

export function zoneColor(color) {
    return ZONE_COLORS[color] ?? ZONE_COLORS.yellow;
}

const AVATAR_COLORS = ['bg-indigo-500', 'bg-emerald-500', 'bg-rose-500', 'bg-amber-500', 'bg-sky-500', 'bg-violet-500', 'bg-teal-500', 'bg-fuchsia-500'];
const CURSOR_COLORS = ['#6366f1', '#10b981', '#f43f5e', '#f59e0b', '#0ea5e9', '#8b5cf6', '#14b8a6', '#d946ef'];

export function avatarColor(participantId) {
    return AVATAR_COLORS[participantId % AVATAR_COLORS.length];
}

export function cursorColor(participantId) {
    return CURSOR_COLORS[participantId % CURSOR_COLORS.length];
}

export function initials(name) {
    return (name || '?')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join('');
}

export function zoneLeft(index) {
    return CANVAS_PADDING + index * (ZONE_WIDTH + ZONE_GAP);
}

export function clamp(value, min, max) {
    return Math.min(Math.max(value, min), max);
}

/** Calls fn at most once per `wait` ms, always delivering the latest arguments. */
export function throttle(fn, wait) {
    let last = 0;
    let timer = null;
    let pendingArgs = null;

    return (...args) => {
        const now = Date.now();
        const remaining = wait - (now - last);
        pendingArgs = args;

        if (remaining <= 0) {
            clearTimeout(timer);
            timer = null;
            last = now;
            fn(...pendingArgs);
        } else if (!timer) {
            timer = setTimeout(() => {
                last = Date.now();
                timer = null;
                fn(...pendingArgs);
            }, remaining);
        }
    };
}
