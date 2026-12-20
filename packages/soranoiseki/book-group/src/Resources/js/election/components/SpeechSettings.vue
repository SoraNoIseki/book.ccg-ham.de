<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { say, saveSpeechSettings, speech, speechSupported } from '../speech';

// Small panel under the speaker button. Not a modal sheet, so it also works in fullscreen.
const emit = defineEmits<{ (e: 'close'): void; (e: 'repeat'): void }>();
const panel = ref<HTMLElement | null>(null);

function onDocClick(e: MouseEvent): void {
    const el = panel.value;
    if (el && !el.contains(e.target as Node) && !(e.target as HTMLElement).closest('[aria-expanded]')) emit('close');
}
onMounted(() => document.addEventListener('click', onDocClick));
onBeforeUnmount(() => document.removeEventListener('click', onDocClick));
</script>

<template>
    <div ref="panel"
        class="absolute right-0 top-full z-40 mt-2 w-72 rounded-xl bg-white dark:bg-gray-800 p-4 shadow-xl ring-1 ring-gray-200 dark:ring-gray-700 text-sm space-y-3">
        <p v-if="!speechSupported" class="text-red-700 dark:text-red-300">这个浏览器不支持朗读。请使用 Chrome、Edge 或 Safari。</p>
        <template v-else>
            <label class="flex items-center justify-between gap-3 font-semibold">
                朗读姓名
                <input v-model="speech.settings.enabled" @change="saveSpeechSettings" type="checkbox"
                    class="rounded text-primary-700 focus:ring-primary-600" />
            </label>
            <label class="block">
                <span class="text-gray-500">语音</span>
                <select v-model="speech.settings.voiceURI" @change="saveSpeechSettings"
                    class="mt-1 w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-900 text-sm">
                    <option :value="null">自动（中文）</option>
                    <option v-for="v in speech.voices" :key="v.voiceURI" :value="v.voiceURI">{{ v.name }} ({{ v.lang }})</option>
                </select>
                <span v-if="!speech.voices.length" class="mt-1 block text-xs text-amber-700 dark:text-amber-300">
                    没有找到中文语音。请在系统设置里安装中文语音（Windows：设置 › 时间和语言 › 语音）。
                </span>
            </label>
            <label class="block">
                <span class="text-gray-500">语速 {{ speech.settings.rate.toFixed(1) }}</span>
                <input v-model.number="speech.settings.rate" @change="saveSpeechSettings" type="range" min="0.6" max="2" step="0.1"
                    class="mt-1 w-full accent-primary-700" />
            </label>
            <div class="flex gap-2">
                <button type="button" @click="say('朗读测试', true)" class="flex-1 rounded-lg ring-1 ring-gray-300 dark:ring-gray-600 px-3 py-1.5 font-semibold">试听</button>
                <button type="button" @click="emit('repeat')" class="flex-1 rounded-lg ring-1 ring-gray-300 dark:ring-gray-600 px-3 py-1.5 font-semibold">重读当前</button>
            </div>
        </template>
    </div>
</template>
