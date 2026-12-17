<script setup lang="ts">
import { cleanAmount } from './amount';
import type { Item } from './types';

// The income or expense slots: a label and an amount (euro sign fixed at the right of the input).
// The items are edited in place (they belong to the store).
defineProps<{ title: string; items: Item[]; total: string; tone: string }>();

const input = 'w-full rounded-lg border border-gray-200 bg-gray-50/60 dark:bg-gray-900 py-1.5 px-2.5 text-base text-main dark:text-light placeholder:text-gray-400 outline-none transition focus:bg-white dark:focus:bg-gray-900 focus:ring-2 focus:ring-primary-500/40 focus:border-primary-500';
</script>

<template>
    <div class="rounded-xl border border-gray-200 dark:border-gray-700">
        <div class="flex items-baseline justify-between gap-3 rounded-t-xl bg-primary-100/70 px-3 py-2 dark:bg-primary-900/30">
            <h3 class="text-sm font-semibold">{{ title }}</h3>
            <span class="text-sm font-semibold tabular-nums" :class="tone">合计 {{ total }} €</span>
        </div>
        <ul class="divide-y divide-gray-200 dark:divide-gray-700">
            <li v-for="(item, i) in items" :key="i" class="flex items-center gap-2 px-3 py-2">
                <span class="w-6 shrink-0 text-right text-xs tabular-nums text-gray-400" aria-hidden="true">{{ i + 1 }}</span>
                <input v-model="item.note" type="text" :aria-label="`${title}第 ${i + 1} 项名称`" placeholder="名称" :class="input" />
                <div class="relative w-36 shrink-0">
                    <input type="text" inputmode="decimal" placeholder="0.00" :aria-label="`${title}第 ${i + 1} 项金额（欧元）`"
                        :value="item.amount" @input="item.amount = cleanAmount(($event.target as HTMLInputElement).value)"
                        :class="[input, 'pr-8 text-right tabular-nums']" />
                    <span class="pointer-events-none absolute inset-y-0 right-2.5 flex items-center text-gray-500" aria-hidden="true">€</span>
                </div>
            </li>
        </ul>
    </div>
</template>
