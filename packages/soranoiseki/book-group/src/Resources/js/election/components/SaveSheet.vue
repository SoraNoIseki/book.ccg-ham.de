<script setup lang="ts">
import { ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';
import BottomSheet from '../../shared/ui/BottomSheet.vue';
import MessageList from '../../shared/ui/MessageList.vue';

const store = useElectionStore();
const { session, saveSheetOpen, ballots, totalVotes, expectedVotes, isBusy, errors } = storeToRefs(store);

function today(): string {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const title = ref('');
const heldOn = ref(today());

watch(saveSheetOpen, (open) => {
    if (!open) return;
    errors.value = [];
    heldOn.value = today();
    title.value = `${session.value?.namelistTitle ?? '选举'} 计票结果`;
});

function save(): void {
    store.saveResult(title.value, heldOn.value);
}
</script>

<template>
    <BottomSheet :open="saveSheetOpen" title="保存计票结果" @close="saveSheetOpen = false">
        <form class="space-y-4" @submit.prevent="save">
            <MessageList :errors="errors" />
            <label class="block">
                <span class="text-sm font-semibold">标题</span>
                <input v-model="title" required maxlength="255"
                    class="mt-1 w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600" />
            </label>
            <label class="block">
                <span class="text-sm font-semibold">日期</span>
                <input v-model="heldOn" type="date" required
                    class="mt-1 w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600" />
            </label>
            <dl class="grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-gray-50 dark:bg-gray-900 py-2"><dd class="text-xl font-bold tabular-nums">{{ ballots }}</dd><dt class="text-xs text-gray-500">选票张数</dt></div>
                <div class="rounded-xl bg-gray-50 dark:bg-gray-900 py-2"><dd class="text-xl font-bold tabular-nums">{{ totalVotes }}</dd><dt class="text-xs text-gray-500">已计票数</dt></div>
                <div class="rounded-xl bg-gray-50 dark:bg-gray-900 py-2"><dd class="text-xl font-bold tabular-nums">{{ expectedVotes }}</dd><dt class="text-xs text-gray-500">应计票数</dt></div>
            </dl>
            <p class="rounded-xl bg-amber-50 dark:bg-amber-950/40 p-3 text-sm text-amber-900 dark:text-amber-200">
                保存后结果只能查看，不能再修改。本次计票会随之结束。
            </p>
            <button type="submit" :disabled="isBusy"
                class="w-full rounded-xl bg-primary-700 hover:bg-primary-800 disabled:opacity-50 px-4 py-3 font-semibold text-white">
                {{ isBusy ? '正在保存…' : '保存' }}
            </button>
        </form>
    </BottomSheet>
</template>
