<script setup lang="ts">
import type { Component } from 'vue';

defineProps<{
    icon?: Component;
    title: string;
    description?: string;
}>();
</script>

<template>
    <div class="flex flex-col items-center justify-center py-12 px-6 text-center text-muted-foreground">
        <div v-if="icon" class="p-4 rounded-full bg-muted/50 mb-3">
            <component :is="icon" class="h-8 w-8 text-muted-foreground/60" />
        </div>
        <h3 class="text-base font-semibold text-foreground">{{ title }}</h3>
        <p v-if="description" class="text-sm text-muted-foreground mt-1 max-w-md">
            {{ description }}
        </p>
        <div v-if="$slots.default" class="mt-4">
            <slot />
        </div>
    </div>
</template>
