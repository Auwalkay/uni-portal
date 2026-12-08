<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import Swal from 'sweetalert2';
import { Plus, Edit, Layers, Info } from 'lucide-vue-next';

import SearchableSelect from '@/components/SearchableSelect.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';

interface FeeType {
    id: number;
    name: string;
}

interface Semester {
    id: string;
    name: string;
}

interface Faculty {
    id: string | number;
    name: string;
}

interface Department {
    id: string | number;
    faculty_id: string | number;
    name: string;
}

interface Program {
    id: string | number;
    department_id: string | number;
    name: string;
    type?: string;
}

export interface FeeRuleConfig {
    id?: number | null;
    fee_type_id?: number | string | null;
    amount?: number | string;
    semester_id?: string | null;
    faculty_id?: string | number | null;
    department_id?: string | number | null;
    program_id?: string | number | null;
    level?: string | null;
    entry_mode?: string | null;
    is_compulsory?: boolean;
    is_per_course?: boolean;
    is_milestone_fee?: boolean;
    milestone_type?: string | null;
}

const props = withDefaults(defineProps<{
    open: boolean;
    session: {
        id: string;
        name: string;
        semesters?: Semester[];
    };
    feeTypes: FeeType[];
    config?: FeeRuleConfig | null;
    faculties?: Faculty[];
    departments?: Department[];
    programs?: Program[];
    submitMode?: 'finance' | 'session';
}>(), {
    config: null,
    faculties: () => [],
    departments: () => [],
    programs: () => [],
    submitMode: 'finance',
});

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

const isEditing = computed(() => Boolean(props.config?.id));
const showScope = computed(() => props.submitMode === 'finance' && (props.faculties?.length ?? 0) > 0);
const isSubmitting = ref(false);

const form = ref({
    id: null as number | null,
    fee_type_id: '' as string | number,
    semester_id: 'all' as string,
    amount: 0 as number | string,
    faculty_id: 'all',
    department_id: 'all',
    program_id: 'all',
    level: '',
    entry_mode: 'all',
    is_compulsory: true,
    is_per_course: false,
    is_milestone_fee: false,
    milestone_type: '',
});

const syncFromConfig = () => {
    const cfg = props.config;
    if (cfg) {
        form.value = {
            id: cfg.id ?? null,
            fee_type_id: cfg.fee_type_id ?? (props.feeTypes[0]?.id ?? ''),
            semester_id: cfg.semester_id ? String(cfg.semester_id) : 'all',
            amount: cfg.amount ?? 0,
            faculty_id: cfg.faculty_id ? String(cfg.faculty_id) : 'all',
            department_id: cfg.department_id ? String(cfg.department_id) : 'all',
            program_id: cfg.program_id ? String(cfg.program_id) : 'all',
            level: cfg.level || '',
            entry_mode: cfg.entry_mode || 'all',
            is_compulsory: cfg.is_compulsory ?? true,
            is_per_course: Boolean(cfg.is_per_course),
            is_milestone_fee: Boolean(cfg.is_milestone_fee),
            milestone_type: cfg.milestone_type || '',
        };
    } else {
        form.value = {
            id: null,
            fee_type_id: props.feeTypes[0]?.id ?? '',
            semester_id: 'all',
            amount: 0,
            faculty_id: 'all',
            department_id: 'all',
            program_id: 'all',
            level: '',
            entry_mode: 'all',
            is_compulsory: true,
            is_per_course: false,
            is_milestone_fee: false,
            milestone_type: '',
        };
    }
};

watch(() => [props.open, props.config], ([isOpen]) => {
    if (isOpen) {
        syncFromConfig();
    }
}, { immediate: true });

const departmentById = computed(() => {
    const map = new Map<string, Department>();
    (props.departments || []).forEach(d => map.set(String(d.id), d));
    return map;
});

const programById = computed(() => {
    const map = new Map<string, Program>();
    (props.programs || []).forEach(p => map.set(String(p.id), p));
    return map;
});

const modalFeeTypeOptions = computed(() =>
    (props.feeTypes || []).map(t => ({ value: Number(t.id), label: t.name }))
);

const semesterOptions = computed(() => [
    { value: 'all', label: 'All Semesters (Global Session Fee)' },
    ...(props.session.semesters || []).map(s => ({ value: String(s.id), label: s.name })),
]);

const modalFacultyOptions = computed(() => [
    { value: 'all', label: 'All Faculties (University-wide)' },
    ...(props.faculties || []).map(f => ({ value: String(f.id), label: f.name })),
]);

const modalDepartmentOptions = computed(() => {
    let list = props.departments || [];
    if (form.value.faculty_id !== 'all') {
        list = list.filter(d => String(d.faculty_id) === String(form.value.faculty_id));
    }
    return [
        { value: 'all', label: 'All Departments (Faculty-wide)' },
        ...list.map(d => ({ value: String(d.id), label: d.name })),
    ];
});

const modalProgramOptions = computed(() => {
    let list = props.programs || [];
    if (form.value.department_id !== 'all') {
        list = list.filter(p => String(p.department_id) === String(form.value.department_id));
    } else if (form.value.faculty_id !== 'all') {
        const allowedDeptIds = new Set(
            (props.departments || [])
                .filter(d => String(d.faculty_id) === String(form.value.faculty_id))
                .map(d => String(d.id))
        );
        list = list.filter(p => allowedDeptIds.has(String(p.department_id)));
    }
    return [
        { value: 'all', label: 'All Programmes (Department-wide)' },
        ...list.map(p => ({
            value: String(p.id),
            label: p.type ? `[${p.type}] ${p.name}` : p.name,
        })),
    ];
});

const entryModeOptions = [
    { value: 'all', label: 'All Entry Modes & Tiers (Universal)' },
    { value: 'Undergraduate', label: 'General Undergraduate (All Entry Modes)' },
    { value: 'UTME', label: 'UTME (Undergraduate)' },
    { value: 'Direct Entry', label: 'Direct Entry (Undergraduate)' },
    { value: 'Transfer', label: 'Transfer (Undergraduate)' },
    { value: 'Postgraduate', label: 'General Postgraduate (All Tiers)' },
    { value: 'PGD', label: 'PGD (Postgraduate Diploma - All Programmes)' },
    { value: 'MSc', label: 'M.Sc / Academic Masters (All Programmes)' },
    { value: 'MBA', label: 'MBA (Master of Business Administration)' },
    { value: 'PhD', label: 'Ph.D / Doctorate (All Programmes)' },
];

const onFacultyChange = (val: string) => {
    form.value.faculty_id = val;
    if (val !== 'all' && form.value.department_id !== 'all') {
        const dept = departmentById.value.get(String(form.value.department_id));
        if (dept && String(dept.faculty_id) !== String(val)) {
            form.value.department_id = 'all';
            form.value.program_id = 'all';
        }
    }
};

const onDepartmentChange = (val: string) => {
    form.value.department_id = val;
    if (val !== 'all') {
        const dept = departmentById.value.get(String(val));
        if (dept) {
            form.value.faculty_id = String(dept.faculty_id);
        }
        if (form.value.program_id !== 'all') {
            const prog = programById.value.get(String(form.value.program_id));
            if (prog && String(prog.department_id) !== String(val)) {
                form.value.program_id = 'all';
            }
        }
    }
};

const onProgramChange = (val: string) => {
    form.value.program_id = val;
    if (val !== 'all') {
        const prog = programById.value.get(String(val));
        if (prog) {
            form.value.department_id = String(prog.department_id);
            const dept = departmentById.value.get(String(prog.department_id));
            if (dept) {
                form.value.faculty_id = String(dept.faculty_id);
            }
        }
        if (['PGD', 'MSc', 'MBA', 'PhD', 'Postgraduate'].includes(form.value.entry_mode)) {
            form.value.entry_mode = 'all';
        }
    }
};

const formatCurrency = (amount: number | string) => {
    return new Intl.NumberFormat('en-NG', {
        style: 'currency',
        currency: 'NGN',
        minimumFractionDigits: 0,
    }).format(Number(amount || 0));
};

const submit = () => {
    isSubmitting.value = true;
    const semesterId = form.value.semester_id === 'all' || !form.value.semester_id ? null : form.value.semester_id;

    if (props.submitMode === 'session') {
        router.post(
            route('admin.sessions.fees.store', props.session.id),
            {
                id: form.value.id,
                fee_type_id: form.value.fee_type_id,
                amount: form.value.amount,
                semester_id: semesterId,
                is_per_course: form.value.is_per_course,
            },
            {
                onSuccess: () => {
                    emit('update:open', false);
                    Swal.fire('Saved', 'Fee configuration saved.', 'success');
                },
                onError: (err) => {
                    const message = Object.values(err)[0] || 'Failed to save fee configuration';
                    Swal.fire({ icon: 'error', title: 'Error', text: String(message), toast: true, position: 'top-end', showConfirmButton: false, timer: 3000 });
                },
                onFinish: () => {
                    isSubmitting.value = false;
                },
            }
        );
        return;
    }

    const payload = {
        session_id: props.session.id,
        fee_type_id: form.value.fee_type_id,
        semester_id: semesterId,
        amount: form.value.amount,
        faculty_id: form.value.faculty_id === 'all' || !form.value.faculty_id ? null : form.value.faculty_id,
        department_id: form.value.department_id === 'all' || !form.value.department_id ? null : form.value.department_id,
        program_id: form.value.program_id === 'all' || !form.value.program_id ? null : form.value.program_id,
        entry_mode: form.value.entry_mode === 'all' || !form.value.entry_mode ? null : form.value.entry_mode,
        level: form.value.level && form.value.level.trim() ? form.value.level.trim() : null,
        is_compulsory: form.value.is_compulsory,
        is_per_course: form.value.is_per_course,
        is_milestone_fee: form.value.is_milestone_fee,
        milestone_type: form.value.is_milestone_fee && form.value.milestone_type ? form.value.milestone_type : null,
    };

    const onError = (err: Record<string, string>) => {
        const message = Object.values(err)[0] || 'Failed to save fee rule';
        Swal.fire({ icon: 'error', title: 'Error', text: String(message), toast: true, position: 'top-end', showConfirmButton: false, timer: 3000 });
    };

    if (isEditing.value && form.value.id) {
        router.put(route('admin.finance.fee_configurations.update', form.value.id), payload, {
            onSuccess: () => {
                emit('update:open', false);
                Swal.fire({ icon: 'success', title: 'Success', text: 'Fee Rule updated successfully', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000 });
            },
            onError,
            onFinish: () => {
                isSubmitting.value = false;
            },
        });
    } else {
        router.post(route('admin.finance.fee_configurations.store'), payload, {
            onSuccess: () => {
                emit('update:open', false);
                Swal.fire({ icon: 'success', title: 'Success', text: 'Fee Rule created successfully', toast: true, position: 'top-end', showConfirmButton: false, timer: 3000 });
            },
            onError,
            onFinish: () => {
                isSubmitting.value = false;
            },
        });
    }
};
</script>

<template>
    <Dialog :open="open" @update:open="emit('update:open', $event)">
        <DialogContent class="sm:max-w-2xl max-h-[92vh] overflow-y-auto">
            <DialogHeader>
                <DialogTitle class="flex items-center gap-2 text-lg font-bold">
                    <Plus v-if="!isEditing" class="w-5 h-5 text-indigo-600" />
                    <Edit v-else class="w-5 h-5 text-indigo-600" />
                    {{ isEditing ? 'Edit Fee Rule' : 'New Fee Rule' }}
                </DialogTitle>
                <DialogDescription>
                    Configure how fees are applied for academic session: <strong>{{ session.name }}</strong>
                </DialogDescription>
            </DialogHeader>

            <div class="grid gap-4 py-2">
                <!-- Fee Type & Amount -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="grid gap-1.5">
                        <Label class="text-xs font-semibold">Fee Type *</Label>
                        <SearchableSelect
                            :model-value="form.fee_type_id"
                            @update:model-value="(v) => form.fee_type_id = Number(v)"
                            :options="modalFeeTypeOptions"
                            placeholder="Select fee type"
                            search-placeholder="Search fee type..."
                            :disabled="isEditing && submitMode === 'finance'"
                            trigger-class="h-9 w-full"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label class="text-xs font-semibold">Amount (₦) *</Label>
                        <div class="relative">
                            <span class="absolute left-3 top-2 text-sm font-semibold text-zinc-500">₦</span>
                            <Input
                                type="number"
                                step="0.01"
                                class="pl-8 h-9 font-semibold text-zinc-900 dark:text-zinc-100"
                                v-model="form.amount"
                                placeholder="0.00"
                                min="0"
                            />
                        </div>
                        <p class="text-xs font-medium text-emerald-600 dark:text-emerald-400" v-if="form.amount">
                            {{ formatCurrency(form.amount) }} {{ form.is_per_course ? 'per registered course' : '' }}
                        </p>
                    </div>
                </div>

                <!-- Target Semester -->
                <div class="grid gap-1.5">
                    <Label class="text-xs font-semibold">Target Semester (Optional)</Label>
                    <SearchableSelect
                        :model-value="form.semester_id"
                        @update:model-value="(v) => form.semester_id = String(v)"
                        :options="semesterOptions"
                        placeholder="All Semesters (Global Session Fee)"
                        search-placeholder="Search semester..."
                        trigger-class="h-9 w-full"
                    />
                    <p class="text-[11px] text-zinc-500">
                        Select <strong>Summer Semester</strong> to apply specifically to summer course registrations.
                    </p>
                </div>

                <!-- Target Scope Box (Finance mode) -->
                <div v-if="showScope" class="p-4 border border-zinc-200 dark:border-zinc-800 rounded-lg bg-zinc-50/70 dark:bg-zinc-900/40 space-y-3.5">
                    <div class="flex items-center justify-between pb-1 border-b border-zinc-200/80 dark:border-zinc-800">
                        <div class="flex items-center gap-1.5">
                            <Layers class="w-4 h-4 text-indigo-600 dark:text-indigo-400" />
                            <h4 class="text-xs font-bold uppercase tracking-wider text-zinc-800 dark:text-zinc-200">
                                Target Scope Hierarchy
                            </h4>
                        </div>
                        <span class="text-[11px] text-zinc-500 bg-zinc-200/60 dark:bg-zinc-800 px-2 py-0.5 rounded-full">
                            Leave at "All" for broader scope
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="grid gap-1.5">
                            <Label class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Faculty</Label>
                            <SearchableSelect
                                :model-value="form.faculty_id || 'all'"
                                @update:model-value="onFacultyChange"
                                :options="modalFacultyOptions"
                                placeholder="All Faculties (University-wide)"
                                search-placeholder="Search faculty..."
                                trigger-class="h-9 w-full"
                            />
                        </div>

                        <div class="grid gap-1.5">
                            <Label class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Department</Label>
                            <SearchableSelect
                                :model-value="form.department_id || 'all'"
                                @update:model-value="onDepartmentChange"
                                :options="modalDepartmentOptions"
                                placeholder="All Departments (Faculty-wide)"
                                search-placeholder="Search department..."
                                trigger-class="h-9 w-full"
                            />
                        </div>
                    </div>

                    <div class="grid gap-1.5">
                        <Label class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Programme (Optional Specific Course)</Label>
                        <SearchableSelect
                            :model-value="form.program_id || 'all'"
                            @update:model-value="onProgramChange"
                            :options="modalProgramOptions"
                            placeholder="All Programmes (Department / Faculty-wide)"
                            search-placeholder="Search programme..."
                            trigger-class="h-9 w-full"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-0.5">
                        <div class="grid gap-1.5">
                            <Label class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Degree Tier / Entry Mode</Label>
                            <SearchableSelect
                                :model-value="form.entry_mode || 'all'"
                                @update:model-value="(v) => form.entry_mode = String(v)"
                                :options="entryModeOptions"
                                placeholder="All Entry Modes & Tiers"
                                search-placeholder="Search entry mode or tier..."
                                trigger-class="h-9 w-full"
                            />
                        </div>
                        <div class="grid gap-1.5">
                            <Label class="text-xs font-medium text-zinc-700 dark:text-zinc-300">Academic Level (Optional)</Label>
                            <Input
                                v-model="form.level"
                                placeholder="e.g. 100, 200 (or leave blank for all)"
                                class="h-9"
                            />
                        </div>
                    </div>

                    <div class="p-2.5 bg-indigo-50/70 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/60 rounded-md flex items-start gap-2 text-xs text-indigo-900 dark:text-indigo-300">
                        <Info class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0 mt-0.5" />
                        <div class="text-[11px] leading-relaxed">
                            <span class="font-semibold text-indigo-950 dark:text-indigo-200">Tier Pricing:</span>
                            Leave <em>Programme</em> at "All" and select a Degree Tier (e.g. <code class="px-1 py-0.5 bg-indigo-100 dark:bg-indigo-900 rounded font-mono text-[10px]">Undergraduate</code>, <code class="px-1 py-0.5 bg-indigo-100 dark:bg-indigo-900 rounded font-mono text-[10px]">PGD</code>, <code class="px-1 py-0.5 bg-indigo-100 dark:bg-indigo-900 rounded font-mono text-[10px]">M.Sc</code>) to apply across all matching programmes.
                        </div>
                    </div>
                </div>

                <!-- Options & Milestones -->
                <div class="space-y-3 pt-1">
                    <div class="flex items-start space-x-2.5 border p-3 rounded-md bg-purple-50/40 dark:bg-purple-950/20 border-purple-200/70">
                        <Checkbox id="fee-rule-per-course" v-model:checked="form.is_per_course" class="mt-0.5" />
                        <div class="grid gap-0.5">
                            <Label for="fee-rule-per-course" class="text-xs font-semibold cursor-pointer">Charge Per Registered Course (Summer / Per-Course Fee)</Label>
                            <p class="text-[11px] text-zinc-500">Enable for Summer Semesters so per-course cost = rate × number of courses selected by student.</p>
                        </div>
                    </div>

                    <template v-if="showScope">
                        <div class="flex items-center space-x-2.5">
                            <Checkbox id="fee-rule-compulsory" v-model:checked="form.is_compulsory" />
                            <Label for="fee-rule-compulsory" class="text-xs font-medium cursor-pointer">Is Compulsory Fee?</Label>
                        </div>
                        <div class="flex items-center space-x-2.5">
                            <Checkbox id="fee-rule-milestone" v-model:checked="form.is_milestone_fee" />
                            <Label for="fee-rule-milestone" class="text-xs font-medium cursor-pointer">
                                Unbundled Postgraduate Milestone Fee (Bench, Practicum, Defense, Extension)
                            </Label>
                        </div>
                        <div v-if="form.is_milestone_fee" class="grid gap-1.5 pl-6 pt-1">
                            <Label class="text-xs">Milestone Trigger Stage</Label>
                            <Select :model-value="form.milestone_type || undefined" @update:model-value="(v) => form.milestone_type = v as string">
                                <SelectTrigger class="h-9"><SelectValue placeholder="Select Milestone Stage" /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="bench_fee">Research Bench / Laboratory Fee</SelectItem>
                                    <SelectItem value="practicum_fee">Executive Practicum / Field Attachment Fee</SelectItem>
                                    <SelectItem value="defense_fee">External Viva Voce / Dissertation Defense Fee</SelectItem>
                                    <SelectItem value="extension_fee">Programme Extension / Renewal Fee</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </template>
                </div>
            </div>

            <DialogFooter class="pt-3 border-t border-zinc-200 dark:border-zinc-800 flex items-center justify-end gap-2">
                <Button variant="outline" @click="emit('update:open', false)">Cancel</Button>
                <Button @click="submit" :disabled="isSubmitting" class="bg-indigo-600 hover:bg-indigo-700 text-white font-medium shadow-xs">
                    {{ isSubmitting ? 'Saving...' : 'Save Fee Rule' }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
