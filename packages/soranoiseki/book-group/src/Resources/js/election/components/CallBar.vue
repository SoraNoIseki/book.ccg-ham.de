<script setup lang="ts">
import { computed, ref } from 'vue';
import { storeToRefs } from 'pinia';
import { useElectionStore } from '../store/election';
import { compactName } from '../ranking';
import { say, speech, speechSupported } from '../speech';
import SpeechSettings from './SpeechSettings.vue';
import type { CallEntry } from '../types';

// The caller's bar: who is being read now, who was read before, the ballot in progress and the
// quick entry. Stays at the top of the screen while the names below are tapped.
defineProps<{ fullscreen: boolean }>();
defineEmits<{ (e: 'toggle-fullscreen'): void }>();

const store = useElectionStore();
const { session, recentCalls, currentBallot, ballots, warning } = storeToRefs(store);

const current = computed<CallEntry | null>(() => recentCalls.value[0] ?? null);
const previous = computed<CallEntry | null>(() => recentCalls.value[1] ?? null);
// The five names read before the previous one, newest first. Fixed number, so the bar never grows.
const HISTORY_SIZE = 5;
const history = computed(() => recentCalls.value.slice(2, 2 + HISTORY_SIZE));

const entry = ref('');
const entryInput = ref<HTMLInputElement | null>(null);
const entryError = ref(false);
const settingsOpen = ref(false);

const hint = computed(() => {
    if (!entry.value.trim()) return null;
    const i = store.findCandidate(entry.value);
    return i >= 0 ? session.value!.candidates[i] : null;
});

function submit(): void {
    if (!entry.value.trim()) return;
    if (store.addByInput(entry.value)) {
        entry.value = '';
        entryError.value = false;
    } else {
        entryError.value = true;
    }
}

// Counting only happens on Enter (as in the old Excel sheet); while typing, the matching name is shown.
function onInput(): void {
    entryError.value = false;
}

function removeCall(call: CallEntry): void {
    if (confirm(`删除“${call.name}”的这一票？`)) store.removeVoteAt(call.pos);
}

function repeat(): void {
    if (current.value) say(compactName(current.value.name), true);
}

function focusEntry(): void {
    // Only with a mouse: on a phone focusing would open the keyboard after every tap.
    if (window.matchMedia('(pointer: fine)').matches) entryInput.value?.focus();
}

// After "+" the next ballot is read out, so go straight back to the name input.
function startNextBallot(): void {
    store.nextBallot();
    focusEntry();
}

defineExpose({ focusEntry });

const ballotFull = computed(() => !!session.value && currentBallot.value.length >= session.value.votesPerBallot);
const ballotOver = computed(() => !!session.value && currentBallot.value.length > session.value.votesPerBallot);
</script>

<template>
    <section v-if="session"
        class="sticky top-0 z-30 rounded-2xl bg-white/95 dark:bg-gray-800/95 backdrop-blur shadow-md ring-1 ring-gray-200/70 dark:ring-gray-700 p-3 sm:p-4 text-main dark:text-gray-100">
        <div class="grid gap-3 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_auto]">
            <!-- Now, with the previous name right under it -->
            <div class="flex min-w-0 flex-col gap-3">
                <!-- Now -->
                <div class="relative overflow-hidden rounded-xl bg-primary-100/70 dark:bg-primary-900/30 ring-1 ring-primary-200 dark:ring-primary-800 px-4 py-3">
                    <div class="flex items-center justify-between text-xs font-semibold text-primary-800 dark:text-primary-300">
                        <span>正在念</span>
                    </div>
                    <Transition mode="out-in" enter-active-class="transition duration-200 ease-out"
                        enter-from-class="opacity-0 translate-y-2 scale-95" leave-active-class="transition duration-100" leave-to-class="opacity-0">
                        <div v-if="current" :key="current.pos" class="mt-1 flex items-baseline gap-3 flex-wrap">
                            <span :class="fullscreen ? 'text-6xl' : 'text-4xl sm:text-5xl'" class="font-bold tracking-wide">{{ current.name }}</span>
                            <span class="rounded-md bg-white/80 dark:bg-gray-900/60 px-2 py-0.5 text-sm font-mono font-semibold">{{ current.code }}</span>
                            <span class="text-lg font-semibold text-primary-800 dark:text-primary-300 tabular-nums">第 {{ current.votesAfter }} 票</span>
                        </div>
                        <div v-else class="mt-2 text-2xl font-semibold text-gray-400">点击名字或输入代号开始</div>
                    </Transition>
                </div>

                <!-- Before -->
                <div class="rounded-xl bg-gray-50 dark:bg-gray-900 px-4 py-3">
                    <div class="text-xs font-semibold text-gray-500">上一位</div>
                    <div v-if="previous" :key="previous.pos" class="mt-1 flex items-baseline gap-2 flex-wrap">
                        <span :class="fullscreen ? 'text-4xl' : 'text-2xl sm:text-3xl'" class="font-semibold text-gray-600 dark:text-gray-300">{{ previous.name }}</span>
                        <span class="text-sm font-mono text-gray-500">{{ previous.code }}</span>
                        <span class="text-sm text-gray-500 tabular-nums">第 {{ previous.votesAfter }} 票</span>
                    </div>
                    <div v-else class="mt-2 text-lg text-gray-400">-</div>
                </div>
            </div>

            <!-- Earlier names in small print, beside now / before: only the last few, no scrolling. -->
            <div class="rounded-xl bg-gray-50 dark:bg-gray-900">
                <div class="flex flex-col px-4 py-3">
                    <div class="text-xs font-semibold text-gray-500">更早念过</div>
                    <ol v-if="history.length" class="mt-1.5 text-sm text-gray-500 space-y-0.5" aria-label="更早念过的名字">
                        <li v-for="call in history" :key="call.pos" class="group flex items-center gap-2">
                            <span class="min-w-0 truncate">
                                <span class="font-medium text-gray-600 dark:text-gray-300">{{ call.name }}</span>
                                <span class="ml-1.5 font-mono">{{ call.code }}</span>
                                <span class="ml-1.5 tabular-nums">第 {{ call.votesAfter }} 票</span>
                            </span>
                            <button type="button" @click="removeCall(call)" :aria-label="`删除这一票：${call.name}`" title="删除这一票"
                                class="ml-auto flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-gray-400 hover:bg-red-100 hover:text-red-600">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" /></svg>
                            </button>
                        </li>
                    </ol>
                    <div v-else class="mt-2 text-xs text-gray-400">-</div>
                </div>
            </div>

            <!-- Speech + fullscreen -->
            <div class="flex items-stretch gap-2 lg:flex-col">
                <div class="flex flex-1 gap-2 lg:flex-col">
                    <div class="relative flex-1">
                        <button type="button" @click="settingsOpen = !settingsOpen" :aria-expanded="settingsOpen"
                            :title="speech.settings.enabled ? '朗读已开启' : '朗读已关闭'"
                            class="flex h-full w-full items-center justify-center rounded-lg ring-1 ring-gray-300 dark:ring-gray-600 px-2.5 py-2 hover:bg-gray-50 dark:hover:bg-gray-700"
                            :class="speech.settings.enabled && speechSupported ? 'text-primary-700 dark:text-primary-300' : 'text-gray-400'">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M11 5 6 9H2v6h4l5 4V5Z" />
                                <path v-if="speech.settings.enabled" d="M15.5 8.5a5 5 0 0 1 0 7M19 5a10 10 0 0 1 0 14" />
                                <path v-else d="m22 9-6 6M16 9l6 6" />
                            </svg>
                        </button>
                        <SpeechSettings v-if="settingsOpen" @close="settingsOpen = false" @repeat="repeat" />
                    </div>
                    <button type="button" @click="$emit('toggle-fullscreen')" :title="fullscreen ? '退出全屏' : '全屏（投影用）'"
                        class="flex flex-1 items-center justify-center rounded-lg ring-1 ring-gray-300 dark:ring-gray-600 px-2.5 py-2 hover:bg-gray-50 dark:hover:bg-gray-700">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path v-if="!fullscreen" d="M8 3H5a2 2 0 0 0-2 2v3M21 8V5a2 2 0 0 0-2-2h-3M3 16v3a2 2 0 0 0 2 2h3M16 21h3a2 2 0 0 0 2-2v-3" />
                            <path v-else d="M8 3v3a2 2 0 0 1-2 2H3M21 8h-3a2 2 0 0 1-2-2V3M3 16h3a2 2 0 0 1 2 2v3M16 21v-3a2 2 0 0 1 2-2h3" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        <!-- Quick entry with the ballot counter beside it -->
        <div class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center">
            <form class="relative sm:w-64 shrink-0" @submit.prevent="submit">
                <input ref="entryInput" v-model="entry" @input="onInput" data-quick-entry="1"
                    autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="输入代号或姓名，回车 ↵"
                    class="w-full rounded-xl border-gray-300 dark:border-gray-600 dark:bg-gray-900 font-mono uppercase placeholder:normal-case placeholder:font-sans focus:border-primary-600 focus:ring-primary-600"
                    :class="entryError ? 'border-red-500 ring-1 ring-red-500' : ''" />
                <span v-if="hint" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-sm text-gray-500">{{ hint.name }}</span>
                <span v-else-if="entryError" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-sm text-red-600">找不到</span>
            </form>

            <!-- Undo the last counted name (ballots are changed with − / + only) -->
            <button type="button" @click="store.undo()" :disabled="!recentCalls.length" title="撤销最近唱的名字（Ctrl/⌘ + Z）"
                class="inline-flex flex-col items-center justify-center self-stretch rounded-xl px-4 py-1.5 ring-1 ring-gray-300 dark:ring-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 disabled:opacity-30">
                <span class="inline-flex items-center gap-1.5 text-sm font-semibold">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 14 4 9l5-5" /><path d="M4 9h11a5 5 0 0 1 0 10h-3" /></svg>
                    撤销
                </span>
                <span class="text-[11px] leading-tight text-gray-400" aria-hidden="true">Ctrl/⌘ + Z</span>
            </button>
            <!-- After each "+" the names of that ballot are counted; once a ballot's worth is read,
                 the box lights up as a reminder to start the next ballot. -->
            <div class="flex items-center gap-3 rounded-xl px-3 py-1.5 transition-colors duration-300"
                :class="ballotFull || !ballots
                    ? 'bg-amber-100 ring-2 ring-amber-400 dark:bg-amber-900/40 dark:ring-amber-500'
                    : 'bg-gray-50 dark:bg-gray-900'">
                <span class="text-sm font-semibold text-gray-600 dark:text-gray-300">选票张数</span>
                <button type="button" @click="store.removeBallot()" :disabled="!ballots" aria-label="选票张数减一"
                    class="h-8 w-8 rounded-lg ring-1 ring-gray-300 dark:ring-gray-600 text-lg font-bold disabled:opacity-30">−</button>
                <span class="min-w-[2.5rem] text-center text-2xl font-bold tabular-nums">{{ ballots }}</span>
                <button type="button" @click="startNextBallot" aria-label="开始下一张选票"
                    class="h-8 w-8 rounded-lg bg-primary-700 hover:bg-primary-800 text-white text-lg font-bold"
                    :class="ballotFull || !ballots ? 'animate-pulse ring-2 ring-amber-400 ring-offset-1' : ''">+</button>
                <span class="flex flex-col">
                    <span v-if="!ballots" class="text-sm font-semibold text-amber-800 dark:text-amber-200">先点 + 开始第一张选票</span>
                    <span v-else class="text-sm tabular-nums"
                        :class="ballotOver ? 'font-semibold text-red-600 dark:text-red-400'
                            : ballotFull ? 'font-semibold text-amber-800 dark:text-amber-200' : 'text-gray-500'">
                        本张 {{ currentBallot.length }} / {{ session.votesPerBallot }}
                        <template v-if="ballotFull && !ballotOver"> · 请开始下一张</template>
                        <template v-else-if="ballotOver"> · 已超出</template>
                    </span>
                    <span class="text-[11px] leading-tight text-gray-400">Ctrl/⌘ + ↵ 开始下一张</span>
                </span>
            </div>

            <!-- Keyboard shortcuts for the controls in this row -->
            <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 sm:ml-auto">
                <span><kbd class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-1 font-mono text-[11px] text-gray-600 dark:text-gray-300" title="回车键" aria-label="回车键">↵</kbd> 计票</span>
                <span><kbd class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-1 font-mono text-[11px] text-gray-600 dark:text-gray-300" title="Ctrl/⌘ + 回车键" aria-label="Ctrl 或 Command 加回车键">Ctrl/⌘ + ↵</kbd> 开始下一张</span>
                <span><kbd class="rounded border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-1 font-mono text-[11px] text-gray-600 dark:text-gray-300">Ctrl/⌘ + Z</kbd> 撤销名字</span>
            </p>
        </div>

        <div v-if="warning" role="alert"
            class="mt-3 flex items-center justify-between gap-3 rounded-xl bg-amber-50 ring-1 ring-amber-200 px-4 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:ring-amber-900 dark:text-amber-200">
            <span>{{ warning }}</span>
            <button type="button" @click="store.undo()" class="shrink-0 font-semibold underline">撤销这一票</button>
        </div>
    </section>
</template>
