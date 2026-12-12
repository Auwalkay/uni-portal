<script setup lang="ts">
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { 
    Shield, 
    Users, 
    Key, 
    Settings2, 
    ChevronRight,
    UserCheck,
    Lock,
    Globe,
    Database,
    Bell,
    ShieldAlert,
    Award,
    Hash,
    CreditCard,
    Home,
    BookOpen,
    GraduationCap,
    Video
} from 'lucide-vue-next';
import { route } from 'ziggy-js';
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
  CardFooter,
} from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import Swal from 'sweetalert2';
import { computed, ref } from 'vue';

const props = defineProps<{
    stats: {
        roles_count: number;
        permissions_count: number;
        admin_users: number;
        staff_users: number;
    },
    settings: {
        matric_format: string;
        matric_format_pg: string;
        admin_charge_amount: string | number;
        admin_charge_enabled: boolean;
        admin_charge_splittable: boolean;
        summer_fee_amount: string | number;
        summer_per_course_fee?: string | number;
        summer_max_units?: number;
        payment_gateway: string;
        application_fee: string | number;
        pg_application_fee: string | number;
        enforce_school_fee_for_results: boolean;
        enforce_hostel_fee_for_results: boolean;
        enable_exam_card_download: boolean;
        enable_hostel_booking: boolean;
        hostel_booking_expiry_days?: number;
        promote_pending_payments: boolean;
        late_fee_enabled: boolean;
        enable_lecturer_self_course_allocation?: boolean;
        lecturer_self_allocation_min_units?: number;
        lecturer_self_allocation_max_units?: number;
        lecturer_self_allocation_max_courses?: number;
        enforce_attendance_for_exam_docket?: boolean;
        attendance_exam_docket_min_percentage?: number;
    },
    googleMeetStatus?: {
        configured: boolean;
        connected: boolean;
        email?: string | null;
    };
}>();

// Breadcrumbs
const breadcrumbs = [
    { title: 'System Settings', href: '/admin/settings' }
];

const form = useForm({
    key: 'matric_format',
    value: props.settings.matric_format
});

const pgMatricForm = useForm({
    key: 'matric_format_pg',
    value: props.settings.matric_format_pg
});

const adminChargeForm = useForm({
    amount: props.settings.admin_charge_amount,
    enabled: props.settings.admin_charge_enabled,
    splittable: props.settings.admin_charge_splittable
});

const summerFeeForm = useForm({
    amount: props.settings.summer_fee_amount ?? 100000,
    per_course_fee: props.settings.summer_per_course_fee ?? 0,
    max_units: props.settings.summer_max_units ?? 20,
});

const gatewayForm = useForm({
    gateway: props.settings.payment_gateway
});

const activeGroupTab = ref('general');

const appFeeForm = useForm({
    amount: props.settings.application_fee
});

const pgAppFeeForm = useForm({
    amount: props.settings.pg_application_fee
});

const resultVisibilityForm = useForm({
    schoolFee: props.settings.enforce_school_fee_for_results,
    hostelFee: props.settings.enforce_hostel_fee_for_results
});

const examCardForm = useForm({
    enabled: props.settings.enable_exam_card_download
});

const examDocketAttendanceForm = useForm({
    enabled: props.settings.enforce_attendance_for_exam_docket ?? false,
    minPercentage: props.settings.attendance_exam_docket_min_percentage ?? 75,
});

const hostelBookingForm = useForm({
    enabled: props.settings.enable_hostel_booking,
    expiryDays: props.settings.hostel_booking_expiry_days ?? 2,
});

const promotionForm = useForm({
    promotePendingPayments: props.settings.promote_pending_payments
});

const lateFeeForm = useForm({
    enabled: props.settings.late_fee_enabled
});

const selfAllocationForm = useForm({
    enabled: props.settings.enable_lecturer_self_course_allocation ?? true,
    min_units: props.settings.lecturer_self_allocation_min_units ?? 6,
    max_units: props.settings.lecturer_self_allocation_max_units ?? 24,
    max_courses: props.settings.lecturer_self_allocation_max_courses ?? 5,
});

const submitSelfAllocationSettings = () => {
    router.post(route('admin.settings.update'), { 
        key: 'enable_lecturer_self_course_allocation', 
        value: selfAllocationForm.enabled ? '1' : '0' 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            router.post(route('admin.settings.update'), { 
                key: 'lecturer_self_allocation_min_units', 
                value: String(selfAllocationForm.min_units) 
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    router.post(route('admin.settings.update'), { 
                        key: 'lecturer_self_allocation_max_units', 
                        value: String(selfAllocationForm.max_units) 
                    }, {
                        preserveScroll: true,
                        onSuccess: () => {
                            router.post(route('admin.settings.update'), { 
                                key: 'lecturer_self_allocation_max_courses', 
                                value: String(selfAllocationForm.max_courses) 
                            }, {
                                preserveScroll: true,
                                onSuccess: () => {
                                    Swal.fire({
                                        icon: 'success',
                                        title: 'Updated',
                                        text: 'Lecturer self-allocation settings saved successfully.',
                                        toast: true,
                                        position: 'top-end',
                                        showConfirmButton: false,
                                        timer: 3000
                                    });
                                }
                            });
                        }
                    });
                }
            });
        }
    });
};

const submitLateFeeSetting = () => {
    router.post(route('admin.settings.update'), { 
        key: 'late_fee_enabled', 
        value: lateFeeForm.enabled ? 'true' : 'false' 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'Late payment fine override settings updated successfully',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const submitResultVisibility = () => {
    router.post(route('admin.settings.update'), { 
        key: 'enforce_school_fee_for_results', 
        value: resultVisibilityForm.schoolFee ? 'true' : 'false' 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            router.post(route('admin.settings.update'), { 
                key: 'enforce_hostel_fee_for_results', 
                value: resultVisibilityForm.hostelFee ? 'true' : 'false' 
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Updated',
                        text: 'Result visibility settings updated successfully',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3000
                    });
                }
            });
        }
    });
};

const submitExamCardSetting = () => {
    router.post(route('admin.settings.update'), { 
        key: 'enable_exam_card_download', 
        value: examCardForm.enabled ? 'true' : 'false' 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            router.post(route('admin.settings.update'), {
                key: 'enforce_attendance_for_exam_docket',
                value: examDocketAttendanceForm.enabled ? '1' : '0'
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    router.post(route('admin.settings.update'), {
                        key: 'attendance_exam_docket_min_percentage',
                        value: String(examDocketAttendanceForm.minPercentage)
                    }, {
                        preserveScroll: true,
                        onSuccess: () => {
                            Swal.fire({
                                icon: 'success',
                                title: 'Updated',
                                text: 'Exam card and attendance clearance settings updated successfully',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 3000
                            });
                        }
                    });
                }
            });
        }
    });
};

const submitHostelBookingSetting = () => {
    router.post(route('admin.settings.update'), { 
        key: 'enable_hostel_booking', 
        value: hostelBookingForm.enabled ? 'true' : 'false' 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            router.post(route('admin.settings.update'), {
                key: 'hostel_booking_expiry_days',
                value: String(hostelBookingForm.expiryDays || 2)
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Updated',
                        text: 'Hostel booking availability and reservation expiry window updated successfully',
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3000
                    });
                }
            });
        }
    });
};

const submitPromotionSetting = () => {
    router.post(route('admin.settings.update'), { 
        key: 'promote_pending_payments', 
        value: promotionForm.promotePendingPayments ? 'true' : 'false' 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'Student promotion settings updated successfully',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const submitSetting = () => {
    form.post(route('admin.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'System setting updated successfully',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const submitSummerPerCourseFee = () => {
    router.post(route('admin.settings.update'), {
        key: 'summer_per_course_fee',
        value: summerFeeForm.per_course_fee,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'Summer per-course fee updated',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
            });
        },
    });
};

const submitSummerMaxUnits = () => {
    router.post(route('admin.settings.update'), {
        key: 'summer_max_units',
        value: summerFeeForm.max_units,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'Summer semester max credit units updated',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
            });
        },
    });
};

const submitSummerFee = () => {
    router.post(route('admin.settings.update'), {
        key: 'summer_fee_amount',
        value: summerFeeForm.amount,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'Summer semester base fee updated',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000,
            });
        },
    });
};

const submitAdminCharge = () => {
    router.post(route('admin.settings.update'), { 
        key: 'admin_charge_amount', 
        value: adminChargeForm.amount 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            router.post(route('admin.settings.update'), { 
                key: 'admin_charge_enabled', 
                value: adminChargeForm.enabled 
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    router.post(route('admin.settings.update'), { 
                        key: 'admin_charge_splittable', 
                        value: adminChargeForm.splittable 
                    }, {
                        preserveScroll: true,
                        onSuccess: () => {
                            Swal.fire({
                                icon: 'success',
                                title: 'Updated',
                                text: 'Administrative charge settings updated',
                                toast: true,
                                position: 'top-end',
                                showConfirmButton: false,
                                timer: 3000
                            });
                        }
                    });
                }
            });
        }
    });
};

const updateGateway = (gateway: string) => {
    gatewayForm.gateway = gateway;
    router.post(route('admin.settings.update'), { 
        key: 'payment_gateway', 
        value: gateway 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Gateway Switched',
                text: `System now using ${gateway.charAt(0).toUpperCase() + gateway.slice(1)}`,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const submitAppFee = () => {
    router.post(route('admin.settings.update'), { 
        key: 'application_fee', 
        value: appFeeForm.amount 
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'UG Application fee updated successfully',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const submitPgAppFee = () => {
    router.post(route('admin.settings.update'), {
        key: 'pg_application_fee',
        value: pgAppFeeForm.amount
    }, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'PG Application fee updated successfully',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const matricPreview = computed(() => {
    const year = new Date().getFullYear().toString().slice(-2);
    const random = '1234';
    const sequence = '001';
    const dept = 'SEN';
    const faculty = 'ENG';
    return form.value
        ? form.value.replace('{YEAR}', year.toString())
                    .replace('{RANDOM}', random)
                    .replace('{SEQUENCE}', sequence)
                    .replace('{DEPT}', dept)
                    .replace('{FACULTY}', faculty)
        : '---';
});

const pgMatricPreview = computed(() => {
    const year = new Date().getFullYear().toString();
    const random = '1234';
    const sequence = '001';
    const progCode = 'MSC';
    const dept = 'CSC';
    const faculty = 'SCI';
    const stream = 'PG';
    return pgMatricForm.value
        ? pgMatricForm.value
            .replace(/\{YEAR\}/gi, year)
            .replace(/\{PROG_CODE\}/gi, progCode)
            .replace(/\{STREAM\}/gi, stream)
            .replace(/\{RANDOM\}/gi, random)
            .replace(/\{SEQUENCE\}/gi, sequence)
            .replace(/\{DEPT_CODE\}|\{DEPT\}/gi, dept)
            .replace(/\{FAC_CODE\}|\{FACULTY\}/gi, faculty)
        : '---';
});

const submitPgMatricSetting = () => {
    pgMatricForm.post(route('admin.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                icon: 'success',
                title: 'Updated',
                text: 'PG matriculation number format updated successfully',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3000
            });
        }
    });
};

const settingsModules = [
    {
        title: 'Roles & Permissions',
        description: 'Define system roles and assign specific permissions to control user access levels.',
        icon: Shield,
        href: route('admin.settings.roles.index'),
        color: 'text-indigo-600',
        bgColor: 'bg-indigo-50 dark:bg-indigo-900/20',
        stats: `${props.stats.roles_count} Roles Defined`
    },
    {
        title: 'User Access Control',
        description: 'Manage all system users, assign roles, and audit account statuses.',
        icon: Users,
        href: route('admin.users.index'),
        color: 'text-blue-600',
        bgColor: 'bg-blue-50 dark:bg-blue-900/20',
        stats: `${props.stats.admin_users + props.stats.staff_users} Core Personnel`
    },
    {
        title: 'Designations',
        description: 'Manage staff designations and ranks across the university departments.',
        icon: Award,
        href: route('admin.designations.index'),
        color: 'text-rose-600',
        bgColor: 'bg-rose-50 dark:bg-rose-900/20',
        stats: 'Dynamic Ranks'
    },
    {
        title: 'System Logs',
        description: 'Monitor administrative actions and track system-wide changes through audit logs.',
        icon: Database,
        href: route('admin.settings.logs.index'),
        color: 'text-slate-600',
        bgColor: 'bg-slate-50 dark:bg-slate-900/20',
        stats: 'Auto-logging Active'
    }
];
</script>

<template>
    <Head title="System Settings" />

    <AdminLayout :breadcrumbs="breadcrumbs">
        <div class="py-8 px-6 space-y-6 w-full">
            
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
                <div>
                    <h1 class="text-3xl font-bold tracking-tight text-foreground">System Settings</h1>
                    <p class="text-muted-foreground mt-1">Central hub for university portal administration, academic stream policies, and access control.</p>
                </div>
                
                <Badge variant="outline" class="px-3 py-1 border-primary/20 text-primary font-bold">
                    <ShieldAlert class="w-4 h-4 mr-2" /> Administrator Mode
                </Badge>
            </div>

            <Tabs v-model="activeGroupTab" class="w-full space-y-6">
                <TabsList class="grid w-full max-w-xl grid-cols-3 h-auto p-1 rounded-xl bg-muted/60">
                    <TabsTrigger value="general" class="flex items-center justify-center gap-2 py-2.5 rounded-lg text-xs sm:text-sm font-medium">
                        <Settings2 class="w-4 h-4" />
                        <span>General</span>
                    </TabsTrigger>
                    <TabsTrigger value="ug" class="flex items-center justify-center gap-2 py-2.5 rounded-lg text-xs sm:text-sm font-medium">
                        <BookOpen class="w-4 h-4" />
                        <span>Undergraduate (UG)</span>
                    </TabsTrigger>
                    <TabsTrigger value="pg" class="flex items-center justify-center gap-2 py-2.5 rounded-lg text-xs sm:text-sm font-medium">
                        <GraduationCap class="w-4 h-4" />
                        <span>Postgraduate (SPGS)</span>
                    </TabsTrigger>
                </TabsList>

                <!-- UG Tab -->
                <TabsContent value="ug" class="mt-0 space-y-6">
                    <div class="grid gap-6 md:grid-cols-2">
                        <Card class="border-primary/20 bg-primary/5">
                            <CardHeader class="flex flex-row items-center gap-4">
                                <div class="bg-primary/10 p-3 rounded-xl text-primary">
                                    <Hash class="w-6 h-6" />
                                </div>
                                <div>
                                    <CardTitle>UG Matriculation Format</CardTitle>
                                    <CardDescription>Default matriculation number pattern for Undergraduate students.</CardDescription>
                                </div>
                            </CardHeader>
                            <CardContent class="space-y-4">
                                <div class="space-y-2">
                                    <Label for="matric_format">Format Pattern</Label>
                                    <Input 
                                        id="matric_format" 
                                        v-model="form.value" 
                                        placeholder="MIU{YEAR}{SEQUENCE}" 
                                    />
                                    <div class="bg-white dark:bg-slate-900 border rounded-xl p-3 text-center">
                                        <p class="text-[10px] text-muted-foreground uppercase font-bold tracking-widest mb-1">UG Preview</p>
                                        <p class="text-xl font-black font-mono tracking-tighter text-primary">{{ matricPreview }}</p>
                                    </div>
                                    <p class="text-[10px] text-muted-foreground uppercase font-bold tracking-wider">
                                        Placeholders: {YEAR}, {RANDOM}, {SEQUENCE}, {DEPT}, {FACULTY}
                                    </p>
                                </div>
                                <Button @click="submitSetting" :disabled="form.processing" class="w-full">
                                    {{ form.processing ? 'Saving...' : 'Update UG Format' }}
                                </Button>
                            </CardContent>
                        </Card>

                        <Card class="border-slate-200 dark:border-slate-800">
                            <CardHeader class="flex flex-row items-center gap-4">
                                <div class="bg-emerald-100 p-3 rounded-xl text-emerald-600">
                                    <CreditCard class="w-6 h-6" />
                                </div>
                                <div>
                                    <CardTitle>UG Application Fee</CardTitle>
                                    <CardDescription>Fee charged to Undergraduate applicants during portal application.</CardDescription>
                                </div>
                            </CardHeader>
                            <CardContent class="space-y-4">
                                <div class="space-y-2">
                                    <Label for="app_fee">Application Fee (₦)</Label>
                                    <Input 
                                        id="app_fee" 
                                        type="number"
                                        min="0"
                                        v-model="appFeeForm.amount" 
                                        placeholder="100000" 
                                    />
                                    <p class="text-xs text-muted-foreground">
                                        Applies to new Undergraduate (UTME / Direct Entry / Transfer) applications.
                                    </p>
                                </div>
                                <Button @click="submitAppFee" class="w-full">
                                    Update UG Application Fee
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>

                <!-- PG Tab -->
                <TabsContent value="pg" class="mt-0 space-y-6">
                    <div class="grid gap-6 md:grid-cols-2">
                        <Card class="border-indigo-200 bg-indigo-50/30 dark:border-indigo-900/50 dark:bg-indigo-950/20">
                            <CardHeader class="flex flex-row items-center gap-4">
                                <div class="bg-indigo-100 p-3 rounded-xl text-indigo-600">
                                    <Hash class="w-6 h-6" />
                                </div>
                                <div>
                                    <CardTitle>Postgraduate (SPGS) Matriculation Format</CardTitle>
                                    <CardDescription>Default matriculation number pattern for PG scholars.</CardDescription>
                                </div>
                            </CardHeader>
                            <CardContent class="space-y-4">
                                <div class="space-y-2">
                                    <Label for="matric_format_pg">Format Pattern</Label>
                                    <Input
                                        id="matric_format_pg"
                                        v-model="pgMatricForm.value"
                                        placeholder="MIU/{PROG_CODE}/{YEAR}/{SEQUENCE}"
                                    />
                                    <div class="bg-white dark:bg-slate-900 border rounded-xl p-3 text-center">
                                        <p class="text-[10px] text-muted-foreground uppercase font-bold tracking-widest mb-1">PG Preview</p>
                                        <p class="text-xl font-black font-mono tracking-tighter text-indigo-600 dark:text-indigo-400">{{ pgMatricPreview }}</p>
                                    </div>
                                    <p class="text-[10px] text-muted-foreground uppercase font-bold tracking-wider">
                                        Placeholders: {PROG_CODE}, {YEAR}, {SEQUENCE}, {DEPT}, {FACULTY}, {STREAM}, {RANDOM}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        Used as the default format for PG programmes that do not have a programme-specific format override.
                                    </p>
                                </div>
                                <Button @click="submitPgMatricSetting" :disabled="pgMatricForm.processing" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white">
                                    {{ pgMatricForm.processing ? 'Saving...' : 'Update PG Format' }}
                                </Button>
                            </CardContent>
                        </Card>

                        <Card class="border-violet-200 bg-violet-50/30 dark:border-violet-900/50 dark:bg-violet-950/20">
                            <CardHeader class="flex flex-row items-center gap-4">
                                <div class="bg-violet-100 p-3 rounded-xl text-violet-600">
                                    <GraduationCap class="w-6 h-6" />
                                </div>
                                <div>
                                    <CardTitle>Postgraduate (SPGS) Application Fee</CardTitle>
                                    <CardDescription>Fee charged to Postgraduate applicants (PGD, Masters, Ph.D.).</CardDescription>
                                </div>
                            </CardHeader>
                            <CardContent class="space-y-4">
                                <div class="space-y-2">
                                    <Label for="pg_app_fee">PG Application Fee (₦)</Label>
                                    <Input
                                        id="pg_app_fee"
                                        type="number"
                                        min="0"
                                        v-model="pgAppFeeForm.amount"
                                        placeholder="50000"
                                    />
                                    <p class="text-xs text-muted-foreground">
                                        Applies to all Postgraduate (SPGS) applications and admission application invoices.
                                    </p>
                                </div>
                                <Button @click="submitPgAppFee" class="w-full bg-violet-600 hover:bg-violet-700 text-white">
                                    Update PG Application Fee
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                </TabsContent>

                <!-- General Tab -->
                <TabsContent value="general" class="mt-0 space-y-8">
                    <div class="grid gap-6 md:grid-cols-2">

                <!-- Administrative Charges Card -->
                <Card class="border-indigo-200 bg-indigo-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-indigo-100 p-3 rounded-xl text-indigo-600">
                            <CreditCard class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Administrative Charges</CardTitle>
                            <CardDescription>Global administrative fee applied to school fees.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <div class="grid gap-4">
                            <div class="flex items-center justify-between">
                                <Label for="admin_enabled">Enable Admin Charge</Label>
                                <Switch 
                                    id="admin_enabled" 
                                    v-model:checked="adminChargeForm.enabled" 
                                />
                            </div>
                            <div class="flex items-center justify-between">
                                <Label for="admin_split">Allow Installment Split</Label>
                                <Switch 
                                    id="admin_split" 
                                    v-model:checked="adminChargeForm.splittable" 
                                    :disabled="!adminChargeForm.enabled"
                                />
                            </div>
                            <div class="space-y-2">
                                <Label for="admin_amount">Charge Amount (₦)</Label>
                                <Input 
                                    id="admin_amount" 
                                    type="number" 
                                    v-model="adminChargeForm.amount" 
                                    :disabled="!adminChargeForm.enabled"
                                />
                            </div>
                        </div>
                        <Button @click="submitAdminCharge" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white">
                            Update Financials
                        </Button>
                        <div class="border-t border-indigo-200/70 pt-4 space-y-2">
                            <Label for="summer_fee_amount">Summer Semester Base Fee (₦)</Label>
                            <p class="text-xs text-muted-foreground">Default base fee charged for Summer Semester enrollment (plus any per-course fee).</p>
                            <div class="flex gap-2">
                                <Input
                                    id="summer_fee_amount"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    v-model="summerFeeForm.amount"
                                />
                                <Button type="button" variant="outline" @click="submitSummerFee">
                                    Save
                                </Button>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <Label for="summer_per_course_fee">Summer Per-Course Fee (₦)</Label>
                            <p class="text-xs text-muted-foreground">Default per-course fee for Summer Semester if no session-level per-course rule is set (0 = none).</p>
                            <div class="flex gap-2">
                                <Input
                                    id="summer_per_course_fee"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    v-model="summerFeeForm.per_course_fee"
                                />
                                <Button type="button" variant="outline" @click="submitSummerPerCourseFee">
                                    Save
                                </Button>
                            </div>
                        </div>
                        <div class="space-y-2">
                            <Label for="summer_max_units">Summer Max Credit Units</Label>
                            <p class="text-xs text-muted-foreground">Default maximum credit units a student can register for Summer Semester (default 20).</p>
                            <div class="flex gap-2">
                                <Input
                                    id="summer_max_units"
                                    type="number"
                                    min="1"
                                    max="60"
                                    v-model="summerFeeForm.max_units"
                                />
                                <Button type="button" variant="outline" @click="submitSummerMaxUnits">
                                    Save
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- Result Visibility Card -->
                <Card class="border-rose-200 bg-rose-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-rose-100 p-3 rounded-xl text-rose-600">
                            <Lock class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Result Visibility Settings</CardTitle>
                            <CardDescription>Restrict result access based on student financial clearance.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <div class="grid gap-4">
                            <div class="flex items-center justify-between">
                                <Label for="enforce_school_fee">Enforce School Fees Clearance</Label>
                                <Switch 
                                    id="enforce_school_fee" 
                                    v-model:checked="resultVisibilityForm.schoolFee" 
                                />
                            </div>
                            <div class="flex items-center justify-between">
                                <Label for="enforce_hostel_fee">Enforce Hostel Fees Clearance</Label>
                                <Switch 
                                    id="enforce_hostel_fee" 
                                    v-model:checked="resultVisibilityForm.hostelFee" 
                                />
                            </div>
                        </div>
                        <Button @click="submitResultVisibility" class="w-full bg-rose-600 hover:bg-rose-700 text-white">
                            Update Visibility Settings
                        </Button>
                    </CardContent>
                </Card>

                <!-- Exam Card Access Card -->
                <Card class="border-emerald-200 bg-emerald-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-emerald-100 p-3 rounded-xl text-emerald-600">
                            <Award class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Exam Card Settings</CardTitle>
                            <CardDescription>Control student access to download exam cards.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <div class="grid gap-4">
                            <div class="flex items-center justify-between">
                                <Label for="enable_exam_card">Enable Exam Card Downloads</Label>
                                <Switch 
                                    id="enable_exam_card" 
                                    v-model:checked="examCardForm.enabled" 
                                />
                            </div>

                            <div class="border-t pt-4 space-y-4">
                                <div class="flex items-center justify-between">
                                    <div>
                                        <Label for="enforce_attendance_for_exam_docket" class="font-bold">Enforce Lecture Attendance for Exam Docket</Label>
                                        <p class="text-xs text-muted-foreground">Require students to meet minimum lecture attendance to access exam docket.</p>
                                    </div>
                                    <Switch 
                                        id="enforce_attendance_for_exam_docket" 
                                        v-model:checked="examDocketAttendanceForm.enabled" 
                                    />
                                </div>
                                <div v-if="examDocketAttendanceForm.enabled" class="space-y-1.5">
                                    <Label for="attendance_min_percentage" class="text-xs font-bold">Minimum Attendance Percentage (%)</Label>
                                    <Input 
                                        id="attendance_min_percentage" 
                                        type="number" 
                                        min="1" 
                                        max="100" 
                                        v-model="examDocketAttendanceForm.minPercentage"
                                        class="bg-background max-w-[200px]" 
                                    />
                                </div>
                            </div>
                        </div>
                        <Button @click="submitExamCardSetting" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white">
                            Update Exam Card Settings
                        </Button>
                    </CardContent>
                </Card>

                <!-- Hostel Booking Access Card -->
                <Card class="border-sky-200 bg-sky-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-sky-100 p-3 rounded-xl text-sky-600">
                            <Building class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Hostel Booking Settings</CardTitle>
                            <CardDescription>Control student accommodation booking availability & reservation expiry window.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <div class="grid gap-6">
                            <div class="flex items-center justify-between">
                                <div>
                                    <Label for="enable_hostel_booking" class="font-bold">Enable Hostel Bookings</Label>
                                    <p class="text-xs text-muted-foreground">Allow students to select and reserve hostel rooms.</p>
                                </div>
                                <Switch 
                                    id="enable_hostel_booking" 
                                    v-model:checked="hostelBookingForm.enabled" 
                                />
                            </div>

                            <div class="space-y-2">
                                <Label for="hostel_booking_expiry_days" class="font-bold">Unpaid Reservation Expiry (Days)</Label>
                                <Input 
                                    id="hostel_booking_expiry_days" 
                                    type="number" 
                                    min="1" 
                                    max="30"
                                    v-model="hostelBookingForm.expiryDays"
                                    class="bg-background"
                                    placeholder="Enter number of days (e.g. 2)"
                                />
                                <p class="text-xs text-muted-foreground">
                                    Number of days an unpaid accommodation reservation remains active before automatically expiring and releasing the bedspace back to the vacant pool.
                                </p>
                            </div>
                        </div>
                        <Button @click="submitHostelBookingSetting" class="w-full bg-sky-600 hover:bg-sky-700 text-white font-bold rounded-xl">
                            Update Hostel Booking Settings
                        </Button>
                    </CardContent>
                </Card>

                <!-- Student Promotion Settings Card -->
                <Card class="border-purple-200 bg-purple-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-purple-100 p-3 rounded-xl text-purple-600">
                            <UserCheck class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Promotion Settings</CardTitle>
                            <CardDescription>Control academic promotion criteria.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <div class="grid gap-4">
                            <div class="flex items-center justify-between">
                                <Label for="promote_pending_payments">Promote Students with Pending Fees</Label>
                                <Switch 
                                    id="promote_pending_payments" 
                                    v-model:checked="promotionForm.promotePendingPayments" 
                                />
                            </div>
                        </div>
                        <Button @click="submitPromotionSetting" class="w-full bg-purple-600 hover:bg-purple-700 text-white">
                            Update Promotion Settings
                        </Button>
                    </CardContent>
                </Card>

                <!-- Late Payment Policy Card -->
                <Card class="border-orange-200 bg-orange-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-orange-100 p-3 rounded-xl text-orange-600">
                            <ShieldAlert class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Late Payment Fine Policy</CardTitle>
                            <CardDescription>Enable or disable late payment fine system globally.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-6">
                        <div class="grid gap-4">
                            <div class="flex items-center justify-between">
                                <Label for="enable_late_fees">Enable Late Payment Fines (Global Override)</Label>
                                <Switch 
                                    id="enable_late_fees" 
                                    v-model:checked="lateFeeForm.enabled" 
                                />
                            </div>
                        </div>
                        <Button @click="submitLateFeeSetting" class="w-full bg-orange-600 hover:bg-orange-700 text-white">
                            Update Fine Policy
                        </Button>
                    </CardContent>
                </Card>

                <!-- Lecturer Self-Allocation Settings Card -->
                <Card class="border-indigo-200 bg-indigo-50/20">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-indigo-100 p-3 rounded-xl text-indigo-600">
                            <BookOpen class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Lecturer Self-Allocation & Workload</CardTitle>
                            <CardDescription>Control lecturer self-allocation window and credit unit workload limits.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div class="flex items-center justify-between pb-3 border-b">
                            <div>
                                <Label for="enable_self_allocation" class="font-medium">Enable Self-Allocation Window</Label>
                                <p class="text-xs text-muted-foreground">Allow lecturers to pick courses for the active session.</p>
                            </div>
                            <Switch 
                                id="enable_self_allocation" 
                                v-model:checked="selfAllocationForm.enabled" 
                            />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 pt-1">
                            <div class="space-y-1.5">
                                <Label for="min_units">Min Units Required</Label>
                                <Input
                                    id="min_units"
                                    type="number"
                                    min="0"
                                    max="50"
                                    v-model="selfAllocationForm.min_units"
                                />
                                <p class="text-[11px] text-muted-foreground">Target minimum teaching load.</p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="max_units">Max Units Allowed</Label>
                                <Input
                                    id="max_units"
                                    type="number"
                                    min="1"
                                    max="50"
                                    v-model="selfAllocationForm.max_units"
                                />
                                <p class="text-[11px] text-muted-foreground">Hard cap on lecturer units.</p>
                            </div>

                            <div class="space-y-1.5">
                                <Label for="max_courses">Max Courses Allowed</Label>
                                <Input
                                    id="max_courses"
                                    type="number"
                                    min="1"
                                    max="20"
                                    v-model="selfAllocationForm.max_courses"
                                />
                                <p class="text-[11px] text-muted-foreground">Maximum courses per session.</p>
                            </div>
                        </div>

                        <Button @click="submitSelfAllocationSettings" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white mt-2">
                            Update Self-Allocation Settings
                        </Button>
                    </CardContent>
                </Card>

                <!-- Payment Gateway Card -->
                <Card class="border-amber-200 bg-amber-50/30">
                    <CardHeader class="flex flex-row items-center gap-4">
                        <div class="bg-amber-100 p-3 rounded-xl text-amber-600">
                            <Database class="w-6 h-6" />
                        </div>
                        <div>
                            <CardTitle>Active Payment Gateway</CardTitle>
                            <CardDescription>Choose the primary gateway for all student payments.</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <button 
                                @click="updateGateway('seerbit')"
                                :class="[
                                    'p-4 rounded-2xl border-2 transition-all flex flex-col items-center gap-2',
                                    gatewayForm.gateway === 'seerbit' 
                                        ? 'border-primary bg-primary/10 text-primary shadow-inner' 
                                        : 'border-slate-200 bg-white hover:border-primary/50'
                                ]"
                            >
                                <span class="font-bold">SeerBit</span>
                                <Badge v-if="gatewayForm.gateway === 'seerbit'" variant="default" class="scale-75">Active</Badge>
                            </button>
                            <button 
                                @click="updateGateway('paystack')"
                                :class="[
                                    'p-4 rounded-2xl border-2 transition-all flex flex-col items-center gap-2',
                                    gatewayForm.gateway === 'paystack' 
                                        ? 'border-primary bg-primary/10 text-primary shadow-inner' 
                                        : 'border-slate-200 bg-white hover:border-primary/50'
                                ]"
                            >
                                <span class="font-bold">Paystack</span>
                                <Badge v-if="gatewayForm.gateway === 'paystack'" variant="default" class="scale-75">Active</Badge>
                            </button>
                            <button 
                                @click="updateGateway('squadco')"
                                :class="[
                                    'p-4 rounded-2xl border-2 transition-all flex flex-col items-center gap-2',
                                    gatewayForm.gateway === 'squadco' 
                                        ? 'border-primary bg-primary/10 text-primary shadow-inner' 
                                        : 'border-slate-200 bg-white hover:border-primary/50'
                                ]"
                            >
                                <span class="font-bold">Squadco</span>
                                <Badge v-if="gatewayForm.gateway === 'squadco'" variant="default" class="scale-75">Active</Badge>
                            </button>
                        </div>
                    </CardContent>
                    <CardFooter class="bg-amber-100/50 py-3">
                        <p class="text-[10px] text-amber-800 font-medium uppercase tracking-wider text-center w-full">
                            Switching happens instantly across the portal
                        </p>
                    </CardFooter>
                </Card>

                <Card v-for="module in settingsModules" :key="module.title" class="group hover:shadow-lg transition-all border-slate-200 dark:border-slate-800">
                    <CardHeader class="flex flex-row items-center gap-4 pb-2">
                        <div :class="[module.bgColor, 'p-3 rounded-xl transition-colors group-hover:scale-110 duration-200']">
                            <component :is="module.icon" :class="['w-6 h-6', module.color]" />
                        </div>
                        <div class="flex-1">
                            <CardTitle class="group-hover:text-primary transition-colors">{{ module.title }}</CardTitle>
                            <CardDescription>{{ module.stats }}</CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <p class="text-sm text-muted-foreground leading-relaxed">
                            {{ module.description }}
                        </p>
                        <Button variant="ghost" as-child class="w-full justify-between group-hover:bg-primary/5 group-hover:text-primary p-0 h-auto py-2 px-3 border border-transparent group-hover:border-primary/10">
                            <Link :href="module.href">
                                Configure Module
                                <ChevronRight class="w-4 h-4 transition-transform group-hover:translate-x-1" />
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            </div>

            <!-- Quick Access / Info Section -->
            <div class="bg-indigo-600 rounded-3xl p-8 text-white relative overflow-hidden shadow-2xl shadow-indigo-600/20 mt-12">
                <div class="relative z-10 grid md:grid-cols-2 gap-8 items-center">
                    <div class="space-y-4">
                        <h2 class="text-2xl font-bold">Advanced Role-Based Access Control</h2>
                        <p class="text-indigo-100/80 leading-relaxed italic">
                            "The portal utilizes a granular RBAC system powered by Spatie. This ensures that every staff member has exactly the access they need, no more, no less."
                        </p>
                        <div class="flex gap-4">
                            <div class="bg-white/10 backdrop-blur-sm p-3 rounded-2xl border border-white/20">
                                <p class="text-2xl font-black">{{ stats.permissions_count }}</p>
                                <p class="text-[10px] uppercase font-bold tracking-widest text-indigo-200">Total Capabilities</p>
                            </div>
                            <div class="bg-white/10 backdrop-blur-sm p-3 rounded-2xl border border-white/20">
                                <p class="text-2xl font-black">{{ stats.roles_count }}</p>
                                <p class="text-[10px] uppercase font-bold tracking-widest text-indigo-200">Active Roles</p>
                            </div>
                        </div>
                    </div>
                     <div class="hidden md:flex justify-end">
                        <Shield class="w-48 h-48 text-white/10 absolute -right-12 -bottom-12 rotate-12" />
                        <div class="space-y-3 w-64 bg-white/5 backdrop-blur-md p-4 rounded-2xl border border-white/10">
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full bg-green-400"></div>
                                <span class="text-xs font-medium">System Health: Optimal</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full bg-indigo-400"></div>
                                <span class="text-xs font-medium">Audit Logs: Enabled</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-2 h-2 rounded-full bg-indigo-400"></div>
                                <span class="text-xs font-medium">RBAC Sync: Active</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Google Meet Virtual Classes Integration -->
            <Card class="border border-slate-200 shadow-sm rounded-2xl overflow-hidden">
                <CardHeader class="bg-slate-50/70 border-b border-slate-100">
                    <div class="flex items-center justify-between gap-4 flex-wrap">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 rounded-xl bg-emerald-100 text-emerald-700">
                                <Video class="w-5 h-5" />
                            </div>
                            <div>
                                <CardTitle class="text-lg">Google Meet Virtual Classes</CardTitle>
                                <CardDescription>
                                    Connect a single Google Workspace organizer account (e.g. classes@miu.edu.ng) to auto-create Meet rooms and sync attendance.
                                </CardDescription>
                            </div>
                        </div>
                        <Badge :variant="googleMeetStatus?.connected ? 'default' : 'secondary'">
                            {{ googleMeetStatus?.connected ? 'Connected' : 'Not Connected' }}
                        </Badge>
                    </div>
                </CardHeader>
                <CardContent class="p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="space-y-1 text-sm">
                        <p v-if="!googleMeetStatus?.configured" class="text-amber-700 font-medium">
                            Set <code class="px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200">GOOGLE_CLIENT_ID</code> and
                            <code class="px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200">GOOGLE_CLIENT_SECRET</code> in <code class="px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200">.env</code> to enable OAuth connection.
                        </p>
                        <p v-else-if="googleMeetStatus?.connected" class="text-slate-700">
                            Connected organizer account: <span class="font-semibold text-slate-900">{{ googleMeetStatus.email || 'Google Account' }}</span>
                        </p>
                        <p v-else class="text-slate-600">
                            No Google Workspace account is connected yet. Lecturers will need a connected account to generate Meet links automatically.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <Button
                            v-if="googleMeetStatus?.connected"
                            variant="outline"
                            class="text-rose-600 border-rose-200 hover:bg-rose-50"
                            @click="router.post(route('admin.settings.google_meet.disconnect'), {}, { preserveScroll: true })"
                        >
                            Disconnect Account
                        </Button>
                        <a v-if="googleMeetStatus?.configured" :href="route('admin.settings.google_meet.connect')">
                            <Button class="bg-emerald-600 hover:bg-emerald-700 text-white gap-2">
                                <Video class="w-4 h-4" />
                                {{ googleMeetStatus?.connected ? 'Reconnect Google Account' : 'Connect Google Account' }}
                            </Button>
                        </a>
                    </div>
                </CardContent>
            </Card>
                </TabsContent>
            </Tabs>
        </div>
    </AdminLayout>
</template>
