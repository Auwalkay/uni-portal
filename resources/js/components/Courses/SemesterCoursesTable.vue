<script setup lang="ts">
import { computed } from 'vue';
import { CalendarDays } from 'lucide-vue-next';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

const props = defineProps<{
    semesterName: string;
    totalUnits: number | string;
    items: any[];
}>();

const normalizedCourses = computed(() =>
    (props.items || []).map((item) => item?.course ?? item).filter(Boolean)
);
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-end justify-between px-2 pb-2 border-b border-gray-100">
            <h3 class="text-xl font-bold flex items-center gap-3 text-gray-800">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                    <CalendarDays class="h-4 w-4" />
                </span>
                {{ semesterName }}
            </h3>
            <Badge variant="secondary" class="font-mono text-xs bg-gray-100/80 text-gray-600 hover:bg-gray-100 border-0">
                {{ totalUnits }} Credit Units
            </Badge>
        </div>

        <Card class="border border-gray-200/80 shadow-sm overflow-hidden rounded-xl bg-white">
            <Table>
                <TableHeader class="bg-gray-50/70">
                    <TableRow class="hover:bg-transparent border-b-gray-100">
                        <TableHead class="w-[120px] font-bold text-xs uppercase tracking-wider text-gray-500">Code</TableHead>
                        <TableHead class="font-bold text-xs uppercase tracking-wider text-gray-500">Course Title</TableHead>
                        <TableHead class="w-[90px] text-center font-bold text-xs uppercase tracking-wider text-gray-500">Units</TableHead>
                        <TableHead class="w-[110px] text-center font-bold text-xs uppercase tracking-wider text-gray-500">Type</TableHead>
                        <TableHead class="w-[90px] text-center font-bold text-xs uppercase tracking-wider text-gray-500">Level</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="course in normalizedCourses" :key="course.id" class="hover:bg-gray-50/60 border-b-gray-50">
                        <TableCell class="font-mono font-bold text-emerald-700">{{ course.code }}</TableCell>
                        <TableCell class="font-medium text-gray-800">{{ course.title }}</TableCell>
                        <TableCell class="text-center font-mono font-semibold text-gray-600">{{ course.units }}</TableCell>
                        <TableCell class="text-center">
                            <Badge
                                :variant="course.is_compulsory ? 'default' : 'outline'"
                                class="text-[10px] uppercase font-bold"
                                :class="course.is_compulsory ? 'bg-gray-900 text-white' : 'text-gray-500 border-gray-200'"
                            >
                                {{ course.is_compulsory ? 'Core' : 'Elective' }}
                            </Badge>
                        </TableCell>
                        <TableCell class="text-center font-mono text-xs text-gray-500">{{ course.level }}</TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </Card>
    </div>
</template>
