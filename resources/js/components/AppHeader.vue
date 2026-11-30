<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { avatarColor, initials } from '../lib/board';

const page = usePage();

const menu = [
    { href: '/', label: 'Tablice', isActive: (url) => url === '/' || url.startsWith('/?') || url.startsWith('/boards') },
    { href: '/action-items', label: 'Ustalenia z retro', isActive: (url) => url.startsWith('/action-items') },
    { href: '/releases', label: 'Wdrożenia', isActive: (url) => url.startsWith('/releases') },
];
</script>

<template>
    <header class="flex h-14 shrink-0 items-center gap-4 border-b border-slate-200 bg-white px-4">
        <Link href="/" class="flex items-center gap-2 font-semibold text-slate-900">
            <span class="grid size-7 rotate-[-4deg] place-items-center rounded bg-amber-200 text-sm shadow-sm">✦</span>
            Retro Board
        </Link>
        <nav class="hidden items-center gap-1 sm:flex">
            <Link
                v-for="item in menu"
                :key="item.href"
                :href="item.href"
                :class="[
                    'rounded-md px-2 py-1 text-sm font-medium whitespace-nowrap',
                    item.isActive(page.url) ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                ]"
                :aria-current="item.isActive(page.url) ? 'page' : null"
            >
                {{ item.label }}
            </Link>
        </nav>
        <div class="flex min-w-0 flex-1 items-center gap-3">
            <slot />
        </div>
        <slot name="right" />
        <Link
            v-if="page.props.participant"
            href="/join"
            class="flex items-center gap-2 rounded-full py-1 pr-3 pl-1 text-sm text-slate-700 hover:bg-slate-100"
            title="Zmień nick"
        >
            <span :class="[avatarColor(page.props.participant.id), 'grid size-7 place-items-center rounded-full text-xs font-semibold text-white']">
                {{ initials(page.props.participant.name) }}
            </span>
            <span class="max-w-40 truncate">{{ page.props.participant.name }}</span>
        </Link>
    </header>
</template>
