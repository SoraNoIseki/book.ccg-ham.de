<script setup lang="ts">
// Frame of a read only block that comes from the database; the content goes in the slot.
// `empty` shows the placeholder instead.
defineProps<{ title: string; source: string; empty?: boolean }>();
</script>

<template>
    <div class="mb-8 last:mb-0">
        <div class="mb-2 flex flex-wrap items-baseline justify-between gap-x-4">
            <h3 class="text-sm font-semibold text-main dark:text-light">{{ title }}</h3>
            <span class="text-xs text-gray-500">{{ source }}</span>
        </div>
        <p v-if="empty" class="rounded-xl border border-dashed border-gray-300 dark:border-gray-600 p-4 text-sm text-gray-500">暂无数据</p>
        <slot v-else />
    </div>
</template>
