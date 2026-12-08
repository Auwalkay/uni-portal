<script setup lang="ts">
import { CreditCard } from 'lucide-vue-next';

defineProps<{
    isSummerActive?: boolean;
    selectedCount: number;
    configuredBaseAmount: number;
    baseFee: number;
    perCourseRate: number;
    totalSummerFee: number;
    totalPerCourseFee: number;
    paidAmount: number;
    balanceDue: number;
}>();

const formatNaira = (amount: number) =>
    '₦' + Number(amount || 0).toLocaleString('en-NG', { minimumFractionDigits: 2 });
</script>

<template>
    <div class="p-4 bg-purple-900 text-white flex flex-wrap items-center justify-between gap-4 border-b border-purple-800">
        <div class="flex items-center gap-3">
            <div class="p-2 bg-purple-800 rounded-lg text-purple-200">
                <CreditCard class="w-5 h-5" />
            </div>
            <div>
                <h4 class="font-bold text-sm text-purple-100">Summer Semester Fee Calculation</h4>
                <p v-if="isSummerActive && selectedCount === 0" class="text-xs text-purple-300">
                    Select courses below to calculate your Summer total (Base Fee: {{ formatNaira(configuredBaseAmount) }}<span v-if="perCourseRate > 0"> + {{ formatNaira(perCourseRate) }}/course</span>).
                </p>
                <p v-else class="text-xs text-purple-300">
                    <span v-if="baseFee > 0">Base Fee: {{ formatNaira(baseFee) }}</span>
                    <span v-if="baseFee > 0 && perCourseRate > 0"> + </span>
                    <span v-if="perCourseRate > 0">Per-Course: {{ formatNaira(perCourseRate) }} × {{ selectedCount }} course(s)</span>
                </p>
            </div>
        </div>
        <div class="text-right">
            <span class="text-[10px] uppercase tracking-wider font-semibold text-purple-300 block">
                {{ isSummerActive && paidAmount > 0 ? 'Balance Due' : 'Total Summer Cost' }}
            </span>
            <span class="text-2xl font-bold font-mono text-amber-300">
                {{ formatNaira(isSummerActive ? (paidAmount > 0 ? balanceDue : totalSummerFee) : totalPerCourseFee) }}
            </span>
            <span v-if="isSummerActive && paidAmount > 0" class="block text-[11px] text-purple-200">
                Total: {{ formatNaira(totalSummerFee) }} · Paid: {{ formatNaira(paidAmount) }}
            </span>
        </div>
    </div>
</template>
