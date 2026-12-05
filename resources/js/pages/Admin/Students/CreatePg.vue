<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import SearchableSelect from '@/components/SearchableSelect.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    Award,
    BookOpen,
    CheckCircle2,
    Clock,
    CreditCard,
    Eye,
    EyeOff,
    GraduationCap,
    ImagePlus,
    KeyRound,
    Loader2,
    RefreshCw,
    Sparkles,
    User,
    X,
} from 'lucide-vue-next';

interface Lga {
    id: string;
    name: string;
}

interface StateOption {
    id: string;
    name: string;
    lgas?: Lga[];
}

interface DepartmentOption {
    id: string;
    name: string;
}

interface FacultyOption {
    id: string;
    name: string;
    departments?: DepartmentOption[];
}

interface ProgrammeOption {
    id: string;
    name: string;
    type?: string;
    department_id: string;
}

interface SessionOption {
    id: string;
    name: string;
    is_current?: boolean;
}

interface LevelOption {
    value: string;
    label: string;
}

interface ScholarshipOption {
    id: string;
    name: string;
    discount_type: string;
    discount_amount: number;
}

const props = defineProps<{
    sessions: SessionOption[];
    faculties: FacultyOption[];
    programmes: ProgrammeOption[];
    states: StateOption[];
    levels: LevelOption[];
    study_modes: string[];
    qualification_types: string[];
    scholarships?: ScholarshipOption[];
}>();

const defaultSession = props.sessions.find((s) => s.is_current)?.id ?? props.sessions[0]?.id ?? '';

const form = useForm({
    first_name: '',
    last_name: '',
    email: '',
    phone_number: '',
    gender: 'male',
    dob: '',
    address: '',
    state_id: '',
    lga_id: '',
    next_of_kin_name: '',
    next_of_kin_phone: '',
    faculty_id: '',
    department_id: '',
    program_id: '',
    current_level: props.levels[0]?.value ?? '800',
    admitted_session_id: defaultSession,
    study_mode: props.study_modes[0] ?? 'full_time',
    matriculation_number: '',
    spgs_file_number: '',
    highest_entry_qualification: props.qualification_types[0] ?? 'B.Sc',
    entry_institution: '',
    entry_course_of_study: '',
    entry_class_of_degree: '',
    entry_cgpa: '',
    area_of_specialization: '',
    password: '',
    passport_photo: null as File | null,
    fee_policy: 'admission_session',
    scholarship_id: 'none',
});

type StepKey = 'bio' | 'programme' | 'qualification';
const activeTab = ref<StepKey>('bio');
const showPassword = ref(false);
const photoPreviewUrl = ref<string | null>(null);
const photoInputRef = ref<HTMLInputElement | null>(null);

const breadcrumbs = [
    { title: 'Students', href: route('admin.students.index') },
    { title: 'Enroll PG Student', href: route('admin.pg_students.create') },
];

// Searchable options
const stateItems = computed(() =>
    props.states.map((s) => ({ value: s.id, label: s.name }))
);

const availableLgas = computed(() => {
    const state = props.states.find((s) => s.id === form.state_id);
    return state?.lgas ?? [];
});

const lgaItems = computed(() =>
    availableLgas.value.map((l) => ({ value: l.id, label: l.name }))
);

const facultyItems = computed(() =>
    props.faculties.map((f) => ({ value: f.id, label: f.name }))
);

const availableDepartments = computed(() => {
    const faculty = props.faculties.find((f) => f.id === form.faculty_id);
    return faculty?.departments ?? [];
});

const departmentItems = computed(() =>
    availableDepartments.value.map((d) => ({ value: d.id, label: d.name }))
);

const availableProgrammes = computed(() => {
    if (!form.department_id) {
        return [];
    }
    return props.programmes.filter((p) => p.department_id === form.department_id);
});

const programmeItems = computed(() =>
    availableProgrammes.value.map((p) => ({
        value: p.id,
        label: p.type ? `${p.name} (${p.type.toUpperCase()})` : p.name,
    }))
);

const selectedFaculty = computed(() =>
    props.faculties.find((f) => f.id === form.faculty_id) ?? null
);

const selectedDepartment = computed(() =>
    availableDepartments.value.find((d) => d.id === form.department_id) ?? null
);

const selectedProgramme = computed(() =>
    props.programmes.find((p) => p.id === form.program_id) ?? null
);

const selectedSession = computed(() =>
    props.sessions.find((s) => s.id === form.admitted_session_id) ?? null
);

const selectedScholarship = computed(() => {
    if (!form.scholarship_id || form.scholarship_id === 'none') {
        return null;
    }
    return props.scholarships?.find((s) => s.id === form.scholarship_id) ?? null;
});

const inferredDegree = computed(() => {
    const prog = selectedProgramme.value;
    if (!prog) {
        return null;
    }

    const type = (prog.type ?? '').toLowerCase();
    const name = prog.name.toLowerCase();

    if (type.includes('phd') || name.includes('ph.d') || name.includes('phd') || name.includes('doctor')) {
        return {
            tier: 'Ph.D. (Doctoral)',
            duration: '3 Years (6 Semesters)',
            defaultLevel: '900',
            badgeClass: 'bg-purple-100 text-purple-800 border-purple-200 dark:bg-purple-950/60 dark:text-purple-300 dark:border-purple-800',
        };
    }

    if (type.includes('pgd') || name.includes('pgd') || name.includes('postgraduate diploma')) {
        return {
            tier: 'PGD (Postgraduate Diploma)',
            duration: '1 Year (2 Semesters)',
            defaultLevel: '700',
            badgeClass: 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
        };
    }

    return {
        tier: "Master's (M.Sc / M.A / MBA)",
        duration: '1.5 Years (3 Semesters)',
        defaultLevel: '800',
        badgeClass: 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800',
    };
});

// Smart cascading resets & auto-selections
watch(
    () => form.state_id,
    () => {
        if (!availableLgas.value.some((l) => l.id === form.lga_id)) {
            form.lga_id = '';
        }
    }
);

watch(
    () => form.faculty_id,
    () => {
        const depts = availableDepartments.value;
        if (depts.length === 1) {
            form.department_id = depts[0].id;
        } else if (!depts.some((d) => d.id === form.department_id)) {
            form.department_id = '';
        }
        form.program_id = '';
    }
);

watch(
    () => form.department_id,
    () => {
        const progs = availableProgrammes.value;
        if (progs.length === 1) {
            form.program_id = progs[0].id;
        } else if (!progs.some((p) => p.id === form.program_id)) {
            form.program_id = '';
        }
    }
);

watch(
    () => form.program_id,
    () => {
        if (inferredDegree.value) {
            const matchingLevel = props.levels.find(
                (l) => l.value === inferredDegree.value?.defaultLevel
            );
            if (matchingLevel) {
                form.current_level = matchingLevel.value;
            }
        }
    }
);

// Step completion & validation tracking
const bioComplete = computed(() =>
    Boolean(
        form.first_name.trim() &&
            form.last_name.trim() &&
            form.email.trim() &&
            form.phone_number.trim() &&
            form.gender &&
            form.dob &&
            form.state_id &&
            form.lga_id &&
            form.address.trim()
    )
);

const programmeComplete = computed(() =>
    Boolean(
        form.faculty_id &&
            form.department_id &&
            form.program_id &&
            form.current_level &&
            form.admitted_session_id &&
            form.study_mode
    )
);

const qualificationComplete = computed(() =>
    Boolean(
        form.highest_entry_qualification &&
            form.entry_institution.trim() &&
            form.entry_course_of_study.trim() &&
            form.password.length >= 8
    )
);

const allStepsComplete = computed(
    () => bioComplete.value && programmeComplete.value && qualificationComplete.value
);

const stepErrorMap: Record<StepKey, string[]> = {
    bio: [
        'first_name',
        'last_name',
        'email',
        'phone_number',
        'gender',
        'dob',
        'state_id',
        'lga_id',
        'address',
        'next_of_kin_name',
        'next_of_kin_phone',
        'passport_photo',
    ],
    programme: [
        'faculty_id',
        'department_id',
        'program_id',
        'current_level',
        'admitted_session_id',
        'study_mode',
        'matriculation_number',
        'spgs_file_number',
    ],
    qualification: [
        'highest_entry_qualification',
        'entry_institution',
        'entry_course_of_study',
        'entry_class_of_degree',
        'entry_cgpa',
        'area_of_specialization',
        'password',
        'fee_policy',
        'scholarship_id',
    ],
};

const stepErrorCount = (step: StepKey): number => {
    const keys = Object.keys(form.errors);
    return stepErrorMap[step].filter((field) => keys.includes(field)).length;
};

const totalErrorCount = computed(() => Object.keys(form.errors).length);

const fullNamePreview = computed(() => {
    const full = `${form.first_name} ${form.last_name}`.trim();
    return full || 'New PG Scholar';
});

const initialsPreview = computed(() => {
    const f = form.first_name.trim().charAt(0).toUpperCase();
    const l = form.last_name.trim().charAt(0).toUpperCase();
    return `${f}${l}` || 'PG';
});

const formatStudyMode = (mode: string) =>
    mode
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());

const generatePassword = () => {
    const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    const lower = 'abcdefghijkmnpqrstuvwxyz';
    const digits = '23456789';
    const symbols = '@#$%&*!';
    const all = upper + lower + digits + symbols;

    const chars = [
        upper[Math.floor(Math.random() * upper.length)],
        lower[Math.floor(Math.random() * lower.length)],
        digits[Math.floor(Math.random() * digits.length)],
        symbols[Math.floor(Math.random() * symbols.length)],
    ];

    for (let i = 0; i < 8; i++) {
        chars.push(all[Math.floor(Math.random() * all.length)]);
    }

    form.password = chars.sort(() => Math.random() - 0.5).join('');
    showPassword.value = true;
};

const handlePhotoChange = (e: Event) => {
    const target = e.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;

    if (photoPreviewUrl.value) {
        URL.revokeObjectURL(photoPreviewUrl.value);
        photoPreviewUrl.value = null;
    }

    form.passport_photo = file;
    if (file) {
        photoPreviewUrl.value = URL.createObjectURL(file);
    }
};

const clearPhoto = () => {
    if (photoPreviewUrl.value) {
        URL.revokeObjectURL(photoPreviewUrl.value);
        photoPreviewUrl.value = null;
    }
    form.passport_photo = null;
    if (photoInputRef.value) {
        photoInputRef.value.value = '';
    }
};

onBeforeUnmount(() => {
    if (photoPreviewUrl.value) {
        URL.revokeObjectURL(photoPreviewUrl.value);
    }
});

const submit = () => {
    form.transform((data) => ({
        ...data,
        scholarship_id: data.scholarship_id === 'none' ? '' : data.scholarship_id,
    })).post(route('admin.pg_students.store'), {
        forceFormData: true,
        onError: () => {
            if (stepErrorCount('bio') > 0) {
                activeTab.value = 'bio';
            } else if (stepErrorCount('programme') > 0) {
                activeTab.value = 'programme';
            } else if (stepErrorCount('qualification') > 0) {
                activeTab.value = 'qualification';
            }
        },
    });
};
</script>

<template>
    <Head title="Enroll Postgraduate Student" />

    <AdminLayout :breadcrumbs="breadcrumbs">
        <div class="w-full p-4 sm:p-6 lg:p-8">
            <!-- Header -->
            <div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <Link
                        :href="route('admin.students.index')"
                        class="mb-1.5 inline-flex items-center gap-1.5 text-xs font-medium text-muted-foreground transition-colors hover:text-foreground"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" />
                        Back to Students
                    </Link>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-600/10 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-400">
                            <GraduationCap class="h-5 w-5" />
                        </div>
                        <div>
                            <h1 class="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Enroll Postgraduate (SPGS) Scholar
                            </h1>
                            <p class="text-xs text-muted-foreground sm:text-sm">
                                Dedicated Postgraduate onboarding flow &bull; PG programmes &amp; PG sessions only
                            </p>
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <Badge v-if="sessions.length === 0" variant="destructive" class="text-xs">
                        No Active PG Session Found
                    </Badge>
                    <Badge
                        v-else
                        variant="outline"
                        class="border-indigo-200 bg-indigo-50/70 text-indigo-700 dark:border-indigo-800 dark:bg-indigo-950/50 dark:text-indigo-300"
                    >
                        {{ sessions.length }} PG {{ sessions.length === 1 ? 'Session' : 'Sessions' }} &bull; {{ programmes.length }} PG Programmes
                    </Badge>
                </div>
            </div>

            <!-- Validation Error Banner -->
            <div
                v-if="totalErrorCount > 0"
                class="mb-6 flex items-start gap-3 rounded-lg border border-destructive/40 bg-destructive/10 p-3.5 text-sm text-destructive"
            >
                <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
                <div>
                    <p class="font-medium">
                        Please fix {{ totalErrorCount }} {{ totalErrorCount === 1 ? 'field' : 'fields' }} before completing enrollment.
                    </p>
                    <p class="text-xs opacity-90">
                        Tabs with errors are highlighted below.
                    </p>
                </div>
            </div>

            <form autocomplete="off" @submit.prevent="submit">
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <!-- Left: 3-Step Tabbed Wizard -->
                    <div class="lg:col-span-8 xl:col-span-9">
                        <Tabs v-model="activeTab" class="w-full">
                            <TabsList class="mb-4 grid h-auto w-full grid-cols-3 gap-1.5 rounded-xl bg-muted/60 p-1.5">
                                <TabsTrigger
                                    value="bio"
                                    class="flex items-center justify-center gap-2 rounded-lg py-2.5 text-xs font-medium sm:text-sm"
                                >
                                    <CheckCircle2
                                        v-if="bioComplete && stepErrorCount('bio') === 0"
                                        class="h-4 w-4 shrink-0 text-emerald-600"
                                    />
                                    <AlertCircle
                                        v-else-if="stepErrorCount('bio') > 0"
                                        class="h-4 w-4 shrink-0 text-destructive"
                                    />
                                    <User v-else class="h-4 w-4 shrink-0 text-muted-foreground" />
                                    <span class="truncate">1. Bio-Data</span>
                                    <Badge
                                        v-if="stepErrorCount('bio') > 0"
                                        variant="destructive"
                                        class="ml-0.5 h-4 px-1.5 text-[10px]"
                                    >
                                        {{ stepErrorCount('bio') }}
                                    </Badge>
                                </TabsTrigger>

                                <TabsTrigger
                                    value="programme"
                                    class="flex items-center justify-center gap-2 rounded-lg py-2.5 text-xs font-medium sm:text-sm"
                                >
                                    <CheckCircle2
                                        v-if="programmeComplete && stepErrorCount('programme') === 0"
                                        class="h-4 w-4 shrink-0 text-emerald-600"
                                    />
                                    <AlertCircle
                                        v-else-if="stepErrorCount('programme') > 0"
                                        class="h-4 w-4 shrink-0 text-destructive"
                                    />
                                    <GraduationCap v-else class="h-4 w-4 shrink-0 text-muted-foreground" />
                                    <span class="truncate">2. SPGS Programme</span>
                                    <Badge
                                        v-if="stepErrorCount('programme') > 0"
                                        variant="destructive"
                                        class="ml-0.5 h-4 px-1.5 text-[10px]"
                                    >
                                        {{ stepErrorCount('programme') }}
                                    </Badge>
                                </TabsTrigger>

                                <TabsTrigger
                                    value="qualification"
                                    class="flex items-center justify-center gap-2 rounded-lg py-2.5 text-xs font-medium sm:text-sm"
                                >
                                    <CheckCircle2
                                        v-if="qualificationComplete && stepErrorCount('qualification') === 0"
                                        class="h-4 w-4 shrink-0 text-emerald-600"
                                    />
                                    <AlertCircle
                                        v-else-if="stepErrorCount('qualification') > 0"
                                        class="h-4 w-4 shrink-0 text-destructive"
                                    />
                                    <Award v-else class="h-4 w-4 shrink-0 text-muted-foreground" />
                                    <span class="truncate">3. Entry &amp; Billing</span>
                                    <Badge
                                        v-if="stepErrorCount('qualification') > 0"
                                        variant="destructive"
                                        class="ml-0.5 h-4 px-1.5 text-[10px]"
                                    >
                                        {{ stepErrorCount('qualification') }}
                                    </Badge>
                                </TabsTrigger>
                            </TabsList>

                            <!-- Step 1: Bio-Data -->
                            <TabsContent value="bio" class="mt-0 space-y-5">
                                <Card>
                                    <CardHeader class="pb-4">
                                        <CardTitle class="flex items-center gap-2 text-base">
                                            <User class="h-4 w-4 text-indigo-600" />
                                            Scholar Bio-Data &amp; Contact
                                        </CardTitle>
                                        <CardDescription>
                                            Personal details, origin, and emergency contact.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent class="space-y-4">
                                        <!-- Photo + Names Row -->
                                        <div class="flex flex-col gap-4 sm:flex-row sm:items-start">
                                            <div class="shrink-0">
                                                <Label class="mb-1.5 block text-xs text-muted-foreground">
                                                    Passport Photo
                                                </Label>
                                                <div class="relative flex h-24 w-24 items-center justify-center overflow-hidden rounded-xl border-2 border-dashed border-muted-foreground/30 bg-muted/30 transition-colors hover:border-indigo-400">
                                                    <img
                                                        v-if="photoPreviewUrl"
                                                        :src="photoPreviewUrl"
                                                        alt="Passport preview"
                                                        class="h-full w-full object-cover"
                                                    />
                                                    <button
                                                        v-else
                                                        type="button"
                                                        class="flex h-full w-full flex-col items-center justify-center gap-1 text-[11px] text-muted-foreground"
                                                        @click="photoInputRef?.click()"
                                                    >
                                                        <ImagePlus class="h-5 w-5" />
                                                        <span>Upload</span>
                                                    </button>
                                                    <button
                                                        v-if="photoPreviewUrl"
                                                        type="button"
                                                        class="absolute right-1 top-1 rounded-full bg-background/90 p-0.5 text-foreground shadow-sm hover:bg-destructive hover:text-destructive-foreground"
                                                        title="Remove photo"
                                                        @click="clearPhoto"
                                                    >
                                                        <X class="h-3.5 w-3.5" />
                                                    </button>
                                                </div>
                                                <input
                                                    ref="photoInputRef"
                                                    type="file"
                                                    accept="image/*"
                                                    class="hidden"
                                                    @change="handlePhotoChange"
                                                />
                                                <p v-if="form.errors.passport_photo" class="mt-1 text-xs text-destructive">
                                                    {{ form.errors.passport_photo }}
                                                </p>
                                            </div>

                                            <div class="grid flex-1 grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div class="space-y-1.5">
                                                    <Label for="first_name">First Name *</Label>
                                                    <Input
                                                        id="first_name"
                                                        v-model="form.first_name"
                                                        autocomplete="off"
                                                        placeholder="e.g. Amina"
                                                        required
                                                    />
                                                    <p v-if="form.errors.first_name" class="text-xs text-destructive">
                                                        {{ form.errors.first_name }}
                                                    </p>
                                                </div>

                                                <div class="space-y-1.5">
                                                    <Label for="last_name">Last Name *</Label>
                                                    <Input
                                                        id="last_name"
                                                        v-model="form.last_name"
                                                        autocomplete="off"
                                                        placeholder="e.g. Bello"
                                                        required
                                                    />
                                                    <p v-if="form.errors.last_name" class="text-xs text-destructive">
                                                        {{ form.errors.last_name }}
                                                    </p>
                                                </div>

                                                <div class="space-y-1.5">
                                                    <Label for="pg_student_email">Email Address *</Label>
                                                    <Input
                                                        id="pg_student_email"
                                                        name="pg_student_email"
                                                        type="email"
                                                        v-model="form.email"
                                                        autocomplete="off"
                                                        placeholder="scholar@example.com"
                                                        required
                                                    />
                                                    <p v-if="form.errors.email" class="text-xs text-destructive">
                                                        {{ form.errors.email }}
                                                    </p>
                                                </div>

                                                <div class="space-y-1.5">
                                                    <Label for="phone_number">Phone Number *</Label>
                                                    <Input
                                                        id="phone_number"
                                                        v-model="form.phone_number"
                                                        autocomplete="off"
                                                        placeholder="08012345678"
                                                        required
                                                    />
                                                    <p v-if="form.errors.phone_number" class="text-xs text-destructive">
                                                        {{ form.errors.phone_number }}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Gender & DOB -->
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <Label>Gender *</Label>
                                                <Select v-model="form.gender">
                                                    <SelectTrigger>
                                                        <SelectValue placeholder="Select gender" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="male">Male</SelectItem>
                                                        <SelectItem value="female">Female</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <p v-if="form.errors.gender" class="text-xs text-destructive">
                                                    {{ form.errors.gender }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label for="dob">Date of Birth *</Label>
                                                <Input id="dob" type="date" v-model="form.dob" required />
                                                <p v-if="form.errors.dob" class="text-xs text-destructive">
                                                    {{ form.errors.dob }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Searchable State & LGA -->
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <Label>State of Origin *</Label>
                                                <SearchableSelect
                                                    v-model="form.state_id"
                                                    :items="stateItems"
                                                    placeholder="Select State"
                                                    search-placeholder="Search state..."
                                                    :error-class="Boolean(form.errors.state_id)"
                                                />
                                                <p v-if="form.errors.state_id" class="text-xs text-destructive">
                                                    {{ form.errors.state_id }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label>LGA *</Label>
                                                <SearchableSelect
                                                    v-model="form.lga_id"
                                                    :items="lgaItems"
                                                    :disabled="!form.state_id"
                                                    :placeholder="form.state_id ? 'Select LGA' : 'Select a state first'"
                                                    search-placeholder="Search LGA..."
                                                    :error-class="Boolean(form.errors.lga_id)"
                                                />
                                                <p v-if="form.errors.lga_id" class="text-xs text-destructive">
                                                    {{ form.errors.lga_id }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Address -->
                                        <div class="space-y-1.5">
                                            <Label for="address">Residential Address *</Label>
                                            <Input
                                                id="address"
                                                v-model="form.address"
                                                autocomplete="off"
                                                placeholder="Street address, city"
                                                required
                                            />
                                            <p v-if="form.errors.address" class="text-xs text-destructive">
                                                {{ form.errors.address }}
                                            </p>
                                        </div>

                                        <!-- Next of Kin -->
                                        <div class="grid grid-cols-1 gap-4 rounded-lg border bg-muted/20 p-3.5 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <Label for="next_of_kin_name">Next of Kin Name (Optional)</Label>
                                                <Input
                                                    id="next_of_kin_name"
                                                    v-model="form.next_of_kin_name"
                                                    autocomplete="off"
                                                    placeholder="Full name"
                                                />
                                            </div>
                                            <div class="space-y-1.5">
                                                <Label for="next_of_kin_phone">Next of Kin Phone (Optional)</Label>
                                                <Input
                                                    id="next_of_kin_phone"
                                                    v-model="form.next_of_kin_phone"
                                                    autocomplete="off"
                                                    placeholder="Phone number"
                                                />
                                            </div>
                                        </div>

                                        <div class="flex justify-end pt-2">
                                            <Button type="button" @click="activeTab = 'programme'">
                                                Continue to SPGS Programme
                                                <ArrowRight class="ml-2 h-4 w-4" />
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsContent>

                            <!-- Step 2: SPGS Programme & Session -->
                            <TabsContent value="programme" class="mt-0 space-y-5">
                                <Card>
                                    <CardHeader class="pb-4">
                                        <CardTitle class="flex items-center gap-2 text-base">
                                            <GraduationCap class="h-4 w-4 text-indigo-600" />
                                            SPGS Programme &amp; Admission Session
                                        </CardTitle>
                                        <CardDescription>
                                            Only Postgraduate programmes and PG admission sessions are listed here.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent class="space-y-4">
                                        <!-- Faculty & Department -->
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <Label>Faculty *</Label>
                                                <SearchableSelect
                                                    v-model="form.faculty_id"
                                                    :items="facultyItems"
                                                    placeholder="Select Faculty"
                                                    search-placeholder="Search faculty..."
                                                    :error-class="Boolean(form.errors.faculty_id)"
                                                />
                                                <p v-if="form.errors.faculty_id" class="text-xs text-destructive">
                                                    {{ form.errors.faculty_id }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label>Department *</Label>
                                                <SearchableSelect
                                                    v-model="form.department_id"
                                                    :items="departmentItems"
                                                    :disabled="!form.faculty_id"
                                                    :placeholder="form.faculty_id ? 'Select Department' : 'Select a faculty first'"
                                                    search-placeholder="Search department..."
                                                    :error-class="Boolean(form.errors.department_id)"
                                                />
                                                <p v-if="form.errors.department_id" class="text-xs text-destructive">
                                                    {{ form.errors.department_id }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- PG Programme + Inferred Tier Banner -->
                                        <div class="space-y-2">
                                            <Label>PG Programme *</Label>
                                            <SearchableSelect
                                                v-model="form.program_id"
                                                :items="programmeItems"
                                                :disabled="!form.department_id"
                                                :placeholder="
                                                    !form.department_id
                                                        ? 'Select a department first'
                                                        : programmeItems.length === 0
                                                          ? 'No PG programmes in this department'
                                                          : 'Select PG Programme'
                                                "
                                                search-placeholder="Search PG programme..."
                                                :error-class="Boolean(form.errors.program_id)"
                                            />
                                            <p v-if="form.errors.program_id" class="text-xs text-destructive">
                                                {{ form.errors.program_id }}
                                            </p>

                                            <div
                                                v-if="inferredDegree"
                                                class="flex flex-wrap items-center justify-between gap-2 rounded-lg border bg-muted/30 px-3 py-2 text-xs"
                                            >
                                                <div class="flex items-center gap-2">
                                                    <Sparkles class="h-3.5 w-3.5 text-indigo-600" />
                                                    <span class="text-muted-foreground">Auto-detected tier:</span>
                                                    <Badge variant="outline" :class="inferredDegree.badgeClass">
                                                        {{ inferredDegree.tier }}
                                                    </Badge>
                                                </div>
                                                <div class="flex items-center gap-1.5 font-medium text-foreground">
                                                    <Clock class="h-3.5 w-3.5 text-muted-foreground" />
                                                    {{ inferredDegree.duration }}
                                                </div>
                                            </div>
                                        </div>

                                        <!-- PG Level, PG Session, Study Mode -->
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                            <div class="space-y-1.5">
                                                <Label>PG Level *</Label>
                                                <Select v-model="form.current_level">
                                                    <SelectTrigger>
                                                        <SelectValue placeholder="Select PG Level" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            v-for="lvl in levels"
                                                            :key="lvl.value"
                                                            :value="lvl.value"
                                                        >
                                                            {{ lvl.label }}
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <p v-if="form.errors.current_level" class="text-xs text-destructive">
                                                    {{ form.errors.current_level }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label>PG Admission Session *</Label>
                                                <Select v-model="form.admitted_session_id">
                                                    <SelectTrigger>
                                                        <SelectValue placeholder="Select PG Session" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            v-for="session in sessions"
                                                            :key="session.id"
                                                            :value="session.id"
                                                        >
                                                            {{ session.name }}{{ session.is_current ? ' (Current)' : '' }}
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <p v-if="form.errors.admitted_session_id" class="text-xs text-destructive">
                                                    {{ form.errors.admitted_session_id }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label>Study Mode *</Label>
                                                <Select v-model="form.study_mode">
                                                    <SelectTrigger>
                                                        <SelectValue placeholder="Select Mode" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            v-for="mode in study_modes"
                                                            :key="mode"
                                                            :value="mode"
                                                        >
                                                            {{ formatStudyMode(mode) }}
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <p v-if="form.errors.study_mode" class="text-xs text-destructive">
                                                    {{ form.errors.study_mode }}
                                                </p>
                                            </div>
                                        </div>

                                        <!-- Identifiers -->
                                        <div class="grid grid-cols-1 gap-4 rounded-lg border bg-muted/20 p-3.5 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <Label for="matriculation_number">Matriculation Number (Optional)</Label>
                                                <Input
                                                    id="matriculation_number"
                                                    v-model="form.matriculation_number"
                                                    autocomplete="off"
                                                    placeholder="Leave blank to auto-generate"
                                                />
                                                <p v-if="form.errors.matriculation_number" class="text-xs text-destructive">
                                                    {{ form.errors.matriculation_number }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label for="spgs_file_number">SPGS File Number (Optional)</Label>
                                                <Input
                                                    id="spgs_file_number"
                                                    v-model="form.spgs_file_number"
                                                    autocomplete="off"
                                                    placeholder="e.g. SPGS/2025/0042"
                                                />
                                                <p v-if="form.errors.spgs_file_number" class="text-xs text-destructive">
                                                    {{ form.errors.spgs_file_number }}
                                                </p>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between pt-2">
                                            <Button type="button" variant="outline" @click="activeTab = 'bio'">
                                                <ArrowLeft class="mr-2 h-4 w-4" />
                                                Back
                                            </Button>
                                            <Button type="button" @click="activeTab = 'qualification'">
                                                Continue to Entry &amp; Billing
                                                <ArrowRight class="ml-2 h-4 w-4" />
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsContent>

                            <!-- Step 3: Entry Qualification, Billing & Access -->
                            <TabsContent value="qualification" class="mt-0 space-y-5">
                                <Card>
                                    <CardHeader class="pb-4">
                                        <CardTitle class="flex items-center gap-2 text-base">
                                            <Award class="h-4 w-4 text-indigo-600" />
                                            Prior Qualification &amp; Research Focus
                                        </CardTitle>
                                        <CardDescription>
                                            Previous degree used to admit this scholar into SPGS.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent class="space-y-4">
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <Label>Highest Entry Qualification *</Label>
                                                <Select v-model="form.highest_entry_qualification">
                                                    <SelectTrigger>
                                                        <SelectValue placeholder="Select Qualification" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem
                                                            v-for="q in qualification_types"
                                                            :key="q"
                                                            :value="q"
                                                        >
                                                            {{ q }}
                                                        </SelectItem>
                                                    </SelectContent>
                                                </Select>
                                                <p v-if="form.errors.highest_entry_qualification" class="text-xs text-destructive">
                                                    {{ form.errors.highest_entry_qualification }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label for="entry_institution">Awarding Institution *</Label>
                                                <Input
                                                    id="entry_institution"
                                                    v-model="form.entry_institution"
                                                    autocomplete="off"
                                                    placeholder="e.g. Ahmadu Bello University"
                                                    required
                                                />
                                                <p v-if="form.errors.entry_institution" class="text-xs text-destructive">
                                                    {{ form.errors.entry_institution }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label for="entry_course_of_study">Previous Course of Study *</Label>
                                                <Input
                                                    id="entry_course_of_study"
                                                    v-model="form.entry_course_of_study"
                                                    autocomplete="off"
                                                    placeholder="e.g. Computer Science"
                                                    required
                                                />
                                                <p v-if="form.errors.entry_course_of_study" class="text-xs text-destructive">
                                                    {{ form.errors.entry_course_of_study }}
                                                </p>
                                            </div>

                                            <div class="grid grid-cols-2 gap-3">
                                                <div class="space-y-1.5">
                                                    <Label for="entry_class_of_degree">Class of Degree</Label>
                                                    <Input
                                                        id="entry_class_of_degree"
                                                        v-model="form.entry_class_of_degree"
                                                        autocomplete="off"
                                                        placeholder="e.g. 2:1"
                                                    />
                                                </div>
                                                <div class="space-y-1.5">
                                                    <Label for="entry_cgpa">CGPA</Label>
                                                    <Input
                                                        id="entry_cgpa"
                                                        type="number"
                                                        step="0.01"
                                                        min="0"
                                                        max="5"
                                                        v-model="form.entry_cgpa"
                                                        placeholder="e.g. 4.12"
                                                    />
                                                    <p v-if="form.errors.entry_cgpa" class="text-xs text-destructive">
                                                        {{ form.errors.entry_cgpa }}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="space-y-1.5">
                                            <Label for="area_of_specialization">Area of Specialization / Research Interest (Optional)</Label>
                                            <Textarea
                                                id="area_of_specialization"
                                                v-model="form.area_of_specialization"
                                                rows="2"
                                                placeholder="Optional thesis/dissertation focus..."
                                            />
                                        </div>
                                    </CardContent>
                                </Card>

                                <Card>
                                    <CardHeader class="pb-4">
                                        <CardTitle class="flex items-center gap-2 text-base">
                                            <CreditCard class="h-4 w-4 text-indigo-600" />
                                            Portal Access &amp; PG Fee Billing
                                        </CardTitle>
                                        <CardDescription>
                                            Initial login credentials and PG tuition invoice setup.
                                        </CardDescription>
                                    </CardHeader>
                                    <CardContent class="space-y-4">
                                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <div class="space-y-1.5">
                                                <div class="flex items-center justify-between">
                                                    <Label for="pg_password">Initial Password *</Label>
                                                    <button
                                                        type="button"
                                                        class="inline-flex items-center gap-1 text-xs font-medium text-indigo-600 hover:text-indigo-500"
                                                        @click="generatePassword"
                                                    >
                                                        <RefreshCw class="h-3 w-3" />
                                                        Generate
                                                    </button>
                                                </div>
                                                <div class="relative">
                                                    <KeyRound class="pointer-events-none absolute left-3 top-2.5 h-4 w-4 text-muted-foreground" />
                                                    <Input
                                                        id="pg_password"
                                                        name="pg_student_password"
                                                        :type="showPassword ? 'text' : 'password'"
                                                        v-model="form.password"
                                                        autocomplete="new-password"
                                                        placeholder="Min. 8 characters"
                                                        class="pl-9 pr-9"
                                                        required
                                                    />
                                                    <button
                                                        type="button"
                                                        class="absolute right-2.5 top-2.5 text-muted-foreground hover:text-foreground"
                                                        :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                                        @click="showPassword = !showPassword"
                                                    >
                                                        <EyeOff v-if="showPassword" class="h-4 w-4" />
                                                        <Eye v-else class="h-4 w-4" />
                                                    </button>
                                                </div>
                                                <p v-if="form.errors.password" class="text-xs text-destructive">
                                                    {{ form.errors.password }}
                                                </p>
                                            </div>

                                            <div class="space-y-1.5">
                                                <Label>Fee Policy *</Label>
                                                <Select v-model="form.fee_policy">
                                                    <SelectTrigger>
                                                        <SelectValue placeholder="Select Policy" />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="admission_session">Admission Session Fee Schedule</SelectItem>
                                                        <SelectItem value="current_session">Current Session Fee Schedule</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>
                                        </div>

                                        <div v-if="scholarships && scholarships.length > 0" class="space-y-1.5">
                                            <Label>Scholarship / Grant (Optional)</Label>
                                            <Select v-model="form.scholarship_id">
                                                <SelectTrigger>
                                                    <SelectValue placeholder="None" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="none">No Scholarship</SelectItem>
                                                    <SelectItem
                                                        v-for="s in scholarships"
                                                        :key="s.id"
                                                        :value="s.id"
                                                    >
                                                        {{ s.name }} ({{ s.discount_type === 'percentage' ? `${s.discount_amount}%` : `₦${s.discount_amount}` }})
                                                    </SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2">
                                            <Button type="button" variant="outline" @click="activeTab = 'programme'">
                                                <ArrowLeft class="mr-2 h-4 w-4" />
                                                Back
                                            </Button>

                                            <Button type="submit" :disabled="form.processing" class="min-w-44">
                                                <Loader2 v-if="form.processing" class="mr-2 h-4 w-4 animate-spin" />
                                                <GraduationCap v-else class="mr-2 h-4 w-4" />
                                                {{ form.processing ? 'Enrolling Scholar...' : 'Enroll PG Scholar' }}
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsContent>
                        </Tabs>
                    </div>

                    <!-- Right: Sticky Live Scholar Dossier -->
                    <div class="lg:col-span-4 xl:col-span-3">
                        <div class="sticky top-6 space-y-4">
                            <Card class="overflow-hidden border-indigo-200/70 dark:border-indigo-900/60">
                                <div class="bg-gradient-to-r from-indigo-600 to-violet-600 px-5 py-4 text-white">
                                    <div class="flex items-center gap-3">
                                        <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-full border-2 border-white/40 bg-white/15 text-sm font-bold">
                                            <img
                                                v-if="photoPreviewUrl"
                                                :src="photoPreviewUrl"
                                                alt="Scholar"
                                                class="h-full w-full object-cover"
                                            />
                                            <span v-else>{{ initialsPreview }}</span>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="truncate text-sm font-semibold">
                                                {{ fullNamePreview }}
                                            </p>
                                            <p class="truncate text-xs text-indigo-100">
                                                {{ form.email || 'email@example.com' }}
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <CardContent class="space-y-4 p-5 text-xs">
                                    <div class="space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">Faculty</span>
                                            <span class="truncate text-right font-medium text-foreground">
                                                {{ selectedFaculty?.name ?? '—' }}
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">Department</span>
                                            <span class="truncate text-right font-medium text-foreground">
                                                {{ selectedDepartment?.name ?? '—' }}
                                            </span>
                                        </div>
                                        <div class="flex items-start justify-between gap-2">
                                            <span class="text-muted-foreground">Programme</span>
                                            <span class="text-right font-medium text-foreground">
                                                {{ selectedProgramme?.name ?? '—' }}
                                            </span>
                                        </div>
                                        <div v-if="inferredDegree" class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">Duration</span>
                                            <span class="font-medium text-indigo-600 dark:text-indigo-400">
                                                {{ inferredDegree.duration }}
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">PG Level &amp; Mode</span>
                                            <span class="font-medium text-foreground">
                                                {{ form.current_level }} &bull; {{ formatStudyMode(form.study_mode) }}
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">PG Session</span>
                                            <span class="font-medium text-foreground">
                                                {{ selectedSession?.name ?? '—' }}
                                            </span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">Billing Plan</span>
                                            <span class="font-medium text-foreground">
                                                {{ form.fee_policy === 'current_session' ? 'Current Session Fees' : 'Admission Session Fees' }}
                                            </span>
                                        </div>
                                        <div v-if="selectedScholarship" class="flex items-center justify-between gap-2">
                                            <span class="text-muted-foreground">Scholarship</span>
                                            <span class="truncate font-medium text-emerald-600">
                                                {{ selectedScholarship.name }}
                                            </span>
                                        </div>
                                    </div>

                                    <div class="border-t pt-3.5">
                                        <p class="mb-2 flex items-center gap-1.5 font-semibold text-foreground">
                                            <BookOpen class="h-3.5 w-3.5 text-indigo-600" />
                                            Enrollment Readiness
                                        </p>
                                        <div class="space-y-1.5">
                                            <button
                                                type="button"
                                                class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1 text-left transition-colors hover:bg-muted"
                                                @click="activeTab = 'bio'"
                                            >
                                                <span class="truncate">1. Scholar Bio-Data</span>
                                                <CheckCircle2 v-if="bioComplete" class="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                                                <span v-else class="shrink-0 text-[11px] text-muted-foreground">Incomplete</span>
                                            </button>
                                            <button
                                                type="button"
                                                class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1 text-left transition-colors hover:bg-muted"
                                                @click="activeTab = 'programme'"
                                            >
                                                <span class="truncate">2. SPGS Programme</span>
                                                <CheckCircle2 v-if="programmeComplete" class="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                                                <span v-else class="shrink-0 text-[11px] text-muted-foreground">Incomplete</span>
                                            </button>
                                            <button
                                                type="button"
                                                class="flex w-full items-center justify-between gap-2 rounded-md px-2 py-1 text-left transition-colors hover:bg-muted"
                                                @click="activeTab = 'qualification'"
                                            >
                                                <span class="truncate">3. Entry &amp; Password</span>
                                                <CheckCircle2 v-if="qualificationComplete" class="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                                                <span v-else class="shrink-0 text-[11px] text-muted-foreground">Incomplete</span>
                                            </button>
                                        </div>
                                    </div>

                                    <Button
                                        v-if="allStepsComplete"
                                        type="submit"
                                        class="w-full"
                                        :disabled="form.processing"
                                    >
                                        <Loader2 v-if="form.processing" class="mr-2 h-4 w-4 animate-spin" />
                                        <GraduationCap v-else class="mr-2 h-4 w-4" />
                                        {{ form.processing ? 'Enrolling...' : 'Enroll PG Scholar Now' }}
                                    </Button>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </AdminLayout>
</template>
