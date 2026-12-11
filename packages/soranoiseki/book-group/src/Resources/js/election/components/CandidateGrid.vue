<script setup lang="ts">
import { computed } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';
import type { RankRow } from '../types';

// The names in the order of the name list, row by row: three per row on wider screens
// (row 1 = names 1-3, row 2 = names 4-6, ...). A tap counts one vote.
defineProps<{ big?: boolean }>();
const emit = defineEmits<{ (e: 'pick', index: number): void }>();

const store = useElectionStore();
const { session, votes, ranking, recentCalls, currentBallot } = storeToRefs(store);

const rankByIndex = computed(() => {
    const map = new Map<number, RankRow>();
    for (const r of ranking.value) map.set(r.index, r);
    return map;
});
const currentIndex = computed(() => recentCalls.value[0]?.index ?? -1);
const previousIndex = computed(() => recentCalls.value[1]?.index ?? -1);
const lastPos = computed(() => recentCalls.value[0]?.pos ?? -1);

function cardClass(i: number): string {
    const r = rankByIndex.value.get(i);
    if (i === currentIndex.value) return 'ring-2 ring-primary-600 bg-primary-100 dark:bg-primary-900/40 shadow-md';
    if (i === previousIndex.value) return 'ring-2 ring-gray-400 bg-gray-50 dark:bg-gray-900 dark:ring-gray-500';
    if (r?.elected) return 'ring-1 ring-green-300 bg-green-50 dark:bg-green-950/30 dark:ring-green-900';
    return 'ring-1 ring-gray-200 bg-white dark:bg-gray-800 dark:ring-gray-700';
}
</script>

<template>
    <div v-if="session" class="grid content-start self-start grid-cols-2 gap-2 sm:gap-3 md:grid-cols-3">
        <button v-for="(c, i) in session.candidates" :key="i" type="button" @click="emit('pick', i)"
            class="group relative flex items-center justify-between gap-2 rounded-xl text-left transition active:scale-[0.97] outline-none focus-visible:ring-2 focus-visible:ring-primary-500 hover:shadow-md"
            :class="[cardClass(i), big ? 'px-4 py-3' : 'px-3 py-2 sm:px-4 sm:py-2.5']">
            <span class="min-w-0">
                <span class="flex items-center gap-1.5">
                    <span :class="big ? 'text-2xl' : 'text-lg sm:text-xl'" class="truncate font-semibold leading-tight text-main dark:text-gray-100">{{ c.name }}</span>
                </span>
                <span class="flex items-center gap-1.5 text-xs text-gray-500">
                    <span class="font-mono font-semibold">{{ c.code }}</span>
                </span>
            </span>
            <!-- Keyed by the last log position, so the number pops each time this name gets a vote -->
            <span :key="i === currentIndex ? lastPos : 'n'" :class="[big ? 'text-4xl' : 'text-2xl sm:text-3xl', i === currentIndex ? 'animate-[election-pop_.35s_ease-out] text-primary-800 dark:text-primary-300' : 'text-main dark:text-gray-100']"
                class="font-bold leading-none tabular-nums">{{ votes[i] }}</span>
        </button>
    </div>
</template>

<style>
@keyframes election-pop {
    0% { transform: scale(1.6); }
    100% { transform: scale(1); }
}
</style>
