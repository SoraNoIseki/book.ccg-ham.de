<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';

const store = useElectionStore();
const { namelists, canEditNamelists, isLoading } = storeToRefs(store);

const selectedId = ref<number | null>(null);
const votesPerBallot = ref(9);

watch(namelists, (lists) => {
    if (!lists.some((n) => n.id === selectedId.value)) selectedId.value = lists[0]?.id ?? null;
}, { immediate: true });

const selected = computed(() => namelists.value.find((n) => n.id === selectedId.value) ?? null);
const canStart = computed(() => !!selected.value && votesPerBallot.value >= 1);

function start(): void {
    if (selected.value) store.startSession(selected.value, votesPerBallot.value);
}
</script>

<template>
    <section class="max-w-3xl mx-auto rounded-2xl bg-white dark:bg-gray-800 shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-5 sm:p-8 text-main dark:text-gray-100 space-y-6">
        <div>
            <h2 class="text-xl font-bold">开始新的计票</h2>
            <p class="mt-1 text-sm text-gray-500">选择候选人名单，然后开始唱票。</p>
        </div>

        <div v-if="isLoading" class="text-sm text-gray-500">正在加载名单…</div>
        <div v-else-if="!namelists.length" class="rounded-xl bg-gray-50 dark:bg-gray-900 p-4 text-sm text-gray-600 dark:text-gray-300">
            还没有候选人名单。
            <button v-if="canEditNamelists" type="button" class="font-semibold text-primary-700 underline" @click="store.setActiveTab('namelists')">去创建名单</button>
            <span v-else>请联系有“修改名单”权限的同工创建。</span>
        </div>

        <fieldset v-else>
            <legend class="mb-2 text-sm font-semibold">候选人名单</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                <label v-for="n in namelists" :key="n.id"
                    class="flex cursor-pointer items-start gap-3 rounded-xl p-3 ring-1 transition"
                    :class="selectedId === n.id
                        ? 'ring-2 ring-primary-600 bg-primary-100/50 dark:bg-primary-900/20'
                        : 'ring-gray-200 dark:ring-gray-700 hover:bg-gray-50 dark:hover:bg-gray-900'">
                    <input v-model="selectedId" type="radio" :value="n.id" class="mt-1 text-primary-700 focus:ring-primary-600" />
                    <span>
                        <span class="block font-semibold">{{ n.title }}</span>
                        <span class="block text-xs text-gray-500">{{ n.candidates.length }} 位候选人</span>
                    </span>
                </label>
            </div>
        </fieldset>

        <label class="block sm:max-w-sm">
                <span class="text-sm font-semibold">每张选票可选人数</span>
                <input v-model.number="votesPerBallot" type="number" min="1" max="60"
                    class="mt-1 w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 focus:border-primary-600 focus:ring-primary-600" />
                <span class="mt-1 block text-xs text-gray-500">也是当选名额：排名前这么多位会被标出。</span>
            </label>

        <button type="button" :disabled="!canStart" @click="start"
            class="w-full rounded-xl bg-primary-700 hover:bg-primary-800 disabled:opacity-40 px-4 py-3 font-semibold text-white shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-primary-600">
            开始计票
        </button>
    </section>
</template>
