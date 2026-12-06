<script setup lang="ts">
import { Head, useForm, router, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import FeeRuleModal, { type FeeRuleConfig } from '@/components/Finance/FeeRuleModal.vue';
import { Card, CardHeader, CardTitle, CardDescription, CardContent, CardFooter } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Separator } from '@/components/ui/separator';
import { Badge } from '@/components/ui/badge';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { 
    ArrowLeft, Save, CheckCircle, AlertCircle, Plus, Edit, Trash2, Settings as SettingsIcon, 
    Calendar, CreditCard, BookOpen, LayoutDashboard, Sliders, Info, Activity, TrendingUp
} from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { route } from 'ziggy-js';
import { format } from 'date-fns';

interface Session {
    id: string;
    name: string;
    start_date: string;
    end_date: string;
    is_current: boolean;
    registration_enabled: boolean;
    applications_enabled: boolean;
    admissions_enabled: boolean;
    school_fee_payment_enabled: boolean;
    late_payment_deadline: string | null;
    late_fee_amount: number;
    second_semester_late_payment_deadline?: string | null;
    second_semester_late_fee_type?: 'fixed' | 'percentage';
    second_semester_late_fee_amount?: number;
    summer_fee_amount?: number | null;
    summer_max_units?: number | null;
    semesters: any[];
}

interface FeeType {
    id: number;
    name: string;
}

interface FeeConfiguration {
    id: number;
    fee_type_id: number;
    amount: number;
    fee_type: FeeType;
}

const props = defineProps<{
    session: Session;
    feeConfigurations: FeeConfiguration[];
    feeTypes: FeeType[];
    faculties?: any[];
    departments?: any[];
    programs?: any[];
}>();

const formatDateForInput = (dateStr: string | null) => {
    if (!dateStr) return '';
    try {
        const date = new Date(dateStr);
        const pad = (num: number) => String(num).padStart(2, '0');
        return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
    } catch (e) {
        return '';
    }
};

const settingsForm = useForm({
    registration_enabled: props.session.registration_enabled,
    applications_enabled: props.session.applications_enabled,
    admissions_enabled: props.session.admissions_enabled,
    school_fee_payment_enabled: props.session.school_fee_payment_enabled === undefined ? true : !!props.session.school_fee_payment_enabled,
    late_payment_deadline: formatDateForInput(props.session.late_payment_deadline),
    late_fee_amount: props.session.late_fee_amount || 0,
    second_semester_late_payment_deadline: formatDateForInput(props.session.second_semester_late_payment_deadline || null),
    second_semester_late_fee_type: (props.session.second_semester_late_fee_type || 'fixed') as 'fixed' | 'percentage',
    second_semester_late_fee_amount: props.session.second_semester_late_fee_amount || 0,
    summer_fee_amount: props.session.summer_fee_amount ?? '',
    summer_max_units: props.session.summer_max_units ?? '',
    sync_unpaid_invoices: true,
});

const syncLateFeesNow = () => {
    router.post(
        route('admin.sessions.sync_late_fees', props.session.id),
        {},
        {
            preserveScroll: true,
            onSuccess: () => Swal.fire('Synced', 'Unpaid school fee invoices have been updated with the current late fee.', 'success'),
        }
    );
};

const isFeeModalOpen = ref(false);
const selectedFeeConfig = ref<FeeRuleConfig | null>(null);

const isSemesterModalOpen = ref(false);
const semesterForm = useForm({
    id: '',
    name: '',
    registration_starts_at: '',
    registration_ends_at: '',
});

const formatDateOnlyForInput = (dateStr: string | null) => {
    if (!dateStr) return '';
    if (/^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
        return dateStr.slice(0, 10);
    }
    const date = new Date(dateStr);
    if (Number.isNaN(date.getTime())) return '';
    const pad = (num: number) => String(num).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
};

const openSemesterModal = (semester: any) => {
    semesterForm.id = semester.id;
    semesterForm.name = semester.name;
    semesterForm.registration_starts_at = formatDateOnlyForInput(semester.registration_starts_at);
    semesterForm.registration_ends_at = formatDateOnlyForInput(semester.registration_ends_at);
    isSemesterModalOpen.value = true;
};

const saveSemester = () => {
    semesterForm.put(route('admin.sessions.semesters.update', [props.session.id, semesterForm.id]), {
        onSuccess: () => {
             isSemesterModalOpen.value = false;
             Swal.fire('Saved', 'Semester dates updated.', 'success');
        }
    });
};

const isAddSemesterModalOpen = ref(false);
const addSemesterForm = useForm({
    name: 'Summer Semester',
    registration_starts_at: '',
    registration_ends_at: '',
});

const openAddSemesterModal = (presetName?: string) => {
    addSemesterForm.reset();
    if (presetName) {
        addSemesterForm.name = presetName;
    }
    isAddSemesterModalOpen.value = true;
};

const saveNewSemester = () => {
    addSemesterForm.post(route('admin.sessions.semesters.store', props.session.id), {
        onSuccess: () => {
            isAddSemesterModalOpen.value = false;
            Swal.fire('Created', `${addSemesterForm.name} added to session.`, 'success');
        }
    });
};

const deleteSemester = (semester: any) => {
    Swal.fire({
        title: `Delete ${semester.name}?`,
        text: 'Are you sure you want to remove this semester?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        confirmButtonText: 'Yes, Delete',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.sessions.semesters.destroy', [props.session.id, semester.id]), {
                onSuccess: () => Swal.fire('Deleted', 'Semester removed.', 'success'),
            });
        }
    });
};

const openFeeModal = (config?: FeeConfiguration) => {
    selectedFeeConfig.value = config ? (config as unknown as FeeRuleConfig) : null;
    isFeeModalOpen.value = true;
};

const deleteFee = (config: FeeConfiguration) => {
    Swal.fire({
        title: 'Remove Fee?',
        text: 'Are you sure you want to remove this fee configuration?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        confirmButtonText: 'Yes, remove it',
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('admin.sessions.fees.destroy', [props.session.id, config.id]), {
                onSuccess: () => Swal.fire('Deleted', 'Fee configuration removed.', 'success'),
            });
        }
    });
};

const saveSettings = () => {
    settingsForm.put(route('admin.sessions.settings', props.session.id), {
        onSuccess: () => Swal.fire('Saved', 'Session settings updated.', 'success'),
    });
};

const activateSession = () => {
    Swal.fire({
        title: 'Activate Session?',
        text: `Set ${props.session.name} as current? This will promote students and activate the First Semester.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Activate',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.sessions.activate', props.session.id));
        }
    });
};

const activateSemester = (semester: any) => {
    if (semester.is_current) return;

    Swal.fire({
        title: `Activate ${semester.name}?`,
        text: `Switching active semester for ${props.session.name}.`,
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: 'Yes, Switch',
    }).then((result) => {
        if (result.isConfirmed) {
             router.post(route('admin.sessions.semesters.activate', [props.session.id, semester.id]));
        }
    });
};

const formatCurrency = (val: number) => {
    return new Intl.NumberFormat('en-NG', { style: 'currency', currency: 'NGN' }).format(val);
};

const promoteStudents = () => {
    Swal.fire({
        title: 'Promote Students?',
        text: `Trigger academic promotion for students in ${props.session.name}? This will move all eligible students to their next level. This action should only be done once per session.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, Promote',
        confirmButtonColor: '#10b981',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.sessions.promote', props.session.id), {}, {
                onSuccess: () => {
                    Swal.fire('Success', 'Promotion process has been queued.', 'success');
                }
            });
        }
    });
};

console.log('SessionSettings mounted', props);
if (typeof route !== 'function') {
    console.error('Ziggy route function is not available!');
}
</script>

<template>
    <Head :title="`Session Settings - ${session.name}`" />
    <AdminLayout>
        <div class="p-6 space-y-8">
            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    <Button variant="ghost" size="icon" as="a" :href="route('admin.sessions.index')">
                        <ArrowLeft class="h-5 w-5" />
                    </Button>
                    <div>
                        <div class="flex items-center gap-3">
                            <h2 class="text-3xl font-bold tracking-tight text-gray-900">{{ session.name }}</h2>
                            <Badge v-if="session.is_current" variant="default" class="bg-green-600 hover:bg-green-700 text-sm px-2.5 py-0.5 shadow-sm">
                                Current
                            </Badge>
                             <Badge v-else variant="outline" class="text-gray-500">
                                Inactive
                            </Badge>
                        </div>
                        <p class="text-muted-foreground mt-1 flex items-center gap-2">
                             <Calendar class="h-4 w-4" />
                             {{ format(new Date(session.start_date), 'MMM yyyy') }} - {{ format(new Date(session.end_date), 'MMM yyyy') }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-3">
                    <Button v-if="session.is_current && session.type === 'regular'" @click="promoteStudents" variant="outline" class="border-emerald-600 text-emerald-700 hover:bg-emerald-50">
                        <TrendingUp class="mr-2 h-4 w-4" />
                        Promote Students
                    </Button>
                    <Button v-if="!session.is_current" @click="activateSession" class="bg-blue-600 hover:bg-blue-700">
                        <CheckCircle class="mr-2 h-4 w-4" />
                        Set as Current
                    </Button>
                </div>
            </div>

            <Separator />

            <!-- Tabbed Content -->
            <Tabs default-value="overview" class="space-y-6">
                <TabsList class="grid w-full grid-cols-2 md:w-auto md:inline-grid md:grid-cols-4 bg-muted/50 p-1">
                    <TabsTrigger value="overview" class="gap-2">
                        <LayoutDashboard class="h-4 w-4" /> 
                        Overview
                    </TabsTrigger>
                    <TabsTrigger value="configuration" class="gap-2">
                        <Sliders class="h-4 w-4" /> 
                        Settings
                    </TabsTrigger>
                    <TabsTrigger value="academics" class="gap-2">
                        <BookOpen class="h-4 w-4" /> 
                        Academics
                    </TabsTrigger>
                     <TabsTrigger value="financials" class="gap-2">
                        <CreditCard class="h-4 w-4" /> 
                        Financials
                    </TabsTrigger>
                </TabsList>

                <!-- Overview Tab -->
                <TabsContent value="overview" class="space-y-6">
                    <div class="grid gap-6 md:grid-cols-2 lg:grid-cols-4">
                         <Card>
                            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle class="text-sm font-medium">Total Semesters</CardTitle>
                                <BookOpen class="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div class="text-2xl font-bold">{{ session.semesters.length }}</div>
                            </CardContent>
                        </Card>
                        <Card>
                            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle class="text-sm font-medium">Configured Fees</CardTitle>
                                <CreditCard class="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div class="text-2xl font-bold">{{ feeConfigurations.length }}</div>
                            </CardContent>
                        </Card>
                         <Card>
                            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle class="text-sm font-medium">Registration Status</CardTitle>
                                <Activity class="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div class="text-2xl font-bold">
                                    <span v-if="session.registration_enabled" class="text-green-600">Active</span>
                                    <span v-else class="text-red-500">Closed</span>
                                </div>
                            </CardContent>
                        </Card>
                         <Card>
                            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-2">
                                <CardTitle class="text-sm font-medium">Admissions</CardTitle>
                                <Info class="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <div class="text-2xl font-bold">
                                    <span v-if="session.admissions_enabled" class="text-green-600">Open</span>
                                    <span v-else class="text-gray-500">Closed</span>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                    
                    <Card>
                        <CardHeader>
                             <CardTitle>Quick Summary</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div class="text-sm text-muted-foreground">
                                This academic session spans from <span class="font-medium text-foreground">{{ format(new Date(session.start_date), 'MMMM d, yyyy') }}</span> to <span class="font-medium text-foreground">{{ format(new Date(session.end_date), 'MMMM d, yyyy') }}</span>. 
                                It is currently <span :class="session.is_current ? 'text-green-600 font-medium' : 'text-gray-600 font-medium'">{{ session.is_current ? 'active' : 'inactive' }}</span>.
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <!-- Settings Tab -->
                <TabsContent value="configuration">
                     <Card>
                        <CardHeader>
                            <CardTitle>Feature Toggles</CardTitle>
                            <CardDescription>Control availability of key features for this session.</CardDescription>
                        </CardHeader>
                        <CardContent class="space-y-6">
                            <div class="flex items-center justify-between space-x-2">
                                <div class="grid gap-1">
                                    <Label class="text-base font-semibold">Course Registration</Label>
                                    <p class="text-sm text-muted-foreground">Allow students to register for courses.</p>
                                </div>
                                <Switch :checked="settingsForm.registration_enabled" @update:checked="val => settingsForm.registration_enabled = val" />
                            </div>
                            <Separator />
                            <div class="flex items-center justify-between space-x-2">
                                <div class="grid gap-1">
                                    <Label class="text-base font-semibold">Applications</Label>
                                    <p class="text-sm text-muted-foreground">Allow new applicants to apply for this session.</p>
                                </div>
                                <Switch :checked="settingsForm.applications_enabled" @update:checked="val => settingsForm.applications_enabled = val" />
                            </div>
                            <Separator />
                             <div class="flex items-center justify-between space-x-2">
                                <div class="grid gap-1">
                                    <Label class="text-base font-semibold">Admissions Status</Label>
                                    <p class="text-sm text-muted-foreground">Allow applicants to check admission status.</p>
                                </div>
                                <Switch :checked="settingsForm.admissions_enabled" @update:checked="val => settingsForm.admissions_enabled = val" />
                            </div>
                            <Separator />
                            <div class="flex items-center justify-between space-x-2">
                                <div class="grid gap-1">
                                    <Label class="text-base font-semibold">School Fee Payment Status</Label>
                                    <p class="text-sm text-muted-foreground">Allow students to make school fee payments for this session.</p>
                                </div>
                                <Switch :checked="settingsForm.school_fee_payment_enabled" @update:checked="val => settingsForm.school_fee_payment_enabled = val" />
                            </div>
                            <Separator />
                            <div class="grid gap-2">
                                <Label class="text-base font-semibold">Late Payment Fine Deadline</Label>
                                <p class="text-sm text-muted-foreground">The date and time after which late fee fines will be applied.</p>
                                <Input type="datetime-local" v-model="settingsForm.late_payment_deadline" class="max-w-md" />
                            </div>
                            <Separator />
                            <div class="grid gap-2">
                                <Label class="text-base font-semibold">Late Payment Fine Amount (NGN)</Label>
                                <p class="text-sm text-muted-foreground">The fine amount applied to school fee invoices after the deadline passes.</p>
                                <Input type="number" step="0.01" min="0" v-model="settingsForm.late_fee_amount" class="max-w-md" placeholder="e.g. 125000.00" />
                            </div>
                            <Separator />
                            <div class="grid gap-2">
                                <Label class="text-base font-semibold">Summer Base Fee Override (NGN)</Label>
                                <p class="text-sm text-muted-foreground">Optional per-session base fee for Summer Semester. Leave blank to use the global System Settings default (₦100,000).</p>
                                <Input type="number" step="0.01" min="0" v-model="settingsForm.summer_fee_amount" class="max-w-md" placeholder="Leave blank for global default (100000)" />
                            </div>
                            <div class="grid gap-2">
                                <Label class="text-base font-semibold">Summer Max Credit Units Override</Label>
                                <p class="text-sm text-muted-foreground">Optional per-session maximum credit units for Summer Semester. Leave blank to use the global System Settings default (20).</p>
                                <Input type="number" step="1" min="1" max="60" v-model="settingsForm.summer_max_units" class="max-w-md" placeholder="Leave blank for global default (20)" />
                            </div>
                            <Separator />
                            <div class="space-y-4">
                                <div>
                                    <h4 class="text-base font-semibold">Second Semester Penalty (Partial &amp; Pending Invoices)</h4>
                                    <p class="text-sm text-muted-foreground">Applies in Second Semester to returning students with pending or partial school fee invoices (excludes freshers and waived scholarships).</p>
                                </div>
                                <div class="grid gap-4 sm:grid-cols-3">
                                    <div class="grid gap-2">
                                        <Label class="text-sm font-medium">2nd Semester Deadline</Label>
                                        <Input type="datetime-local" v-model="settingsForm.second_semester_late_payment_deadline" />
                                    </div>
                                    <div class="grid gap-2">
                                        <Label class="text-sm font-medium">Penalty Type</Label>
                                        <Select v-model="settingsForm.second_semester_late_fee_type">
                                            <SelectTrigger>
                                                <SelectValue placeholder="Select type" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="fixed">Flat Amount (NGN)</SelectItem>
                                                <SelectItem value="percentage">Percentage (%) of Balance</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <div class="grid gap-2">
                                        <Label class="text-sm font-medium">
                                            {{ settingsForm.second_semester_late_fee_type === 'percentage' ? 'Penalty Rate (%)' : 'Penalty Amount (NGN)' }}
                                        </Label>
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            :max="settingsForm.second_semester_late_fee_type === 'percentage' ? 100 : undefined"
                                            v-model="settingsForm.second_semester_late_fee_amount"
                                            :placeholder="settingsForm.second_semester_late_fee_type === 'percentage' ? 'e.g. 10' : 'e.g. 25000.00'"
                                        />
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center space-x-2 pt-2">
                                <Switch id="sync_unpaid_invoices" :checked="settingsForm.sync_unpaid_invoices" @update:checked="settingsForm.sync_unpaid_invoices = $event" />
                                <Label for="sync_unpaid_invoices" class="text-sm font-medium cursor-pointer">
                                    Also update all existing unpaid (pending &amp; partial) school fee invoices with applicable fines
                                </Label>
                            </div>
                        </CardContent>
                        <CardFooter class="bg-muted/20 border-t p-4 flex flex-wrap gap-2 justify-end">
                            <Button type="button" variant="outline" @click="syncLateFeesNow" :disabled="settingsForm.processing || (Number(settingsForm.late_fee_amount) <= 0 && Number(settingsForm.second_semester_late_fee_amount) <= 0)">
                                Re-sync Unpaid Invoices
                            </Button>
                            <Button @click="saveSettings" :disabled="settingsForm.processing">
                                <Save class="mr-2 h-4 w-4" /> Save Changes
                            </Button>
                        </CardFooter>
                    </Card>
                </TabsContent>

                <!-- Academics Tab -->
                <TabsContent value="academics">
                     <Card>
                        <CardHeader class="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>Semesters Management</CardTitle>
                                <CardDescription>Manage registration dates, active status, or add additional semesters (e.g. Summer Semester) to this session.</CardDescription>
                            </div>
                            <Button @click="openAddSemesterModal('Summer Semester')" class="bg-purple-600 hover:bg-purple-700 text-white gap-2">
                                <Plus class="h-4 w-4" /> Add Semester
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <div class="space-y-4">
                                <div v-for="semester in session.semesters" :key="semester.id" class="p-4 border rounded-lg flex justify-between items-center bg-card hover:bg-muted/20 transition-colors">
                                    <div class="flex items-center gap-4">
                                         <div class="bg-primary/10 p-2.5 rounded-full">
                                            <Calendar class="h-5 w-5 text-primary" />
                                        </div>
                                        <div class="grid gap-1">
                                            <div class="flex items-center gap-2">
                                                <span class="font-semibold text-base">{{ semester.name }}</span>
                                                <Badge v-if="semester.is_current" variant="secondary" class="bg-green-100 text-green-800 text-xs">Active Semester</Badge>
                                            </div>
                                            <div class="text-sm text-muted-foreground flex flex-col md:flex-row gap-1 md:gap-4">
                                                <span class="flex items-center gap-1">
                                                    <span class="font-medium">Opens:</span> 
                                                    {{ semester.registration_starts_at ? format(new Date(semester.registration_starts_at), 'MMM d, yyyy') : 'Always Open' }}
                                                </span>
                                                <span class="hidden md:inline text-gray-300">|</span>
                                                 <span class="flex items-center gap-1">
                                                    <span class="font-medium">Closes:</span> 
                                                    {{ semester.registration_ends_at ? format(new Date(semester.registration_ends_at), 'MMM d, yyyy') : 'Never' }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <Button 
                                            v-if="!semester.is_current" 
                                            size="sm" 
                                            variant="secondary"
                                            class="bg-green-100 text-green-700 hover:bg-green-200"
                                            @click="activateSemester(semester)"
                                        >
                                            Activate
                                        </Button>
                                        <Button variant="outline" size="sm" @click="openSemesterModal(semester)">
                                            <Edit class="h-4 w-4 mr-2" /> Edit Dates
                                        </Button>
                                        <Button v-if="!semester.is_current" variant="ghost" size="sm" class="text-red-500 hover:text-red-700 hover:bg-red-50" @click="deleteSemester(semester)">
                                            <Trash2 class="h-4 w-4" />
                                        </Button>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <!-- Financials Tab -->
                <TabsContent value="financials">
                     <Card>
                        <CardHeader class="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle>Session Fees</CardTitle>
                                <CardDescription>Manage base fees and global configuration.</CardDescription>
                            </div>
                            <div class="flex gap-2">
                                <Link :href="route('admin.finance.session.fees', session.id)">
                                    <Button variant="outline" size="sm">
                                        <SettingsIcon class="mr-2 h-4 w-4" /> Manage All Rules
                                    </Button>
                                </Link>
                                <Button size="sm" @click="openFeeModal()">
                                    <Plus class="mr-2 h-4 w-4" /> Add Quick Fee
                                </Button>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Fee Type</TableHead>
                                        <TableHead>Target Semester</TableHead>
                                        <TableHead>Billing Mode</TableHead>
                                        <TableHead>Amount</TableHead>
                                        <TableHead class="text-right">Actions</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-for="config in feeConfigurations" :key="config.id">
                                        <TableCell class="font-medium">
                                            <div class="flex items-center gap-2">
                                                <div class="bg-muted p-1.5 rounded-md">
                                                    <CreditCard class="h-4 w-4 text-muted-foreground" />
                                                </div>
                                                {{ config.fee_type?.name }}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge v-if="config.semester" variant="outline" class="bg-purple-50 text-purple-700 border-purple-200">
                                                {{ config.semester.name }}
                                            </Badge>
                                            <span v-else class="text-xs text-muted-foreground">All Semesters</span>
                                        </TableCell>
                                        <TableCell>
                                            <Badge v-if="config.is_per_course" class="bg-amber-100 text-amber-800 border-amber-300">
                                                Per Course
                                            </Badge>
                                            <span v-else class="text-xs text-muted-foreground">Flat / Session</span>
                                        </TableCell>
                                        <TableCell class="font-mono font-medium">
                                            {{ formatCurrency(config.amount) }}
                                            <span v-if="config.is_per_course" class="text-xs text-muted-foreground font-sans">/ course</span>
                                        </TableCell>
                                        <TableCell class="text-right">
                                            <Button variant="ghost" size="icon" @click="openFeeModal(config)">
                                                <Edit class="h-4 w-4 text-gray-500" />
                                            </Button>
                                             <Button variant="ghost" size="icon" class="text-red-500 hover:text-red-700 hover:bg-red-50" @click="deleteFee(config)">
                                                <Trash2 class="h-4 w-4" />
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                    <TableRow v-if="feeConfigurations.length === 0">
                                        <TableCell colspan="5" class="text-center text-muted-foreground py-8">
                                            <div class="flex flex-col items-center gap-2">
                                                <AlertCircle class="h-8 w-8 text-gray-300" />
                                                <p>No fees configured for this session yet.</p>
                                                <Button variant="link" size="sm" class="text-blue-600" @click="openFeeModal()">Add First Fee</Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </div>

        <!-- Add/Edit Fee Dialog -->
        <FeeRuleModal
            v-model:open="isFeeModalOpen"
            :session="session"
            :fee-types="feeTypes"
            :config="selectedFeeConfig"
            :faculties="faculties"
            :departments="departments"
            :programs="programs"
            submit-mode="finance"
        />

        <!-- Edit Semester Dialog -->
        <Dialog :open="isSemesterModalOpen" @update:open="isSemesterModalOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit {{ semesterForm.name }} Dates</DialogTitle>
                    <DialogDescription>
                        Set the registration window for this semester. Leave empty for continuous access.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 py-4">
                    <div class="grid gap-2">
                        <Label for="reg_start">Registration Opens</Label>
                        <Input id="reg_start" type="date" v-model="semesterForm.registration_starts_at" />
                        <p v-if="semesterForm.errors.registration_starts_at" class="text-sm text-red-500">{{ semesterForm.errors.registration_starts_at }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="reg_end">Registration Closes</Label>
                        <Input id="reg_end" type="date" v-model="semesterForm.registration_ends_at" />
                        <p v-if="semesterForm.errors.registration_ends_at" class="text-sm text-red-500">{{ semesterForm.errors.registration_ends_at }}</p>
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="isSemesterModalOpen = false">Cancel</Button>
                    <Button @click="saveSemester" :disabled="semesterForm.processing">
                        {{ semesterForm.processing ? 'Saving...' : 'Save' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <!-- Add Semester Dialog -->
        <Dialog :open="isAddSemesterModalOpen" @update:open="isAddSemesterModalOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add Semester to {{ session.name }}</DialogTitle>
                    <DialogDescription>
                        Create an additional semester (such as Summer Semester, Third Semester, or Special Resit Semester) for this session.
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 py-4">
                    <div class="grid gap-2">
                        <Label for="add_semester_name">Semester Name</Label>
                        <Input id="add_semester_name" v-model="addSemesterForm.name" placeholder="e.g. Summer Semester" />
                        <p v-if="addSemesterForm.errors.name" class="text-sm text-red-500">{{ addSemesterForm.errors.name }}</p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="add_reg_start">Registration Opens (Optional)</Label>
                        <Input id="add_reg_start" type="date" v-model="addSemesterForm.registration_starts_at" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="add_reg_end">Registration Closes (Optional)</Label>
                        <Input id="add_reg_end" type="date" v-model="addSemesterForm.registration_ends_at" />
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="isAddSemesterModalOpen = false">Cancel</Button>
                    <Button @click="saveNewSemester" :disabled="addSemesterForm.processing" class="bg-purple-600 hover:bg-purple-700 text-white">
                        {{ addSemesterForm.processing ? 'Adding...' : 'Add Semester' }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AdminLayout>
</template>
