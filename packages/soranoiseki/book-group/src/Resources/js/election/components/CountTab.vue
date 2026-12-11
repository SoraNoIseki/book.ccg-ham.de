<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';
import SessionSetup from './SessionSetup.vue';
import CallBar from './CallBar.vue';
import CandidateGrid from './CandidateGrid.vue';
import RankingPanel from './RankingPanel.vue';
import CountStats from './CountStats.vue';
import SaveSheet from './SaveSheet.vue';

const store = useElectionStore();
const { session, ranking, saveSheetOpen } = storeToRefs(store);

// Live ranking: only the places within the seats (ties included) and only names with votes.
const topRanking = computed(() => ranking.value.filter((r) => r.votes > 0 && r.rank <= (session.value?.votesPerBallot ?? 0)));

const board = ref<HTMLElement | null>(null);
const callBar = ref<InstanceType<typeof CallBar> | null>(null);
const isFullscreen = ref(false);

// Fullscreen shows only the counting board, e.g. on a projector for everybody in the room.
function toggleFullscreen(): void {
    if (document.fullscreenElement) document.exitFullscreen();
    else board.value?.requestFullscreen?.();
}
function onFullscreenChange(): void {
    isFullscreen.value = document.fullscreenElement === board.value;
}

function onKey(e: KeyboardEvent): void {
    if (!session.value || saveSheetOpen.value) return;
    const mod = e.ctrlKey || e.metaKey;
    const target = e.target as HTMLElement | null;
    const typingElsewhere = target && /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName) && !target.dataset.quickEntry;

    if (mod && e.key.toLowerCase() === 'z' && !typingElsewhere) {
        e.preventDefault();
        store.undo();
    } else if (mod && e.key === 'Enter' && !typingElsewhere) {
        e.preventDefault();
        store.nextBallot();
    }
}

function discard(): void {
    if (confirm('放弃本次计票？所有已计的票都会清除，且无法恢复。')) store.discardSession();
}

function onCandidate(index: number): void {
    store.addVote(index);
    callBar.value?.focusEntry();
}

onMounted(() => {
    window.addEventListener('keydown', onKey);
    document.addEventListener('fullscreenchange', onFullscreenChange);
});
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    document.removeEventListener('fullscreenchange', onFullscreenChange);
});
</script>

<template>
    <SessionSetup v-if="!session" />

    <div v-else ref="board" :class="isFullscreen ? 'flex flex-col overflow-y-auto bg-gray-100 dark:bg-gray-900 p-4 sm:p-6' : ''">
        <!-- Same maximum width as the page, also in fullscreen, so the name cards do not get huge.
             In fullscreen my-auto centres it vertically; unlike justify-center it never cuts off the top
             when the content is taller than the screen. -->
        <div class="max-w-7xl mx-auto w-full" :class="isFullscreen ? 'my-auto' : ''">
            <CallBar ref="callBar" :fullscreen="isFullscreen" @toggle-fullscreen="toggleFullscreen" />

            <div class="mt-4 grid gap-4 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <CandidateGrid :big="isFullscreen" @pick="onCandidate" />

                <aside class="space-y-4">
                    <CountStats />
                    <section class="rounded-2xl bg-white dark:bg-gray-800 shadow-sm ring-1 ring-gray-200/70 dark:ring-gray-700 p-4">
                        <h3 class="mb-3 text-sm font-semibold text-gray-500">实时排名 · 前 {{ session.votesPerBallot }} 名当选</h3>
                        <RankingPanel v-if="topRanking.length" :rows="topRanking" />
                        <p v-else class="text-sm text-gray-400">还没有票。</p>
                    </section>
                    <div v-if="!isFullscreen" class="flex gap-2">
                        <button type="button" @click="saveSheetOpen = true"
                            class="flex-1 rounded-xl bg-primary-700 hover:bg-primary-800 px-4 py-3 text-sm font-semibold text-white shadow-sm outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-primary-600">
                            保存结果
                        </button>
                        <button type="button" @click="discard"
                            class="rounded-xl px-4 py-3 text-sm font-semibold text-red-700 ring-1 ring-red-200 hover:bg-red-50 dark:text-red-300 dark:ring-red-900 dark:hover:bg-red-950/40 outline-none focus-visible:ring-2 focus-visible:ring-red-500">
                            放弃
                        </button>
                    </div>
                    <p v-if="!isFullscreen" class="text-xs text-gray-500 leading-relaxed">
                        计票进度自动保存在本浏览器里，刷新页面也不会丢失。
                    </p>
                </aside>
            </div>
        </div>

        <SaveSheet />
    </div>
</template>
