<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from './store/election';
import TabBar, { type TabItem } from '../shared/ui/TabBar.vue';
import MessageList from '../shared/ui/MessageList.vue';
import CountTab from './components/CountTab.vue';
import ResultsTab from './components/ResultsTab.vue';
import NamelistsTab from './components/NamelistsTab.vue';
import ResultSheet from './components/ResultSheet.vue';
import NamelistEditor from './components/NamelistEditor.vue';

const store = useElectionStore();
const { activeTab, session, canEditNamelists, errors, successMessage, openResult, namelistDraft, saveSheetOpen } = storeToRefs(store);

onMounted(() => store.init());

const tabs = computed<TabItem[]>(() => [
    {
        id: 'count', label: '计票',
        icon: 'M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11',
        status: session.value ? 'partial' : undefined, badge: '进行中',
    },
    {
        id: 'results', label: '已存结果',
        icon: 'M3 3v18h18M7 16v-5M12 16V8M17 16v-9',
    },
    ...(canEditNamelists.value ? [{
        id: 'namelists', label: '名单',
        icon: 'M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM21 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
    }] : []),
]);

// Messages inside an open sheet are shown there instead.
const showPageMessages = computed(() => !openResult.value && !namelistDraft.value && !saveSheetOpen.value);
</script>

<template>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pb-16">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <TabBar :tabs="tabs" :model-value="activeTab" @update:model-value="store.setActiveTab($event as any)" />
        </div>

        <div v-if="showPageMessages" class="mb-4">
            <MessageList :errors="errors" :success="successMessage" />
        </div>

        <CountTab v-if="activeTab === 'count'" />
        <ResultsTab v-else-if="activeTab === 'results'" />
        <NamelistsTab v-else-if="activeTab === 'namelists' && canEditNamelists" />

        <ResultSheet />
        <NamelistEditor />
    </div>
</template>
