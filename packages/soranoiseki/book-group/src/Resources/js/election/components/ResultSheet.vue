<script setup lang="ts">
import { computed } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';
import { buildRanking } from '../ranking';
import BottomSheet from '../../shared/ui/BottomSheet.vue';
import RankingPanel from './RankingPanel.vue';

// Read-only view of a saved result.
const store = useElectionStore();
const { openResult } = storeToRefs(store);

const ranking = computed(() => {
    const r = openResult.value;
    return r ? buildRanking(r.candidates, r.candidates.map((c) => c.votes), r.votesPerBallot) : [];
});

const stats = computed(() => {
    const r = openResult.value;
    if (!r) return [];
    const expected = r.ballots * r.votesPerBallot;
    return [
        { label: '选票张数', value: r.ballots },
        { label: '总票数', value: r.totalVotes },
        { label: '应计票数', value: expected },
        { label: expected < r.totalVotes ? '多出票数' : '空票/差额', value: Math.abs(expected - r.totalVotes) },
    ];
});

const savedAt = computed(() => openResult.value?.createdAt
    ? new Date(openResult.value.createdAt).toLocaleString('zh-CN', { dateStyle: 'medium', timeStyle: 'short' }) : '');
</script>

<template>
    <BottomSheet :open="!!openResult" :title="openResult?.title" wide @close="openResult = null">
        <div v-if="openResult" class="space-y-4">
            <p class="text-sm text-gray-500">
                {{ openResult.heldOn }}
                <template v-if="openResult.namelistTitle"> · 名单：{{ openResult.namelistTitle }}</template>
                · 每张选 {{ openResult.votesPerBallot }} 人
                <br />
                <span class="inline-flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" /></svg>
                    只读 · {{ openResult.createdBy ?? '未知' }} 于 {{ savedAt }} 保存
                </span>
            </p>
            <dl class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-center">
                <div v-for="s in stats" :key="s.label" class="rounded-xl bg-gray-50 dark:bg-gray-900 py-2">
                    <dd class="text-xl font-bold tabular-nums">{{ s.value }}</dd>
                    <dt class="text-xs text-gray-500">{{ s.label }}</dt>
                </div>
            </dl>
            <div>
                <h3 class="mb-2 text-sm font-semibold text-gray-500">排名 · 前 {{ openResult.votesPerBallot }} 名当选</h3>
                <RankingPanel :rows="ranking" />
            </div>
        </div>
    </BottomSheet>
</template>
