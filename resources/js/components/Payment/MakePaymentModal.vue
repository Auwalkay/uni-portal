<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import NoRefundPolicyAgreement from '@/components/Payment/NoRefundPolicyAgreement.vue';

const props = withDefaults(defineProps<{
    open: boolean;
    invoice: any;
    adminChargeSplittable?: boolean | string;
    allowFeeBeforeFine?: boolean;
    checkboxId?: string;
}>(), {
    adminChargeSplittable: true,
    allowFeeBeforeFine: false,
    checkboxId: 'make-payment-policy-agree',
});

const emit = defineEmits<{
    (e: 'update:open', value: boolean): void;
}>();

const paymentOption = ref<'full' | 'half' | 'fees_only'>('full');
const hasAgreedToPolicy = ref(false);
const isSubmitting = ref(false);

watch(
    () => props.open,
    (isOpen) => {
        if (isOpen) {
            paymentOption.value = 'full';
            hasAgreedToPolicy.value = false;
        }
    }
);

const formatCurrency = (amount: number) =>
    new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(amount);

const fullBalance = computed(() => {
    if (!props.invoice) return 0;
    return parseFloat(String(props.invoice.amount)) - parseFloat(String(props.invoice.paid_amount || 0));
});

const minPaymentAmount = computed(() => {
    if (!props.invoice) return 0;
    const totalNetInvoice = parseFloat(String(props.invoice.amount));
    if (props.invoice.type === 'hostel_fee' || props.invoice.type === 'hostel') {
        return totalNetInvoice * 0.75;
    }

    const isSplittable = String(props.adminChargeSplittable) === 'true' || props.adminChargeSplittable === true;
    const adminChargeItem = props.invoice.items?.find((i: any) =>
        String(i.description || '').toLowerCase().includes('administrative') ||
        String(i.description || '').toLowerCase().includes('admin charge')
    );

    const adminAmount = adminChargeItem ? parseFloat(adminChargeItem.amount) : 0;
    const academicNetPortion = totalNetInvoice - adminAmount;

    let minPayment = totalNetInvoice / 2;
    if (!isSplittable && adminAmount > 0) {
        minPayment = (academicNetPortion / 2) + adminAmount;
    }

    return minPayment;
});

const lateFineTotal = computed(() => {
    if (!props.invoice) return 0;
    return (props.invoice.items || [])
        .filter((i: any) => {
            const d = String(i.description || '').toLowerCase();
            return d.includes('late payment fine') || d.includes('second semester late payment penalty');
        })
        .reduce((sum: number, i: any) => sum + parseFloat(String(i.amount || 0)), 0);
});

const feesRemaining = computed(() => {
    if (!props.invoice) return 0;
    const feesCharged = Math.max(0, parseFloat(String(props.invoice.amount)) - lateFineTotal.value);
    return Math.max(0, feesCharged - parseFloat(String(props.invoice.paid_amount || 0)));
});

const canPayFeesOnly = computed(() => {
    if (!props.invoice) return false;
    return Boolean(
        props.allowFeeBeforeFine &&
            props.invoice.type === 'school_fee' &&
            lateFineTotal.value > 0.01 &&
            feesRemaining.value > 0.01 &&
            feesRemaining.value < fullBalance.value - 0.01
    );
});

const installmentAmount = computed(() => {
    if (!props.invoice) return 0;
    return Math.min(minPaymentAmount.value, fullBalance.value);
});

const canPayHalf = computed(() => {
    if (!props.invoice) return false;
    if (props.invoice.type !== 'school_fee' && props.invoice.type !== 'hostel_fee' && props.invoice.type !== 'hostel') {
        return false;
    }

    const balance = Number(props.invoice.amount) - Number(props.invoice.paid_amount || 0);
    if (balance <= 1) return false;
    if (Number(props.invoice.paid_amount || 0) >= minPaymentAmount.value) {
        return false;
    }

    if (props.invoice.type === 'hostel_fee' || props.invoice.type === 'hostel') {
        return true;
    }

    const adminChargeItem = props.invoice.items?.find((i: any) =>
        String(i.description || '').toLowerCase().includes('administrative') ||
        String(i.description || '').toLowerCase().includes('admin charge')
    );
    const adminAmount = adminChargeItem ? Number(adminChargeItem.amount) : 0;
    return Number(props.invoice.amount) > adminAmount;
});

const activePaymentAmount = computed(() => {
    if (paymentOption.value === 'fees_only') return feesRemaining.value;
    return paymentOption.value === 'half' ? installmentAmount.value : fullBalance.value;
});

const submitPayment = () => {
    if (!props.invoice || !hasAgreedToPolicy.value || isSubmitting.value) return;

    isSubmitting.value = true;
    router.post(
        route('student.payments.pay', props.invoice.id),
        {
            amount: activePaymentAmount.value.toFixed(2),
            agreed_to_policy: hasAgreedToPolicy.value,
        },
        {
            onFinish: () => {
                isSubmitting.value = false;
                emit('update:open', false);
            },
        }
    );
};
</script>

<template>
    <Dialog :open="open" @update:open="(val) => emit('update:open', val)">
        <DialogContent class="sm:max-w-[460px]">
            <DialogHeader>
                <DialogTitle>Make Payment</DialogTitle>
                <DialogDescription>
                    Select payment option and agree to institutional terms before proceeding.
                </DialogDescription>
            </DialogHeader>
            <div v-if="invoice" class="space-y-4 py-2">
                <RadioGroup v-model="paymentOption" class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <RadioGroupItem :id="`${checkboxId}-full`" value="full" class="peer sr-only" />
                        <Label
                            :for="`${checkboxId}-full`"
                            class="flex flex-col items-center justify-between rounded-md border-2 border-muted bg-popover p-3 hover:bg-accent hover:text-accent-foreground peer-data-[state=checked]:border-primary [&:has([data-state=checked])]:border-primary cursor-pointer text-center"
                        >
                            <span class="mb-1 text-sm font-semibold">Pay Full Balance</span>
                            <span class="text-xs text-muted-foreground">Clear remaining balance</span>
                            <span class="mt-1.5 text-base font-bold font-mono">{{ formatCurrency(fullBalance) }}</span>
                        </Label>
                    </div>

                    <div v-if="canPayFeesOnly">
                        <RadioGroupItem :id="`${checkboxId}-fees-only`" value="fees_only" class="peer sr-only" />
                        <Label
                            :for="`${checkboxId}-fees-only`"
                            class="flex flex-col items-center justify-between rounded-md border-2 border-muted bg-popover p-3 hover:bg-accent hover:text-accent-foreground peer-data-[state=checked]:border-primary [&:has([data-state=checked])]:border-primary cursor-pointer text-center"
                        >
                            <span class="mb-1 text-sm font-semibold">Pay Fees Only</span>
                            <span class="text-xs text-muted-foreground">Excl. late fine (pay fine later)</span>
                            <span class="mt-1.5 text-base font-bold font-mono">{{ formatCurrency(feesRemaining) }}</span>
                        </Label>
                    </div>

                    <div v-if="canPayHalf">
                        <RadioGroupItem :id="`${checkboxId}-half`" value="half" class="peer sr-only" />
                        <Label
                            :for="`${checkboxId}-half`"
                            class="flex flex-col items-center justify-between rounded-md border-2 border-muted bg-popover p-3 hover:bg-accent hover:text-accent-foreground peer-data-[state=checked]:border-primary [&:has([data-state=checked])]:border-primary cursor-pointer text-center"
                        >
                            <span class="mb-1 text-sm font-semibold">
                                {{ invoice.type === 'hostel_fee' ? 'Pay 75% Installment' : 'Pay Installment' }}
                            </span>
                            <span class="text-xs text-muted-foreground">
                                {{ invoice.type === 'hostel_fee' ? '75% Upfront payment' : 'Mandatory Upfront' }}
                            </span>
                            <span class="mt-1.5 text-base font-bold font-mono">{{ formatCurrency(installmentAmount) }}</span>
                        </Label>
                    </div>
                </RadioGroup>

                <NoRefundPolicyAgreement
                    v-model="hasAgreedToPolicy"
                    :checkbox-id="checkboxId"
                    :effective-date="invoice?.session?.name ? `${invoice.session.name} Session` : 'Current Academic Session'"
                />
            </div>
            <DialogFooter>
                <Button variant="outline" @click="emit('update:open', false)">Cancel</Button>
                <Button type="submit" :disabled="!hasAgreedToPolicy || isSubmitting" @click="submitPayment">
                    {{ isSubmitting ? 'Processing...' : 'Proceed to Payment' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
