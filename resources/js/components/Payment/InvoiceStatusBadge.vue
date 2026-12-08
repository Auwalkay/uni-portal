<script setup lang="ts">
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';

const props = defineProps<{
    status: string;
}>();

const badgeClass = computed(() => {
    switch ((props.status || '').toLowerCase()) {
        case 'paid':
        case 'success':
            return 'bg-emerald-100 text-emerald-800 border-emerald-200 hover:bg-emerald-100';
        case 'partial':
            return 'bg-blue-100 text-blue-800 border-blue-200 hover:bg-blue-100';
        case 'cancelled':
        case 'failed':
            return 'bg-rose-100 text-rose-800 border-rose-200 hover:bg-rose-100';
        default:
            return 'bg-amber-100 text-amber-800 border-amber-200 hover:bg-amber-100';
    }
});

const label = computed(() => (props.status || 'pending').toUpperCase());
</script>

<template>
    <Badge variant="outline" :class="badgeClass">
        {{ label }}
    </Badge>
</template>
