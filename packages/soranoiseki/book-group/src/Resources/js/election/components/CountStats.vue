<script setup lang="ts">
import { computed } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';

// Ballots, counted votes, expected votes (ballots × names per ballot) and the difference,
// i.e. names left empty on the ballots. Same check as the old Excel sheet.
const store = useElectionStore();
const { ballots, totalVotes, expectedVotes } = storeToRefs(store);

const stats = computed(() => {
    const diff = expectedVotes.value - totalVotes.value;
    return [
        { label: '选票张数', value: ballots.value, tone: '' },
        { label: '已计票数', value: totalVotes.value, tone: 'text-primary-800 dark:text-primary-300' },
        { label: '应计票数', value: expectedVotes.value, tone: '' },
        {
            label: diff < 0 ? '多出票数' : '空票/差额',
            value: Math.abs(diff),
            tone: diff < 0 ? 'text-red-600' : '',
        },
    ];
});
</script>

<template>
    <dl class="grid grid-cols-4 gap-2 xl:grid-cols-2">
        <div v-for="s in stats" :key="s.label" class="rounded-xl bg-white dark:bg-gray-800 shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 py-2.5 text-center">
            <dd class="text-xl sm:text-2xl font-bold tabular-nums text-main dark:text-gray-100" :class="s.tone">{{ s.value }}</dd>
            <dt class="text-xs text-gray-500">{{ s.label }}</dt>
        </div>
    </dl>
</template>
