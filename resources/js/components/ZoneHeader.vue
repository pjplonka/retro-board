<script setup>
import { nextTick, ref } from 'vue';
import { ZONE_COLORS, zoneColor } from '../lib/board';

const props = defineProps({
    zone: { type: Object, required: true },
    editable: Boolean,
    canAddCards: Boolean,
});

const emit = defineEmits(['add-card', 'update', 'delete']);

/** Which text field is being edited: 'name', 'description' or null. */
const editing = ref(null);
const draft = ref('');
const nameInput = ref(null);
const descriptionInput = ref(null);
const paletteOpen = ref(false);

async function startEditing(field) {
    if (!props.editable) {
        return;
    }
    draft.value = props.zone[field] ?? '';
    editing.value = field;
    await nextTick();
    (field === 'name' ? nameInput : descriptionInput).value?.select();
}

function finishEditing(save) {
    const field = editing.value;
    if (!field) {
        return;
    }
    editing.value = null;
    const value = draft.value.trim();
    const allowed = field === 'description' || value !== '';
    if (save && allowed && value !== (props.zone[field] ?? '')) {
        emit('update', { [field]: value });
    }
}

function pickColor(color) {
    paletteOpen.value = false;
    emit('update', { color });
}
</script>

<template>
    <header class="flex h-full flex-col justify-center gap-1 px-4">
        <div class="flex items-center gap-2">
            <div class="relative">
                <button
                    type="button"
                    :class="['block size-3 rounded-full', zoneColor(zone.color).dot, editable ? 'cursor-pointer ring-offset-2 hover:ring-2 hover:ring-slate-300' : 'cursor-default']"
                    :disabled="!editable"
                    title="Zmień kolor"
                    @click="paletteOpen = !paletteOpen"
                />
                <div v-if="paletteOpen" class="absolute top-5 left-0 z-50 flex gap-1.5 rounded-lg border border-slate-200 bg-white p-2 shadow-lg">
                    <button
                        v-for="(classes, color) in ZONE_COLORS"
                        :key="color"
                        type="button"
                        :class="['size-5 rounded-full', classes.dot, color === zone.color ? 'ring-2 ring-slate-700 ring-offset-1' : '']"
                        :title="color"
                        @click="pickColor(color)"
                    />
                </div>
            </div>

            <input
                v-if="editing === 'name'"
                ref="nameInput"
                v-model="draft"
                maxlength="60"
                class="min-w-0 flex-1 rounded border border-slate-300 bg-white px-1.5 py-0.5 font-semibold text-slate-900 outline-none focus:border-indigo-500"
                @keydown.enter="finishEditing(true)"
                @keydown.escape="finishEditing(false)"
                @blur="finishEditing(true)"
            />
            <h2
                v-else
                :class="['flex-1 truncate font-semibold', zoneColor(zone.color).title, editable ? '-mx-1 cursor-text rounded px-1 hover:bg-white/70' : '']"
                :title="editable ? 'Kliknij, aby zmienić nazwę' : zone.name"
                @click="startEditing('name')"
            >
                {{ zone.name }}
            </h2>

            <button
                v-if="canAddCards"
                type="button"
                class="shrink-0 rounded-md px-2 py-1 text-sm font-medium text-slate-600 hover:bg-white/80 hover:text-slate-900"
                @click="emit('add-card')"
            >
                + Dodaj karteczkę
            </button>
            <button
                v-if="editable"
                type="button"
                class="rounded-md px-1.5 py-1 text-slate-400 hover:bg-white/80 hover:text-rose-600"
                title="Usuń strefę"
                @click="emit('delete')"
            >
                🗑
            </button>
        </div>

        <input
            v-if="editing === 'description'"
            ref="descriptionInput"
            v-model="draft"
            maxlength="200"
            placeholder="Co uczestnicy mają tu wrzucać?"
            class="ml-5 rounded border border-slate-300 bg-white px-1.5 py-0.5 text-sm text-slate-700 outline-none focus:border-indigo-500"
            @keydown.enter="finishEditing(true)"
            @keydown.escape="finishEditing(false)"
            @blur="finishEditing(true)"
        />
        <p
            v-else-if="zone.description || editable"
            :class="[
                'ml-5 line-clamp-2 text-sm leading-snug',
                zone.description ? 'text-slate-600' : 'text-slate-400 italic',
                editable ? '-mx-1 cursor-text rounded px-1 hover:bg-white/70' : '',
            ]"
            :title="editable ? 'Kliknij, aby zmienić opis' : zone.description"
            @click="startEditing('description')"
        >
            {{ zone.description || '+ Dodaj opis, co wrzucać do tej strefy' }}
        </p>
    </header>
</template>
