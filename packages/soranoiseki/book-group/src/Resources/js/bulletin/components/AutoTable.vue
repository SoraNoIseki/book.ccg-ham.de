<script setup lang="ts">
import { cellLines } from '../parseAuto';

// Read only table: the first row is the header, the first column holds the row titles.
// In a cell, "+" separates several names that are shown on separate lines.
defineProps<{ rows: string[][]; splitCells?: boolean }>();
</script>

<template>
    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
        <table class="min-w-full border-collapse text-sm text-main dark:text-light">
            <thead>
                <tr class="bg-primary-100/70 dark:bg-primary-900/30">
                    <th v-for="(cell, c) in rows[0]" :key="c" scope="col"
                        class="whitespace-nowrap px-3 py-2 text-left font-semibold">{{ cell }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, r) in rows.slice(1)" :key="r"
                    class="border-t border-gray-200 dark:border-gray-700 odd:bg-white even:bg-gray-50/70 dark:odd:bg-gray-800 dark:even:bg-gray-900/40">
                    <th scope="row" class="whitespace-nowrap px-3 py-2 text-left align-top font-semibold">{{ row[0] }}</th>
                    <td v-for="(cell, c) in row.slice(1)" :key="c" class="px-3 py-2 align-top">
                        <template v-if="splitCells">
                            <div v-for="(name, n) in cellLines(cell)" :key="n" class="whitespace-nowrap">{{ name }}</div>
                        </template>
                        <template v-else>{{ cell }}</template>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
