<script setup lang="ts">
import AdminLayout from '@/layouts/AdminLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { route } from 'ziggy-js';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { 
    Calendar, Clock, Plus, Search, Trash2, Edit3, ShieldAlert, 
    FileText, CheckCircle, Eye, CalendarRange, QrCode, Sparkles, ArrowRight, Layers,
    Upload, Download, Users, UserCheck, Lock, Unlock
} from 'lucide-vue-next';
import { format } from 'date-fns';
import { ref, computed, watch } from 'vue';
import Swal from 'sweetalert2';

interface Props {
    exams?: any[];
    sessions: any[];
    semesters: any[];
    departments: any[];
    courses: any[];
    canManageExams?: boolean;
    canCreateExams?: boolean;
    enableExamCardDownload?: boolean;
    enforceAttendanceForDocket?: boolean;
    attendanceMinPercentage?: number;
}

const props = defineProps<Props>();

// Search & Filter State for Exercise Cards
const searchQuery = ref('');
const filterSessionId = ref('');
const filterSemesterId = ref('');

const filteredExams = computed(() => {
    let list = props.exams || [];
    if (filterSessionId.value) {
        list = list.filter(e => e.session_id === filterSessionId.value);
    }
    if (filterSemesterId.value) {
        list = list.filter(e => e.semester_id === filterSemesterId.value);
    }
    if (searchQuery.value.trim()) {
        const q = searchQuery.value.toLowerCase();
        list = list.filter(e => 
            (e.title && e.title.toLowerCase().includes(q)) ||
            (e.session?.name && e.session.name.toLowerCase().includes(q)) ||
            (e.semester?.name && e.semester.name.toLowerCase().includes(q))
        );
    }
    return list;
});

// Dropdown Options
const sessionFilterOptions = computed(() => [
    { value: '', label: 'All Academic Sessions' },
    ...(props.sessions || []).map(s => ({ value: s.id, label: s.name }))
]);

const semesterFilterOptions = computed(() => {
    let list = props.semesters || [];
    if (filterSessionId.value) {
        list = list.filter(s => s.session_id === filterSessionId.value);
    }
    return [
        { value: '', label: 'All Semesters' },
        ...list.map(sem => ({ value: sem.id, label: sem.name }))
    ];
});

const exerciseSemesterOptions = computed(() => {
    let list = props.semesters || [];
    if (exerciseForm.session_id) {
        list = list.filter(s => s.session_id === exerciseForm.session_id);
    }
    return list.map(sem => ({ value: sem.id, label: sem.name }));
});

const sessionModalOptions = computed(() => [
    ...(props.sessions || []).map(s => ({ value: s.id, label: s.name }))
]);

const examTypeOptions = [
    { value: '', label: 'General / Main Semester' },
    { value: 'final', label: 'Final Exam' },
    { value: 'mid_term', label: 'Mid-Term Exam' },
    { value: 'cbt', label: 'Computer Based Test (CBT)' },
    { value: 'resit', label: 'Resit / Make-up Exam' },
];

// Exercise Modal State
const isExerciseModalOpen = ref(false);
const isEditingExercise = ref(false);
const editingExerciseId = ref<string | null>(null);

const exerciseForm = useForm({
    title: '',
    session_id: '',
    semester_id: '',
    exam_type: '',
    start_date: '',
    end_date: '',
    instructions: '',
});

const generatedExerciseTitle = computed(() => {
    const sess = (props.sessions || []).find(s => s.id === exerciseForm.session_id);
    const sem = (props.semesters || []).find(s => s.id === exerciseForm.semester_id);
    if (!sess && !sem) return 'Select Session & Semester';
    const semName = sem?.name || '';
    const semLabel = semName.toLowerCase().includes('semester') ? semName : (semName ? `${semName} Semester` : '');
    return `${sess?.name || ''} ${semLabel} Examinations`.trim();
});

const openCreateExerciseModal = () => {
    isEditingExercise.value = false;
    editingExerciseId.value = null;
    exerciseForm.reset();
    exerciseForm.clearErrors();
    exerciseForm.session_id = filterSessionId.value || props.sessions[0]?.id || '';
    const filtered = (props.semesters || []).filter(s => s.session_id === exerciseForm.session_id);
    exerciseForm.semester_id = filtered[0]?.id || props.semesters[0]?.id || '';
    exerciseForm.exam_type = '';
    isExerciseModalOpen.value = true;
};

const openEditExerciseModal = (exam: any) => {
    isEditingExercise.value = true;
    editingExerciseId.value = exam.id;
    exerciseForm.title = exam.title || '';
    exerciseForm.session_id = exam.session_id || '';
    exerciseForm.semester_id = exam.semester_id || '';
    exerciseForm.exam_type = exam.exam_type || '';
    exerciseForm.start_date = exam.start_date ? exam.start_date.substring(0, 10) : '';
    exerciseForm.end_date = exam.end_date ? exam.end_date.substring(0, 10) : '';
    exerciseForm.instructions = exam.instructions || '';
    isExerciseModalOpen.value = true;
};

const submitExercise = () => {
    if (isEditingExercise.value && editingExerciseId.value) {
        exerciseForm.put(route('admin.exams.exercises.update', editingExerciseId.value), {
            onSuccess: () => {
                isExerciseModalOpen.value = false;
                exerciseForm.reset();
            },
        });
    } else {
        exerciseForm.post(route('admin.exams.exercises.store'), {
            onSuccess: () => {
                isExerciseModalOpen.value = false;
                exerciseForm.reset();
            },
        });
    }
};

const deleteExercise = (examId: string) => {
    if (confirm('Are you sure you want to delete this examination exercise and its associated paper slots?')) {
        router.delete(route('admin.exams.exercises.destroy', examId));
    }
};

// Import Timetable Modal State & Handlers
const isImportModalOpen = ref(false);
const importForm = useForm({
    session_id: '',
    semester_id: '',
    exam_id: '',
    file: null as File | null,
});

const importExerciseOptions = computed(() => {
    return (props.exams || []).map((ex: any) => ({
        value: ex.id,
        label: `${ex.title}${ex.session?.name ? ` (${ex.session.name}${ex.semester?.name ? ` - ${ex.semester.name}` : ''})` : ''}`,
    }));
});

const selectedImportExercise = computed(() => {
    return (props.exams || []).find((ex: any) => ex.id === importForm.exam_id) || null;
});

watch(() => importForm.exam_id, (newExamId) => {
    const ex = (props.exams || []).find((e: any) => e.id === newExamId);
    importForm.session_id = ex?.session_id || '';
    importForm.semester_id = ex?.semester_id || '';
});

const openImportModal = () => {
    const firstMatch = (props.exams || []).find(
        (ex: any) =>
            (!filterSessionId.value || ex.session_id === filterSessionId.value) &&
            (!filterSemesterId.value || ex.semester_id === filterSemesterId.value)
    ) || props.exams?.[0] || null;

    importForm.exam_id = firstMatch?.id || '';
    importForm.session_id = firstMatch?.session_id || '';
    importForm.semester_id = firstMatch?.semester_id || '';
    importForm.file = null;
    isImportModalOpen.value = true;
};

const submitImport = () => {
    if (!importForm.exam_id || !importForm.file) {
        Swal.fire({ icon: 'warning', title: 'Missing Data', text: 'Please select an examination exercise and a schedule file.' });
        return;
    }
    importForm.post(route('admin.exams.import'), {
        onSuccess: (page) => {
            isImportModalOpen.value = false;
            importForm.reset();
            const flash = (page.props as any).flash;
            if (flash?.warning) {
                Swal.fire({ title: 'Import Warning', html: flash.warning, icon: 'warning', confirmButtonColor: '#F59E0B' });
            } else {
                Swal.fire({ title: 'Import Complete', text: flash?.success || 'Exam timetable imported successfully.', icon: 'success', confirmButtonColor: '#10B981' });
            }
        },
        onError: (err) => {
            Swal.fire({ title: 'Import Failed', text: Object.values(err).flat().join('\n') || 'Please check the file and try again.', icon: 'error', confirmButtonColor: '#EF4444' });
        }
    });
};

const downloadTemplate = () => {
    window.location.href = route('admin.exams.template');
};

const globalDocketEnabled = ref<boolean>(props.enableExamCardDownload ?? true);
const isSavingGlobalDocket = ref(false);

const toggleGlobalDocket = () => {
    isSavingGlobalDocket.value = true;
    const nextState = !globalDocketEnabled.value;
    router.post(
        route('admin.exams.toggle_global_docket'),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                globalDocketEnabled.value = nextState;
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2500,
                    icon: 'success',
                    title: nextState ? 'Student Exam Docket Access Enabled' : 'Student Exam Docket Access Disabled',
                });
            },
            onFinish: () => {
                isSavingGlobalDocket.value = false;
            },
        }
    );
};

const globalAttendanceEnabled = ref<boolean>(Boolean(props.enforceAttendanceForDocket));
const globalAttendanceMinPct = ref<number>(props.attendanceMinPercentage ?? 75);
const isSavingGlobalAttendance = ref(false);

const toggleGlobalAttendance = () => {
    isSavingGlobalAttendance.value = true;
    const nextState = !globalAttendanceEnabled.value;
    router.post(
        route('admin.exams.toggle_global_attendance'),
        {
            enabled: nextState,
            min_percentage: globalAttendanceMinPct.value,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                globalAttendanceEnabled.value = nextState;
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2500,
                    icon: 'success',
                    title: nextState ? 'Global Attendance Clearance Enabled' : 'Global Attendance Clearance Disabled',
                });
            },
            onFinish: () => {
                isSavingGlobalAttendance.value = false;
            },
        }
    );
};

const toggleDocketDownload = (exam: any) => {
    router.post(
        route('admin.exams.exercises.toggle_docket', exam.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2500,
                    icon: 'success',
                    title: exam.docket_printing_enabled ? 'Exam Card Download Disabled' : 'Exam Card Download Enabled',
                });
            },
        }
    );
};

const toggleExamAttendance = (exam: any) => {
    router.post(
        route('admin.exams.exercises.toggle_attendance', exam.id),
        {
            min_attendance_percentage: exam.min_attendance_percentage ?? globalAttendanceMinPct.value ?? 75,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 2500,
                    icon: 'success',
                    title: exam.enforce_attendance_clearance ? 'Attendance Clearance Disabled' : 'Attendance Clearance Enabled',
                });
            },
        }
    );
};

const breadcrumbs = [
    { title: 'Academic Management', href: '#' },
    { title: 'Examination Exercises', href: route('admin.exams.index') },
];
</script>

<template>
    <Head title="Examination Exercises" />

    <AdminLayout :breadcrumbs="breadcrumbs">
        <div class="p-6 md:p-8 space-y-8 w-full max-w-7xl mx-auto">
            
            <!-- Sleek Top Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-2 border-b border-slate-200 dark:border-slate-800">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-slate-100 flex items-center gap-3">
                        <Layers class="w-8 h-8 text-indigo-600 dark:text-indigo-400 shrink-0" />
                        Examination Exercises
                    </h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mt-1 font-normal">
                        Manage major examination events. Click an exercise card to view paper slots, hall venues, invigilators, and malpractice records.
                    </p>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    <Button 
                        v-if="props.canCreateExams" 
                        class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold gap-2 text-xs h-10 px-5 rounded-xl shadow-sm transition-all" 
                        @click="openCreateExerciseModal"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Create Exercise</span>
                    </Button>

                    <Button 
                        v-if="props.canCreateExams"
                        variant="outline"
                        class="border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-900 text-slate-700 dark:text-slate-200 font-medium gap-2 text-xs h-10 px-4 rounded-xl transition-all"
                        @click="openImportModal"
                    >
                        <Upload class="w-4 h-4 text-indigo-600 dark:text-indigo-400" />
                        <span>Import Schedule</span>
                    </Button>

                    <Button 
                        variant="outline"
                        class="border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-900 text-slate-700 dark:text-slate-200 font-medium gap-2 text-xs h-10 px-4 rounded-xl transition-all" 
                        @click="router.visit(route('admin.exams.courses.students'))"
                    >
                        <Users class="w-4 h-4 text-indigo-600 dark:text-indigo-400" />
                        <span>Course Enrolments</span>
                    </Button>

                    <Button 
                        variant="outline"
                        class="border-slate-200 dark:border-slate-800 hover:bg-slate-50 dark:hover:bg-slate-900 text-slate-700 dark:text-slate-200 font-medium gap-2 text-xs h-10 px-4 rounded-xl transition-all" 
                        @click="router.visit(route('admin.exams.scanner'))"
                    >
                        <QrCode class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                        <span>QR Scanner</span>
                    </Button>
                </div>
            </div>

            <!-- Exam Officer Global Clearance Bar -->
            <div
                v-if="props.canManageExams"
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-white dark:bg-slate-900 px-5 py-3.5 shadow-xs"
            >
                <div class="flex items-center gap-3">
                    <div class="flex h-9 w-9 items-center justify-center rounded-xl bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-400">
                        <UserCheck class="h-4.5 w-4.5" />
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-900 dark:text-slate-100">
                            Global Lecture Attendance Clearance (All Exam Cards)
                        </p>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Require minimum lecture attendance across all examination exercises, or toggle per exercise below.
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <Button
                        type="button"
                        size="sm"
                        :disabled="isSavingGlobalDocket"
                        :variant="globalDocketEnabled ? 'default' : 'destructive'"
                        :class="[
                            'h-8 text-xs font-semibold rounded-lg gap-1.5',
                            globalDocketEnabled
                                ? 'bg-indigo-600 hover:bg-indigo-700 text-white'
                                : ''
                        ]"
                        @click="toggleGlobalDocket"
                    >
                        <Unlock v-if="globalDocketEnabled" class="w-3.5 h-3.5" />
                        <Lock v-else class="w-3.5 h-3.5" />
                        <span>{{ globalDocketEnabled ? 'Exam Docket Access: Enabled' : 'Exam Docket Access: Disabled' }}</span>
                    </Button>
                    <div class="flex items-center gap-1.5">
                        <Label for="global_att_min" class="text-[11px] text-slate-500">Min %</Label>
                        <Input
                            id="global_att_min"
                            v-model.number="globalAttendanceMinPct"
                            type="number"
                            min="1"
                            max="100"
                            class="h-8 w-16 text-xs text-center"
                        />
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        :disabled="isSavingGlobalAttendance"
                        :variant="globalAttendanceEnabled ? 'default' : 'outline'"
                        :class="[
                            'h-8 text-xs font-semibold rounded-lg gap-1.5',
                            globalAttendanceEnabled
                                ? 'bg-emerald-600 hover:bg-emerald-700 text-white'
                                : 'border-slate-200 dark:border-slate-700'
                        ]"
                        @click="toggleGlobalAttendance"
                    >
                        <UserCheck class="w-3.5 h-3.5" />
                        <span>{{ globalAttendanceEnabled ? `Global Attendance: ON (${globalAttendanceMinPct}%)` : 'Global Attendance: OFF' }}</span>
                    </Button>
                </div>
            </div>

            <!-- Clean Toolbar Filters & Search -->
            <div class="bg-slate-50/70 dark:bg-slate-900/50 p-3.5 rounded-2xl border border-slate-200/80 dark:border-slate-800/80 flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full md:w-auto">
                    <SearchableSelect
                        v-model="filterSessionId"
                        :items="sessionFilterOptions"
                        placeholder="All Academic Sessions"
                        search-placeholder="Search session..."
                        trigger-class="h-9 text-xs rounded-lg bg-white dark:bg-slate-900"
                    />
                    <SearchableSelect
                        v-model="filterSemesterId"
                        :items="semesterFilterOptions"
                        placeholder="All Semesters"
                        search-placeholder="Search semester..."
                        trigger-class="h-9 text-xs rounded-lg bg-white dark:bg-slate-900"
                    />
                </div>

                <div class="relative w-full md:w-80">
                    <Input 
                        v-model="searchQuery" 
                        placeholder="Search exercises..." 
                        class="pl-9 h-9 text-xs rounded-lg bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-800 focus-visible:ring-indigo-500"
                    />
                    <Search class="absolute left-3 top-2.5 w-3.5 h-3.5 text-slate-400" />
                </div>
            </div>

            <!-- Examination Exercises Cards Grid -->
            <div v-if="filteredExams.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                <Card 
                    v-for="exam in filteredExams" 
                    :key="exam.id"
                    class="group border border-slate-200/80 dark:border-slate-800/80 shadow-xs hover:shadow-md bg-white dark:bg-slate-900 hover:border-indigo-400 dark:hover:border-indigo-600 transition-all duration-200 flex flex-col justify-between rounded-2xl overflow-hidden"
                >
                    <CardContent class="p-6 space-y-5">
                        <!-- Top Metadata & Title -->
                        <div class="space-y-3">
                            <div class="flex items-center gap-2 flex-wrap">
                                <Badge class="bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800 text-[11px] font-semibold px-2.5 py-0.5 rounded-md">
                                    {{ exam.session?.name || 'Academic Session' }}
                                </Badge>
                                <Badge class="bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700 text-[11px] font-semibold px-2.5 py-0.5 rounded-md">
                                    {{ exam.semester?.name || 'Semester' }}
                                </Badge>
                                <Badge v-if="exam.exam_type" variant="outline" class="text-[10px] font-medium capitalize text-slate-500 border-slate-200 dark:border-slate-800">
                                    {{ exam.exam_type.replace('_', ' ') }}
                                </Badge>
                            </div>

                            <h3 class="font-bold text-slate-900 dark:text-slate-100 text-lg leading-snug group-hover:text-indigo-600 dark:group-hover:text-indigo-400 transition-colors line-clamp-2">
                                {{ exam.title }}
                            </h3>
                        </div>

                        <!-- Info Grid -->
                        <div class="grid grid-cols-2 gap-3 pt-3 border-t border-slate-100 dark:border-slate-800 text-xs">
                            <div class="space-y-1">
                                <span class="text-slate-400 font-medium text-[11px]">Duration</span>
                                <p class="font-semibold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                                    <Calendar class="w-3.5 h-3.5 text-indigo-500 shrink-0" />
                                    <span>
                                        {{ exam.start_date ? format(new Date(exam.start_date), 'MMM dd') : 'TBD' }} - 
                                        {{ exam.end_date ? format(new Date(exam.end_date), 'MMM dd, yyyy') : 'TBD' }}
                                    </span>
                                </p>
                            </div>

                            <div class="space-y-1">
                                <span class="text-slate-400 font-medium text-[11px]">Paper Slots</span>
                                <p class="font-semibold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                                    <FileText class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                                    <span>{{ exam.schedules_count || 0 }} Scheduled</span>
                                </p>
                            </div>
                        </div>

                        <!-- Status Bar -->
                        <div class="flex items-center justify-between pt-2 text-xs">
                            <span class="text-slate-400 text-[11px]">Status</span>
                            <div class="flex items-center gap-1.5">
                                <span :class="['w-2 h-2 rounded-full', exam.is_published ? 'bg-emerald-500' : 'bg-amber-500']"></span>
                                <span :class="['text-xs font-semibold', exam.is_published ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400']">
                                    {{ exam.is_published ? 'Published' : 'Draft' }}
                                </span>
                            </div>
                        </div>

                        <!-- Exam Officer Quick Controls: Exam Card Download & Attendance Clearance -->
                        <div v-if="props.canManageExams" class="pt-3 border-t border-slate-100 dark:border-slate-800 grid grid-cols-2 gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                :class="[
                                    'h-8 text-[11px] font-semibold rounded-lg gap-1.5 justify-center',
                                    exam.docket_printing_enabled
                                        ? 'border-emerald-300 bg-emerald-50/70 text-emerald-700 hover:bg-emerald-100 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300'
                                        : 'border-rose-300 bg-rose-50/70 text-rose-700 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300'
                                ]"
                                @click="toggleDocketDownload(exam)"
                                :title="exam.docket_printing_enabled ? 'Click to disable student Exam Card downloads for this exercise' : 'Click to enable student Exam Card downloads for this exercise'"
                            >
                                <Unlock v-if="exam.docket_printing_enabled" class="w-3 h-3 shrink-0" />
                                <Lock v-else class="w-3 h-3 shrink-0" />
                                <span class="truncate">{{ exam.docket_printing_enabled ? 'Card: Enabled' : 'Card: Disabled' }}</span>
                            </Button>

                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                :class="[
                                    'h-8 text-[11px] font-semibold rounded-lg gap-1.5 justify-center',
                                    exam.enforce_attendance_clearance
                                        ? 'border-indigo-300 bg-indigo-50/70 text-indigo-700 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-300'
                                        : 'border-slate-200 bg-slate-50/70 text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800/40 dark:text-slate-300'
                                ]"
                                @click="toggleExamAttendance(exam)"
                                :title="exam.enforce_attendance_clearance ? 'Click to disable lecture attendance clearance for this exercise' : 'Click to enable lecture attendance clearance for this exercise'"
                            >
                                <UserCheck class="w-3 h-3 shrink-0" />
                                <span class="truncate">
                                    {{ exam.enforce_attendance_clearance ? `Att: On (${exam.min_attendance_percentage ?? 75}%)` : 'Att: Off' }}
                                </span>
                            </Button>
                        </div>
                    </CardContent>

                    <!-- Card Actions Footer -->
                    <div class="px-6 py-3.5 bg-slate-50/80 dark:bg-slate-950/60 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2 text-xs">
                        <Button 
                            size="sm" 
                            class="h-8 text-xs bg-indigo-600 hover:bg-indigo-700 text-white font-semibold rounded-lg shadow-xs px-4 gap-1.5 transition-all"
                            @click="router.visit(route('admin.exams.exercises.show', exam.id))"
                        >
                            <Eye class="w-3.5 h-3.5" />
                            <span>{{ props.canManageExams ? 'Manage Exercise' : 'View Timetable' }}</span>
                            <ArrowRight class="w-3 h-3 ml-0.5 opacity-70" />
                        </Button>

                        <div v-if="props.canManageExams" class="flex items-center gap-1">
                            <Button 
                                size="sm" 
                                variant="ghost" 
                                class="h-8 w-8 p-0 text-slate-400 hover:text-indigo-600 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 rounded-lg"
                                @click="openEditExerciseModal(exam)"
                                title="Edit Exercise"
                            >
                                <Edit3 class="w-3.5 h-3.5" />
                            </Button>

                            <Button 
                                size="sm" 
                                variant="ghost" 
                                class="h-8 w-8 p-0 text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/40 rounded-lg"
                                @click="deleteExercise(exam.id)"
                                title="Delete Exercise"
                            >
                                <Trash2 class="w-3.5 h-3.5" />
                            </Button>
                        </div>
                    </div>
                </Card>
            </div>

            <!-- Empty State -->
            <div v-else class="p-12 text-center bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-200 dark:border-slate-800 space-y-4 shadow-xs">
                <div class="w-14 h-14 mx-auto rounded-full bg-indigo-50 dark:bg-indigo-950/50 flex items-center justify-center text-indigo-600 dark:text-indigo-400">
                    <CalendarRange class="w-7 h-7" />
                </div>
                <div class="max-w-md mx-auto space-y-1">
                    <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">
                        No Examination Exercises Found
                    </h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                        Create an exercise event (e.g. 2025/2026 First Semester Main Examinations) to organize timetable paper slots and venues.
                    </p>
                </div>
                <div class="pt-2">
                    <Button v-if="props.canCreateExams" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold text-xs gap-2 rounded-xl h-9 px-4" @click="openCreateExerciseModal">
                        <Plus class="w-4 h-4" /> Create First Exercise
                    </Button>
                </div>
            </div>

        </div>

        <!-- Create / Edit Examination Exercise Modal -->
        <Dialog v-model:open="isExerciseModalOpen">
            <DialogContent class="sm:max-w-[500px] rounded-2xl">
                <DialogHeader class="border-b pb-3">
                    <DialogTitle class="flex items-center gap-2 text-slate-900 dark:text-slate-100 font-bold text-base">
                        <CalendarRange class="w-4.5 h-4.5 text-indigo-600" /> 
                        {{ isEditingExercise ? 'Edit Examination Exercise' : 'Create Examination Exercise' }}
                    </DialogTitle>
                    <DialogDescription class="text-xs text-slate-500">
                        Set up main semester examination exercise metadata.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="submitExercise" class="space-y-4 py-2 text-xs">
                    <div class="rounded-lg border border-indigo-200/80 bg-indigo-50/60 px-3 py-2.5 dark:border-indigo-900/60 dark:bg-indigo-950/30">
                        <span class="block text-[10px] font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-400">
                            System-Generated Exercise Title
                        </span>
                        <span class="mt-0.5 block text-sm font-bold text-slate-900 dark:text-slate-100">
                            {{ generatedExerciseTitle }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Academic Session *</Label>
                            <SearchableSelect
                                v-model="exerciseForm.session_id"
                                :items="sessionModalOptions"
                                placeholder="Select Session"
                                search-placeholder="Search session..."
                                trigger-class="h-9 text-xs rounded-lg border-slate-200 dark:border-slate-800"
                            />
                            <p v-if="exerciseForm.errors.session_id" class="text-red-500 text-[11px]">{{ exerciseForm.errors.session_id }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Semester *</Label>
                            <SearchableSelect
                                v-model="exerciseForm.semester_id"
                                :items="exerciseSemesterOptions"
                                placeholder="Select Semester"
                                search-placeholder="Search semester..."
                                trigger-class="h-9 text-xs rounded-lg border-slate-200 dark:border-slate-800"
                            />
                            <p v-if="exerciseForm.errors.semester_id" class="text-red-500 text-[11px]">{{ exerciseForm.errors.semester_id }}</p>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Exam Category (Optional)</Label>
                        <select v-model="exerciseForm.exam_type" class="w-full h-9 text-xs border rounded-lg px-3 bg-white dark:bg-slate-900 border-slate-200 dark:border-slate-800 focus:ring-1 focus:ring-indigo-500">
                            <option v-for="opt in examTypeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Start Date</Label>
                            <Input v-model="exerciseForm.start_date" type="date" class="text-xs h-9 rounded-lg border-slate-200 dark:border-slate-800" />
                        </div>

                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">End Date</Label>
                            <Input v-model="exerciseForm.end_date" type="date" class="text-xs h-9 rounded-lg border-slate-200 dark:border-slate-800" />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Instructions / Remarks</Label>
                        <Textarea v-model="exerciseForm.instructions" rows="2" placeholder="Optional notes..." class="text-xs rounded-lg border-slate-200 dark:border-slate-800" />
                    </div>

                    <DialogFooter class="pt-3 border-t gap-2">
                        <Button type="button" variant="ghost" class="h-9 text-xs rounded-lg" @click="isExerciseModalOpen = false">Cancel</Button>
                        <Button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold h-9 text-xs rounded-lg px-4" :disabled="exerciseForm.processing">
                            {{ isEditingExercise ? 'Save Changes' : 'Create Exercise' }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <!-- Bulk Import Exam Timetable Modal -->
        <Dialog v-model:open="isImportModalOpen">
            <DialogContent class="max-w-md rounded-2xl">
                <DialogHeader>
                    <DialogTitle class="text-lg font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2">
                        <Upload class="w-5 h-5 text-indigo-600 dark:text-indigo-400" />
                        Import Exam Timetable (Excel/CSV)
                    </DialogTitle>
                    <DialogDescription class="text-xs text-slate-500">
                        Upload exam paper schedules and invigilators from a CSV or Excel file.
                    </DialogDescription>
                </DialogHeader>

                <form @submit.prevent="submitImport" class="space-y-4 pt-2">
                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Examination Exercise *</Label>
                        <SearchableSelect
                            v-model="importForm.exam_id"
                            :items="importExerciseOptions"
                            placeholder="Select Examination Exercise..."
                            search-placeholder="Search exercise..."
                            trigger-class="h-9 text-xs rounded-lg border-slate-200 dark:border-slate-800"
                        />
                        <p v-if="importForm.errors.exam_id" class="text-red-500 text-[11px]">{{ importForm.errors.exam_id }}</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold text-slate-500 dark:text-slate-400">Session</Label>
                            <Input
                                :model-value="selectedImportExercise?.session?.name || 'Auto-filled from exercise'"
                                readonly
                                disabled
                                class="h-9 text-xs rounded-lg bg-slate-100 dark:bg-slate-800/70 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 cursor-not-allowed"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold text-slate-500 dark:text-slate-400">Semester</Label>
                            <Input
                                :model-value="selectedImportExercise?.semester?.name || 'Auto-filled from exercise'"
                                readonly
                                disabled
                                class="h-9 text-xs rounded-lg bg-slate-100 dark:bg-slate-800/70 border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 cursor-not-allowed"
                            />
                        </div>
                    </div>

                    <div class="p-3 bg-slate-50 dark:bg-slate-800/50 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                        <div class="text-xs">
                            <span class="font-bold text-slate-800 dark:text-slate-200 block">CSV Template Format</span>
                            <span class="text-[10px] text-slate-500">Download sample schedule template</span>
                        </div>
                        <Button type="button" variant="outline" size="sm" @click="downloadTemplate" class="text-xs font-bold gap-1.5 h-8">
                            <Download class="w-3.5 h-3.5 text-indigo-600" /> Template
                        </Button>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold text-slate-700 dark:text-slate-300">Schedule File (.csv, .xlsx, .xls) *</Label>
                        <Input 
                            type="file" 
                            accept=".csv,.xlsx,.xls"
                            @change="(e: any) => importForm.file = e.target.files[0]"
                            class="text-xs h-9 rounded-lg border-slate-200 dark:border-slate-800"
                        />
                        <p v-if="importForm.errors.file" class="text-red-500 text-[11px]">{{ importForm.errors.file }}</p>
                    </div>

                    <DialogFooter class="pt-3 border-t gap-2">
                        <Button type="button" variant="ghost" class="h-9 text-xs rounded-lg" @click="isImportModalOpen = false">Cancel</Button>
                        <Button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold h-9 text-xs rounded-lg px-4 gap-1.5" :disabled="importForm.processing">
                            <Upload class="w-4 h-4" /> Upload & Import
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </AdminLayout>
</template>
