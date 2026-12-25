<script setup lang="ts">
import { computed } from 'vue';
import { useFinanceStore } from './store';
import { cleanAmount } from './amount';
import type { FigureName } from './types';

// One figure of the bulletin footnote (euro sign fixed at the right of the input).
const props = defineProps<{ name: FigureName; label: string }>();

const finance = useFinanceStore();
const value = computed({
    get: () => finance.figures[props.name],
    // the year to date balance and the deficit can be negative
    set: (v: string) => { finance.figures[props.name] = cleanAmount(v, true); },
});
</script>

<template>
    <div>
        <label :for="`figure-${name}`" class="mb-1 block text-sm text-gray-600 dark:text-gray-300">{{ label }}</label>
        <div class="relative">
            <input :id="`figure-${name}`" v-model="value" type="text" inputmode="decimal" placeholder="未填"
                class="w-full rounded-lg border border-gray-200 bg-gray-50/60 dark:bg-gray-900 py-1.5 pl-2.5 pr-8 text-right text-base tabular-nums text-main dark:text-light placeholder:text-gray-400 outline-none transition focus:bg-white dark:focus:bg-gray-900 focus:ring-2 focus:ring-primary-500/40 focus:border-primary-500" />
            <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-gray-500" aria-hidden="true">€</span>
        </div>
    </div>
</template>
