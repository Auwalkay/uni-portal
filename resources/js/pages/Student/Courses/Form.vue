<script setup lang="ts">
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import StudentLayout from '@/layouts/StudentLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import SummerFeeBanner from '@/components/Courses/SummerFeeBanner.vue';
import { Card, CardHeader, CardTitle, CardContent, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import Swal from 'sweetalert2';
import { route } from 'ziggy-js';
import { Loader2, Search, X, Lock, ShieldAlert, CheckCircle2, CreditCard } from 'lucide-vue-next';

const props = defineProps<{
    student: any;
    session: any;
    semesters: any[]; 
    locks: { [key: string]: boolean };
    isPartialPayment?: boolean;
    courses: any[];
    carryoverCourses?: any[];
    carryoverCourseIds?: string[];
    passedCourseIds?: string[];
    registeredCourseIds: number[];
    lockedRegularCourseIds?: Array<number | string>;
    isSummerActive?: boolean;
    registeredCourses: any[]; 
    faculties: any[];
    departments: any[];
    programmes?: any[];
    maxUnits: number; 
    summerFeeConfig?: {
        base_amount: number;
        per_course_amount: number;
        paid_amount?: number;
    } | null;
    perCourseFeeConfig?: {
        amount: number;
        is_per_course: boolean;
        fee_type?: any;
    } | null;
    filters: {
        level: string;
        faculty_id: string;
        department_id: string;
        programme_id?: string;
    }
}>();

const lockedRegularCourseIdsSet = computed(() => new Set((props.lockedRegularCourseIds || []).map(id => String(id))));
const passedCourseIdsSet = computed(() => new Set((props.passedCourseIds || []).map(id => String(id))));
const carryoverCourseIdsSet = computed(() => new Set((props.carryoverCourseIds || []).map(id => String(id))));

const summerSelectedCourses = computed(() => {
    if (!props.isSummerActive) return [];
    return selectedCourses.value;
});

const summerPerCourseRate = computed(() => {
    if (props.summerFeeConfig) return Number(props.summerFeeConfig.per_course_amount || 0);
    if (props.perCourseFeeConfig?.is_per_course) return Number(props.perCourseFeeConfig.amount || 0);
    return 0;
});

const summerBaseFee = computed(() => {
    if (!props.isSummerActive || !props.summerFeeConfig) return 0;
    return summerSelectedCourses.value.length > 0 ? Number(props.summerFeeConfig.base_amount || 0) : 0;
});

const totalPerCourseFee = computed(() => {
    if (props.isSummerActive) {
        return summerSelectedCourses.value.length * summerPerCourseRate.value;
    }
    if (!props.perCourseFeeConfig || !props.perCourseFeeConfig.is_per_course) return 0;
    return form.courses.length * Number(props.perCourseFeeConfig.amount || 0);
});

const totalSummerFee = computed(() => {
    return summerBaseFee.value + totalPerCourseFee.value;
});

const summerPaidAmount = computed(() => {
    return Number(props.summerFeeConfig?.paid_amount || 0);
});

const summerBalanceDue = computed(() => {
    return Math.max(0, totalSummerFee.value - summerPaidAmount.value);
});

const isCourseLocked = (courseId: number | string, semesterCode: string) => {
    if (passedCourseIdsSet.value.has(String(courseId)) && !props.registeredCourseIds.includes(courseId as any)) {
        return true;
    }
    if (props.isSummerActive) {
        return Boolean(props.locks['3']) || lockedRegularCourseIdsSet.value.has(String(courseId));
    }
    return Boolean(props.locks[semesterCode]);
};

const form = useForm({
    courses: [...props.registeredCourseIds],
});

const isLocked = computed(() => {
    if (props.isSummerActive) {
        return Boolean(props.locks['3']);
    }
    return semesterCodes.value.length > 0 && semesterCodes.value.every(code => !!props.locks[code]);
});

// Selected Courses Map (for Preview)
const selectedCoursesMap = ref(new Map<number, any>());

// Initialize Map
if (props.registeredCourses.length > 0) {
    props.registeredCourses.forEach(course => {
        selectedCoursesMap.value.set(course.id, course);
    });
}

// Auto-select compulsory courses (For unlocked semesters)
// We need to check if we are "new" to this semester registration to avoid overwriting user choice?
// Actually simpler: If nothing registered for a semester, auto-select compulsory?
// For now, let's trust existing registeredCourseIds or empty.

// Filter State
const filterForm = ref({
    faculty_id: props.filters.faculty_id || '',
    department_id: props.filters.department_id || '',
    programme_id: props.filters.programme_id || '',
    level: props.filters.level ? String(props.filters.level) : '',
});

const isLoading = ref(false);

const filteredDepartments = computed(() => {
    const activeDepts = (props.departments || []).filter(d => d.is_active !== false);
    if (!filterForm.value.faculty_id) return activeDepts;
    return activeDepts.filter(d => String(d.faculty_id) === String(filterForm.value.faculty_id));
});

const filteredProgrammes = computed(() => {
    const activeProgs = (props.programmes || []).filter(p => p.is_active !== false);
    if (filterForm.value.department_id) {
        return activeProgs.filter(p => String(p.department_id) === String(filterForm.value.department_id));
    }
    if (filterForm.value.faculty_id) {
        const deptIds = new Set(filteredDepartments.value.map(d => String(d.id)));
        return activeProgs.filter(p => deptIds.has(String(p.department_id)));
    }
    return activeProgs;
});

const facultyItems = computed(() => [
    { value: '', label: 'All Faculties' },
    ...(props.faculties || []).filter(f => f.is_active !== false).map(f => ({ value: String(f.id), label: f.name }))
]);

const departmentItems = computed(() => [
    { value: '', label: 'All Departments' },
    ...filteredDepartments.value.map(d => ({ value: String(d.id), label: d.name }))
]);

const programmeItems = computed(() => [
    { value: '', label: 'All Programmes' },
    ...filteredProgrammes.value.map(p => ({ value: String(p.id), label: p.name }))
]);

const isPostgraduateStudent = computed(() => {
    return Boolean(
        props.student?.is_postgraduate ||
        props.student?.academic_stream === 'PG' ||
        ['700', '800', '900'].includes(String(props.student?.current_level))
    );
});

const levelItems = computed(() => {
    if (isPostgraduateStudent.value) {
        return [
            { value: '', label: 'All PG Levels' },
            { value: '700', label: '700 Level (PGD)' },
            { value: '800', label: '800 Level (Masters / M.Sc / MBA)' },
            { value: '900', label: '900 Level (Ph.D / Doctorate)' },
        ];
    }
    return [
        { value: '', label: 'All Levels' },
        { value: '100', label: '100 Level' },
        { value: '200', label: '200 Level' },
        { value: '300', label: '300 Level' },
        { value: '400', label: '400 Level' },
        { value: '500', label: '500 Level' },
        { value: '700', label: '700 Level (PGD)' },
        { value: '800', label: '800 Level (Masters)' },
        { value: '900', label: '900 Level (Ph.D)' },
    ];
});

const semesterCodes = computed(() => {
    const codes = new Set<string>();
    if (props.semesters && props.semesters.length > 0) {
        props.semesters.forEach(s => {
            if (s.name?.toLowerCase().includes('third') || s.name?.toLowerCase().includes('trimester 3')) {
                codes.add('3');
            } else if (s.name?.toLowerCase().includes('second') || s.name?.toLowerCase().includes('trimester 2')) {
                codes.add('2');
            } else if (s.name?.toLowerCase().includes('first') || s.name?.toLowerCase().includes('trimester 1')) {
                codes.add('1');
            } else if (s.code) {
                codes.add(String(s.code));
            }
        });
    }
    (props.courses || []).forEach(c => {
        if (c.semester) codes.add(String(c.semester));
    });
    if (codes.size === 0) {
        codes.add('1');
        codes.add('2');
    }
    return Array.from(codes).sort();
});

const getSemesterTitle = (semCode: string) => {
    const sem = props.semesters?.find(s => {
        const code = s.code || (s.name?.toLowerCase().includes('third') ? '3' : (s.name?.toLowerCase().includes('second') ? '2' : '1'));
        return String(code) === String(semCode);
    });
    if (sem?.name) return sem.name;
    if (semCode === '1') return isPostgraduateStudent.value ? 'First Semester / Trimester 1' : 'First Semester';
    if (semCode === '2') return isPostgraduateStudent.value ? 'Second Semester / Trimester 2' : 'Second Semester';
    if (semCode === '3') return isPostgraduateStudent.value ? 'Third Trimester / Research Phase' : 'Third Semester';
    return `Semester ${semCode}`;
};

const formatCourseType = (type?: string) => {
    if (!type || type === 'taught_course') return null;
    switch (type) {
        case 'seminar': return { label: 'Seminar', color: 'bg-amber-100 text-amber-800 border-amber-300' };
        case 'proposal_defense': return { label: 'Proposal Defense', color: 'bg-blue-100 text-blue-800 border-blue-300' };
        case 'internal_defense': return { label: 'Internal Defense', color: 'bg-indigo-100 text-indigo-800 border-indigo-300' };
        case 'external_defense_viva': return { label: 'Viva Voce', color: 'bg-purple-100 text-purple-800 border-purple-300' };
        case 'dissertation_thesis': return { label: 'Dissertation / Thesis', color: 'bg-rose-100 text-rose-800 border-rose-300' };
        default: return { label: type, color: 'bg-gray-100 text-gray-800 border-gray-300' };
    }
};

watch(() => filterForm.value.faculty_id, () => {
    filterForm.value.department_id = '';
    filterForm.value.programme_id = '';
});

watch(() => filterForm.value.department_id, () => {
    filterForm.value.programme_id = '';
});

const loadCourses = () => {
    isLoading.value = true;
    router.get(route('student.courses.create'), filterForm.value, {
        preserveState: true,
        preserveScroll: true,
        onFinish: () => isLoading.value = false
    });
};

const selectedCourses = computed(() => {
    return Array.from(selectedCoursesMap.value.values());
});

// Computed Units
const getSemesterUnits = (semCode: string) => {
    return selectedCourses.value
        .filter(c => String(c.semester) === String(semCode))
        .reduce((sum, c) => sum + (Number(c.units) || 0), 0);
};

const unitsFirst = computed(() => getSemesterUnits('1'));
const unitsSecond = computed(() => getSemesterUnits('2'));
const unitsThird = computed(() => getSemesterUnits('3'));
const totalUnits = computed(() => selectedCourses.value.reduce((sum, c) => sum + (Number(c.units) || 0), 0));

const toggleCourse = (courseId: number, semesterCode: string) => {
    if (isCourseLocked(courseId, semesterCode)) return;

    if (form.courses.includes(courseId)) {
        form.courses = form.courses.filter(id => id !== courseId);
        selectedCoursesMap.value.delete(courseId);
    } else {
        const course = props.courses.find(c => c.id === courseId)
            ?? (props.carryoverCourses || []).find(c => c.id === courseId);
        if (!course) return; 

        // Check Max Units Per Semester
        const currentUnits = props.isSummerActive
            ? summerSelectedCourses.value.reduce((sum, c) => sum + (Number(c.units) || 0), 0)
            : getSemesterUnits(semesterCode);
        
        if ((currentUnits + course.units) > props.maxUnits) {
             Swal.fire({
                icon: 'error',
                title: 'Limit Exceeded',
                text: `Maximum of ${props.maxUnits} units allowed for this semester/trimester.`,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
            return;
        }
        
        form.courses.push(courseId);
        selectedCoursesMap.value.set(courseId, course);
    }
};

const removeCourse = (courseId: number) => {
    const course = selectedCoursesMap.value.get(courseId);
    if (!course) return;
    
    // Check lock
    if (isCourseLocked(courseId, String(course.semester))) return;

    if (form.courses.includes(courseId)) {
        form.courses = form.courses.filter(id => id !== courseId);
        selectedCoursesMap.value.delete(courseId);
    }
};

const submit = () => {
    if (form.courses.length === 0) {
        if (props.isSummerActive && props.registeredCourseIds.length > 0) {
            clearSummerRegistration();
            return;
        }
        Swal.fire({
             icon: 'warning',
             title: 'No Selection',
             text: 'Please select at least one course.',
             toast: true,
             position: 'top-end',
             showConfirmButton: false,
             timer: 3000
        });
        return;
    }
    form.post(route('student.courses.store'), {
        preserveScroll: true,
        onError: () => {
             Swal.fire({
                 icon: 'error',
                 title: 'Registration Failed',
                 text: 'An error occurred during registration.',
                 toast: true,
                 position: 'top-end',
                 showConfirmButton: false,
                 timer: 3000
             });
        }
    });
};

const clearSummerRegistration = () => {
    Swal.fire({
        icon: 'warning',
        title: 'Clear Summer Courses?',
        text: 'This will remove all your Summer Semester courses and cancel any unpaid pending Summer Fee invoice.',
        showCancelButton: true,
        confirmButtonText: 'Yes, Clear Summer Courses',
        confirmButtonColor: '#dc2626',
    }).then((result) => {
        if (!result.isConfirmed) return;
        form.courses = [];
        selectedCoursesMap.value.clear();
        form.post(route('student.courses.store'), {
            preserveScroll: true,
        });
    });
};

const getSemesterCourses = (semesterCode: string) => {
    return props.courses.filter(c => c.semester === semesterCode);
};
</script>

<template>
    <Head :title="isSummerActive ? 'Summer Course Registration' : 'Course Registration'" />

    <StudentLayout>
        <div class="min-h-screen bg-gray-50/50 pb-24">
            <!-- Immersive Header -->
             <div class="relative bg-gradient-to-br from-emerald-900 via-emerald-800 to-teal-900 pt-16 pb-28 px-6 md:px-10 overflow-hidden shadow-xl">
                 <div class="absolute inset-0 bg-[url('https://grainy-gradients.vercel.app/noise.svg')] opacity-20 contrast-125 mix-blend-overlay"></div>
                 <div class="absolute inset-0 bg-grid-white/5 [mask-image:linear-gradient(0deg,transparent,rgba(255,255,255,0.4))]"></div>
                 <div class="absolute -right-20 -top-20 w-96 h-96 bg-emerald-500/30 rounded-full blur-3xl pointer-events-none"></div>

                 <div class="relative max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-start gap-6 z-10">
                    <div>
                         <div class="flex items-center gap-2 mb-3">
                            <Badge variant="outline" class="text-emerald-50 border-emerald-400/30 bg-emerald-500/10 backdrop-blur-sm px-3 py-1">Academic Session</Badge>
                             <span class="text-emerald-200/60 text-sm font-medium tracking-wide mx-2">/</span>
                             <span class="text-emerald-100 font-medium tracking-wide">{{ session?.name }}</span>
                        </div>
                        <h1 class="text-3xl md:text-5xl font-bold tracking-tight text-white mb-2 font-display">
                            {{ isSummerActive ? 'Summer Course Registration' : 'Course Registration' }}
                        </h1>
                        <p class="text-emerald-100/80 text-lg max-w-xl font-light leading-relaxed">
                            {{ isSummerActive
                                ? `Select the courses you want to register for Summer Semester (max ${maxUnits} units). Existing 1st and 2nd semester registrations will not be affected.`
                                : 'Select courses for both first and second semesters. Watch your unit limits.' }}
                        </p>
                    </div>
                 </div>
            </div>

            <div class="max-w-7xl mx-auto px-6 md:px-8 -mt-12 relative z-20">
                <!-- Smart Notification / Alert -->
                <div v-if="isLocked" class="mb-8 animate-in slide-in-from-top-4 duration-500 fade-in">
                    <div class="bg-red-50 border-l-4 border-red-500 p-4 rounded-r-lg shadow-sm flex items-start gap-3">
                         <ShieldAlert class="w-5 h-5 text-red-600 mt-0.5 flex-shrink-0" />
                         <div>
                            <h4 class="font-bold text-red-900 text-sm uppercase tracking-wide">Registration Locked</h4>
                            <p class="text-red-700 text-sm mt-1">Course registration is currently closed. You may view courses but cannot make changes.</p>
                         </div>
                    </div>
                </div>

                <!-- Outstanding Carryover Courses Banner -->
                <div v-if="(carryoverCourses || []).length > 0" class="mb-6 bg-rose-50/90 border border-rose-200 rounded-2xl p-5 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <div>
                            <h3 class="text-sm font-bold text-rose-900 uppercase tracking-wider">Outstanding Carryover Courses</h3>
                            <p class="text-xs text-rose-700">Failed courses from previous semesters/sessions. Click any course below to include it in your registration.</p>
                        </div>
                        <Badge class="bg-rose-600 text-white hover:bg-rose-600">{{ carryoverCourses?.length }} Carryover(s)</Badge>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="co in carryoverCourses"
                            :key="co.id"
                            type="button"
                            :disabled="isCourseLocked(co.id, String(co.semester))"
                            @click="toggleCourse(co.id, String(co.semester))"
                            class="inline-flex items-center gap-2 px-3 py-2 rounded-lg border text-xs font-medium transition-all"
                            :class="[
                                form.courses.includes(co.id)
                                    ? 'bg-rose-600 text-white border-rose-600 shadow-sm'
                                    : 'bg-white text-rose-900 border-rose-200 hover:bg-rose-100',
                                isCourseLocked(co.id, String(co.semester)) ? 'opacity-50 cursor-not-allowed' : ''
                            ]"
                        >
                            <span class="font-mono font-bold">{{ co.code }}</span>
                            <span>{{ co.title }}</span>
                            <span class="opacity-80">({{ co.units }}u)</span>
                        </button>
                    </div>
                </div>

                <!-- PREVIEW SECTION -->
                <div v-show="isSummerActive || selectedCourses.length > 0" class="mb-8 bg-white rounded-2xl shadow-xl border border-gray-100 overflow-hidden animate-in fade-in zoom-in-95 duration-300">
                    <!-- Summer / Per-Course Fee Calculation Banner -->
                    <SummerFeeBanner
                        v-if="isSummerActive || perCourseFeeConfig?.is_per_course"
                        :is-summer-active="isSummerActive"
                        :selected-count="isSummerActive ? summerSelectedCourses.length : form.courses.length"
                        :configured-base-amount="Number(summerFeeConfig?.base_amount || 0)"
                        :base-fee="summerBaseFee"
                        :per-course-rate="summerPerCourseRate"
                        :total-summer-fee="totalSummerFee"
                        :total-per-course-fee="totalPerCourseFee"
                        :paid-amount="summerPaidAmount"
                        :balance-due="summerBalanceDue"
                    />

                    <div class="bg-gradient-to-r from-gray-50 to-white border-b border-gray-100 p-5 md:p-6 flex flex-wrap items-center justify-between gap-4">
                        <div class="flex items-center gap-3">
                            <div class="bg-emerald-100/50 p-2.5 rounded-xl text-emerald-600">
                                <CheckCircle2 class="w-6 h-6" />
                            </div>
                            <div>
                                <h3 class="text-lg font-bold text-gray-900">Your Selection</h3>
                                <p class="text-xs text-muted-foreground font-medium uppercase tracking-wider">Ready for submission</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-4">
                             <div class="flex flex-col items-end">
                                <div class="flex items-baseline gap-1">
                                    <span class="text-2xl font-bold font-mono text-gray-900">{{ totalUnits }}</span>
                                    <span class="text-xs font-semibold text-gray-400 uppercase">Total Units</span>
                                </div>
                             </div>
                             <Separator orientation="vertical" class="h-8" />
                             <!-- Mini Progress Group -->
                            <div class="flex gap-3">
                                <div v-for="semCode in semesterCodes" :key="semCode" class="space-y-1">
                                    <div class="flex justify-between text-[10px] uppercase font-bold text-gray-500">
                                        <span>{{ semCode === '1' ? '1st' : (semCode === '2' ? '2nd' : '3rd') }}</span>
                                        <span :class="getSemesterUnits(semCode) > maxUnits ? 'text-red-600' : 'text-emerald-600'">{{ getSemesterUnits(semCode) }}u</span>
                                    </div>
                                    <div class="w-20 h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-emerald-500 transition-all duration-300" :style="{ width: Math.min((getSemesterUnits(semCode) / maxUnits) * 100, 100) + '%' }"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Selected Items Grid -->
                    <div v-if="isSummerActive" class="p-6 bg-purple-50/10">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                            <h4 class="text-xs font-bold uppercase tracking-widest flex items-center gap-2 text-purple-800">
                                <span class="w-2 h-2 rounded-full bg-purple-500 ring-4 ring-purple-50"></span>
                                Summer Semester Selection ({{ totalUnits }} / {{ maxUnits }} Units)
                            </h4>
                            <Button
                                v-if="!isLocked && summerPaidAmount <= 0 && (selectedCourses.length > 0 || registeredCourseIds.length > 0)"
                                type="button"
                                variant="outline"
                                size="sm"
                                class="text-red-600 border-red-200 hover:bg-red-50 h-7 text-xs"
                                @click="clearSummerRegistration"
                            >
                                Clear Summer Courses
                            </Button>
                        </div>
                        <div v-if="selectedCourses.length === 0" class="flex flex-col items-center justify-center py-6 text-center border-2 border-dashed rounded-xl border-purple-100 bg-purple-50/50">
                            <span class="text-sm font-medium text-purple-800/60">No courses selected for Summer yet</span>
                        </div>
                        <div v-else class="flex flex-wrap gap-2">
                            <div
                                v-for="course in selectedCourses"
                                :key="course.id"
                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg border border-purple-200 bg-purple-50/70 text-purple-900 text-xs font-medium"
                            >
                                <span class="font-mono font-bold">{{ course.code }}</span>
                                <span class="text-purple-700/80">({{ course.units }}u)</span>
                                <button
                                    v-if="!isCourseLocked(course.id, String(course.semester))"
                                    type="button"
                                    class="ml-1 text-purple-500 hover:text-purple-900"
                                    @click="removeCourse(course.id)"
                                >
                                    <X class="w-3.5 h-3.5" />
                                </button>
                                <Lock v-else class="w-3 h-3 text-purple-500 ml-1" />
                            </div>
                        </div>
                    </div>
                    <div v-else class="grid grid-cols-1 divide-y divide-gray-100 bg-white" :class="semesterCodes.length === 3 ? 'md:grid-cols-3 md:divide-y-0 md:divide-x' : 'md:grid-cols-2 md:divide-y-0 md:divide-x'">
                        <div v-for="semCode in semesterCodes" :key="semCode" class="p-6" :class="semCode === '1' ? 'bg-emerald-50/10' : (semCode === '2' ? 'bg-blue-50/10' : 'bg-purple-50/10')">
                            <h4 class="text-xs font-bold uppercase tracking-widest mb-4 flex items-center gap-2"
                                :class="semCode === '1' ? 'text-emerald-800' : (semCode === '2' ? 'text-blue-800' : 'text-purple-800')">
                                <span class="w-2 h-2 rounded-full"
                                    :class="semCode === '1' ? 'bg-emerald-500 ring-4 ring-emerald-50' : (semCode === '2' ? 'bg-blue-500 ring-4 ring-blue-50' : 'bg-purple-500 ring-4 ring-purple-50')"></span>
                                {{ getSemesterTitle(semCode) }}
                            </h4>
                            <div v-if="selectedCourses.filter(c => String(c.semester) === String(semCode)).length === 0" 
                                class="flex flex-col items-center justify-center py-6 text-center border-2 border-dashed rounded-xl"
                                :class="semCode === '1' ? 'border-emerald-100 bg-emerald-50/50' : (semCode === '2' ? 'border-blue-100 bg-blue-50/50' : 'border-purple-100 bg-purple-50/50')">
                                <span :class="semCode === '1' ? 'text-emerald-300' : (semCode === '2' ? 'text-blue-300' : 'text-purple-300')" class="mb-1">
                                    <Loader2 class="w-5 h-5 animate-spin-slow" />
                                </span>
                                <span class="text-sm font-medium" :class="semCode === '1' ? 'text-emerald-800/60' : (semCode === '2' ? 'text-blue-800/60' : 'text-purple-800/60')">
                                    No courses selected
                                </span>
                            </div>
                            <div v-else class="flex flex-wrap gap-2">
                                <TransitionGroup 
                                    enter-active-class="transition-all duration-300 ease-out"
                                    enter-from-class="opacity-0 scale-95"
                                    enter-to-class="opacity-100 scale-100"
                                    leave-active-class="transition-all duration-200 ease-in absolute"
                                    leave-from-class="opacity-100 scale-100"
                                    leave-to-class="opacity-0 scale-95"
                                >
                                    <div v-for="course in selectedCourses.filter(c => String(c.semester) === String(semCode))" :key="course.id" 
                                        class="group relative flex items-center gap-2 bg-white ring-1 ring-gray-200/70 pl-3 pr-1 py-1.5 rounded-lg shadow-sm hover:shadow-md transition-all cursor-default"
                                        :class="semCode === '1' ? 'hover:ring-emerald-400' : (semCode === '2' ? 'hover:ring-blue-400' : 'hover:ring-purple-400')"
                                    >
                                        <div class="flex flex-col">
                                            <span class="font-mono text-xs font-bold tracking-tight"
                                                :class="semCode === '1' ? 'text-emerald-800' : (semCode === '2' ? 'text-blue-800' : 'text-purple-800')">
                                                {{ course.code }}
                                            </span>
                                            <span class="text-[10px] text-gray-500 truncate max-w-[120px]">{{ course.title }}</span>
                                        </div>
                                        <div class="flex flex-col items-end gap-1 border-l pl-2 ml-1 border-gray-100">
                                            <Badge variant="secondary" class="h-4 px-1 text-[9px] bg-gray-100 text-gray-500 hover:bg-gray-100">{{ course.units }}u</Badge>
                                            <button @click.stop="removeCourse(course.id)" class="text-gray-300 hover:text-red-500 transition-colors">
                                                <X class="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </TransitionGroup>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-4 gap-6 lg:gap-8">
                    <!-- Sidebar Area -->
                    <div class="lg:col-span-1 space-y-6">
                        <!-- Smart Filter Card -->
                        <div class="bg-white rounded-xl shadow-sm border border-gray-200/80 sticky top-6">
                             <div class="p-5 border-b border-gray-100 bg-gray-50/50 rounded-t-xl">
                                <h3 class="font-bold text-gray-900 flex items-center gap-2 text-sm">
                                    <Search class="w-4 h-4 text-gray-400" />
                                    Filter Courses
                                </h3>
                            </div>
                            <div class="p-5 space-y-4">
                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold uppercase text-gray-500">Faculty</Label>
                                    <SearchableSelect
                                        v-model="filterForm.faculty_id"
                                        :items="facultyItems"
                                        placeholder="All Faculties"
                                        search-placeholder="Search faculties..."
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold uppercase text-gray-500">Department</Label>
                                    <SearchableSelect
                                        v-model="filterForm.department_id"
                                        :items="departmentItems"
                                        placeholder="All Departments"
                                        search-placeholder="Search departments..."
                                        :disabled="!filterForm.faculty_id && filteredDepartments.length === 0"
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold uppercase text-gray-500">Programme</Label>
                                    <SearchableSelect
                                        v-model="filterForm.programme_id"
                                        :items="programmeItems"
                                        placeholder="All Programmes"
                                        search-placeholder="Search programmes..."
                                    />
                                </div>

                                <div class="space-y-1.5">
                                    <Label class="text-xs font-semibold uppercase text-gray-500">Level</Label>
                                    <SearchableSelect
                                        v-model="filterForm.level"
                                        :items="levelItems"
                                        placeholder="All Levels"
                                        search-placeholder="Search levels..."
                                    />
                                </div>

                                <Button @click="loadCourses" class="w-full bg-gray-900 text-white hover:bg-gray-800 shadow-lg shadow-gray-200/50 transition-all font-medium py-2.5 h-auto text-sm" :disabled="isLoading">
                                    <Loader2 v-if="isLoading" class="mr-2 h-4 w-4 animate-spin" />
                                    <Search v-else class="mr-2 h-4 w-4" />
                                    Apply Filters
                                </Button>
                            </div>
                        </div>

                         <!-- Mobile Action Button (Submit) -->
                        <div class="lg:hidden">
                             <Button @click="submit" size="lg" :disabled="form.processing || form.courses.length === 0 || isLocked" class="w-full bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed shadow-xl shadow-emerald-200">
                                {{ isLocked ? 'Registration Locked' : (registeredCourseIds.length > 0 ? 'Update Registration' : 'Complete Registration') }}
                            </Button>
                        </div>
                    </div>

                    <!-- Main Course Lists -->
                    <div class="lg:col-span-3 space-y-8">
                        <!-- Semester Blocks Loop -->
                         <div v-for="semCode in semesterCodes" :key="semCode" class="animate-in fade-in slide-in-from-bottom-4 duration-500">
                            
                            <!-- Section Header -->
                            <div class="flex items-end justify-between mb-5 px-1">
                                <div class="flex items-center gap-3">
                                    <div class="flex items-center justify-center w-10 h-10 rounded-xl shadow-sm text-lg font-bold" 
                                        :class="semCode === '1' ? 'bg-emerald-100 text-emerald-700' : (semCode === '2' ? 'bg-blue-100 text-blue-700' : 'bg-purple-100 text-purple-700')">
                                        {{ semCode }}
                                    </div>
                                    <div>
                                        <h3 class="text-xl font-bold text-gray-900 tracking-tight">{{ getSemesterTitle(semCode) }}</h3>
                                        <div class="flex items-center gap-2 text-sm mt-0.5">
                                            <span v-if="locks[semCode] && !isSummerActive" class="text-red-600 font-bold flex items-center gap-1"><Lock class="w-3 h-3" /> Locked</span>
                                            <span v-else-if="isSummerActive && locks['3']" class="text-red-600 font-bold flex items-center gap-1"><Lock class="w-3 h-3" /> Locked</span>
                                            <span v-else class="text-green-600 font-bold flex items-center gap-1">Registration Open</span>
                                            <span class="text-gray-300">|</span>
                                            <span class="text-muted-foreground">{{ getSemesterCourses(semCode).length }} Courses Available</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right hidden sm:block">
                                    <span class="block text-2xl font-bold font-mono leading-none" 
                                        :class="semCode === '1' ? 'text-emerald-600' : (semCode === '2' ? 'text-blue-600' : 'text-purple-600')">
                                        {{ getSemesterUnits(semCode) }}
                                    </span>
                                    <span class="text-[10px] text-gray-400 font-bold uppercase tracking-wider">Units Selected</span>
                                </div>
                            </div>

                            <div v-if="semCode === '2' && isPartialPayment" class="mb-4 p-3 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 text-xs flex items-center gap-2 font-medium">
                                <Lock class="w-4 h-4 text-amber-600 shrink-0" />
                                <span>Second Semester course registration is locked because you have made a partial school fee payment. Full school fee payment is required to register for Second Semester courses.</span>
                            </div>

                            <!-- Course Table Card -->
                            <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden ring-1 ring-black/[0.02]">
                                <Table>
                                    <TableHeader class="bg-gray-50/60 uppercase tracking-wider text-[11px] font-bold text-gray-500">
                                        <TableRow class="hover:bg-transparent border-b-gray-100">
                                            <TableHead class="w-[60px] text-center py-4">Select</TableHead>
                                            <TableHead class="w-[100px] py-4">Code</TableHead>
                                            <TableHead class="py-4">Course Title</TableHead>
                                            <TableHead class="py-4 w-[180px]">Lecturer</TableHead>
                                            <TableHead class="w-[80px] text-center py-4">Units</TableHead>
                                            <TableHead class="w-[120px] text-center py-4">Type</TableHead>
                                            <TableHead class="w-[120px] text-center py-4">Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        <tr v-if="getSemesterCourses(semCode).length === 0">
                                            <td colspan="7" class="h-32 text-center">
                                                <div class="flex flex-col items-center justify-center text-gray-400">
                                                    <Search class="w-8 h-8 mb-2 opacity-50" />
                                                    <p>No courses found for this semester.</p>
                                                </div>
                                            </td>
                                        </tr>
                                        <TableRow 
                                            v-for="(course, index) in getSemesterCourses(semCode)" 
                                            :key="course.id" 
                                            class="cursor-pointer transition-all duration-200 border-b border-gray-50 last:border-0 group"
                                            :class="[
                                                isCourseLocked(course.id, semCode) ? 'opacity-50 grayscale cursor-not-allowed bg-gray-50/50' : 'hover:bg-gray-50',
                                                form.courses.includes(course.id) ? (semCode === '1' ? 'bg-emerald-50/40 hover:bg-emerald-50/60' : 'bg-blue-50/40 hover:bg-blue-50/60') : ''
                                            ]"
                                            @click="toggleCourse(course.id, semCode)"
                                        >
                                            <TableCell class="text-center p-3 relative" @click.stop>
                                                <!-- Custom Checkbox Visual -->
                                                 <div 
                                                    class="w-5 h-5 mx-auto rounded border transition-all duration-200 flex items-center justify-center shadow-sm"
                                                    :class="[
                                                        form.courses.includes(course.id) 
                                                            ? (semCode === '1' ? 'bg-emerald-500 border-emerald-500' : 'bg-blue-500 border-blue-500') 
                                                            : 'bg-white border-gray-300 group-hover:border-gray-400'
                                                    ]"
                                                 >
                                                    <CheckCircle2 v-if="form.courses.includes(course.id)" class="w-3.5 h-3.5 text-white" />
                                                 </div>
                                            </TableCell>
                                            <TableCell class="font-mono font-bold text-sm" :class="semCode === '1' ? 'text-emerald-700' : (semCode === '2' ? 'text-blue-700' : 'text-purple-700')">
                                                {{ course.code }}
                                            </TableCell>
                                            <TableCell class="py-4">
                                                <div class="font-semibold text-gray-700 group-hover:text-gray-900 transition-colors">{{ course.title }}</div>
                                                <div class="text-[11px] text-gray-400 mt-0.5 font-medium flex items-center gap-1" v-if="course.department">
                                                    <span class="w-1 h-1 rounded-full bg-gray-300"></span> {{ course.department.name }}
                                                </div>
                                            </TableCell>
                                            <TableCell class="py-4">
                                                <div v-if="course.allocations && course.allocations.length > 0" class="flex flex-col">
                                                    <span class="text-xs font-medium text-gray-700">{{ course.allocations[0].staff?.user?.name }}</span>
                                                </div>
                                                <span v-else class="text-[10px] text-gray-400 italic">Unassigned</span>
                                            </TableCell>
                                            <TableCell class="text-center font-mono text-gray-600 font-medium bg-gray-50/50 group-hover:bg-transparent transition-colors">
                                                {{ course.units }}
                                            </TableCell>
                                            <TableCell class="text-center">
                                                <div class="flex flex-col items-center gap-1">
                                                    <Badge :variant="course.is_compulsory ? 'default' : 'outline'" 
                                                        class="rounded-md px-2 py-0.5 text-[10px] uppercase tracking-wide font-bold shadow-none"
                                                        :class="course.is_compulsory ? 'bg-gray-900 text-white hover:bg-gray-800' : 'text-gray-500 border-gray-200'"
                                                    >
                                                        {{ course.is_compulsory ? 'Core' : 'Elective' }}
                                                    </Badge>
                                                    <Badge v-if="formatCourseType(course.course_type)"
                                                        variant="outline"
                                                        class="text-[9px] px-1.5 py-0 rounded border font-semibold"
                                                        :class="formatCourseType(course.course_type)?.color"
                                                    >
                                                        {{ formatCourseType(course.course_type)?.label }}
                                                    </Badge>
                                                </div>
                                            </TableCell>
                                             <TableCell class="text-center">
                                                <Transition
                                                    enter-active-class="transition duration-200 ease-out"
                                                    enter-from-class="scale-90 opacity-0"
                                                    enter-to-class="scale-100 opacity-100"
                                                >
                                                    <span v-if="registeredCourseIds.includes(course.id)" class="inline-flex items-center gap-1 text-[10px] font-bold text-green-700 bg-green-100/80 px-2.5 py-1 rounded-full shadow-sm">
                                                        Registered
                                                    </span>
                                                    <span v-else-if="form.courses.includes(course.id)" class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-700 bg-indigo-100/80 px-2.5 py-1 rounded-full shadow-sm">
                                                        Selected
                                                    </span>
                                                </Transition>
                                            </TableCell>
                                        </TableRow>
                                    </TableBody>
                                </Table>
                            </div>
                         </div>
                    </div>
                </div>

                <!-- Footer Action Bar (Sticky Bottom) -->
                <div class="fixed bottom-0 left-0 md:left-[var(--sidebar-width)] right-0 bg-white/90 backdrop-blur-md border-t border-gray-200 shadow-lg z-50 p-4 md:px-8 transition-[left] duration-200 ease-linear">
                     <div class="max-w-7xl mx-auto flex items-center justify-between">
                        <div class="text-sm text-gray-500 hidden sm:block">
                            Current selection: <span class="font-bold text-gray-900">{{ selectedCourses.length }} courses</span> with <span class="font-bold text-gray-900">{{ totalUnits }}<span v-if="isSummerActive"> / {{ maxUnits }}</span> units</span>.
                            <span v-if="isSummerActive" class="ml-3 font-bold text-purple-700">
                                {{ summerPaidAmount > 0 ? 'Balance Due' : 'Total Cost' }}: ₦{{ (summerPaidAmount > 0 ? summerBalanceDue : totalSummerFee).toLocaleString('en-NG', { minimumFractionDigits: 2 }) }}
                            </span>
                        </div>
                        <div class="flex items-center gap-4 w-full sm:w-auto justify-end">
                            <Link :href="route('student.courses.index')" class="text-sm font-medium text-gray-500 hover:text-gray-900 hidden sm:block">Cancel</Link>
                             <Button @click="submit" size="lg" :disabled="form.processing || form.courses.length === 0 || isLocked" class="w-full sm:w-auto bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed shadow-lg shadow-emerald-900/10 text-base font-semibold px-8 rounded-full transition-transform active:scale-95">
                                {{ isLocked ? 'Registration Locked' : (registeredCourseIds.length > 0 ? 'Update Registration' : 'Submit Courses') }}
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </StudentLayout>
</template>
