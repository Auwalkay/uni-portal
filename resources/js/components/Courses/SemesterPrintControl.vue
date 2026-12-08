<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Printer } from 'lucide-vue-next';
import { Button } from '@/components/ui/button';

interface SemesterOption {
    id: string | number;
    name: string;
    is_current?: boolean;
}

const props = withDefaults(defineProps<{
    semesters?: SemesterOption[];
    buildHref: (semesterId: string) => string;
    buttonLabel?: string;
    variant?: 'default' | 'outline';
}>(), {
    semesters: () => [],
    buttonLabel: 'Print Form',
    variant: 'outline',
});

const selectedSemesterId = ref<string>('all');

const syncDefault = () => {
    if (!props.semesters || props.semesters.length === 0) {
        selectedSemesterId.value = 'all';
        return;
    }
    const active = props.semesters.find((s) => s.is_current);
    selectedSemesterId.value = active ? String(active.id) : 'all';
};

watch(() => props.semesters, syncDefault, { immediate: true, deep: true });

const href = computed(() => props.buildHref(selectedSemesterId.value));
</script>

<template>
    <div class="flex flex-wrap items-center gap-2">
        <select
            v-if="semesters.length > 0"
            v-model="selectedSemesterId"
            aria-label="Select semester to print"
            class="h-10 rounded-md border border-gray-200 bg-white px-3 text-sm font-medium text-gray-700 shadow-sm focus:border-emerald-500 focus:outline-none"
        >
            <option
                v-for="sem in semesters"
                :key="sem.id"
                :value="String(sem.id)"
            >
                {{ sem.name }}{{ sem.is_current ? ' (Active)' : '' }}
            </option>
            <option value="all">All Semesters</option>
        </select>

        <a :href="href" target="_blank">
            <Button
                :variant="variant"
                class="gap-2 shadow-sm transition-all h-10 px-4"
                :class="variant === 'outline' ? 'border-gray-200 hover:bg-white hover:border-emerald-200 hover:text-emerald-700 bg-white' : 'bg-emerald-600 hover:bg-emerald-700 text-white'"
            >
                <Printer class="w-4 h-4" />
                {{ buttonLabel }}
            </Button>
        </a>
    </div>
</template>
