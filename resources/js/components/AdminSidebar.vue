<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { 
    BookOpen, Folder, LayoutGrid, Users, Shield, GraduationCap, CreditCard, FileText, 
    Banknote, Calendar, CalendarRange, Wallet, DollarSign, Award, Building, Package, 
    LifeBuoy, Library, Activity, Megaphone, UserCheck, FolderTree, QrCode, ShieldAlert, 
    BookPlus, Inbox, FlaskConical, FileCheck, ScrollText, GitPullRequest, FileSpreadsheet, Settings, Video 
} from 'lucide-vue-next';

import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { type NavItem } from '@/types';

import AppLogo from './AppLogo.vue';

import { computed, markRaw } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { route } from 'ziggy-js';

const page = usePage();
const RawLink = markRaw(Link);

const hasRole = (roleOrRoles: string | string[]) => {
    const user = (page.props.auth?.user as any);
    if (!user || !user.roles || !Array.isArray(user.roles)) return false;
    
    if (Array.isArray(roleOrRoles)) {
        return roleOrRoles.some(role => user.roles.includes(role));
    }
    return user.roles.includes(roleOrRoles);
};

const hasPermission = (permission: string) => {
    const user = (page.props.auth?.user as any);
    if (!user || ((!user.permissions || !Array.isArray(user.permissions)) && !user.roles)) return false;
    
    // Admins usually have all permissions, but explicit check:
    if (hasRole('admin')) return true;

    return (user.permissions && Array.isArray(user.permissions) && user.permissions.includes(permission));
};

const overviewItems = computed(() => {
    return [
        {
            title: 'Dashboard',
            href: route('admin.dashboard'),
            icon: LayoutGrid,
            show: true,
        },
        {
            title: 'System Reports',
            href: '/admin/reports',
            icon: FileText,
            show: hasRole('admin') || hasRole('super_admin') || hasPermission('view_bursary_reports') || hasPermission('manage_system_settings') || hasPermission('view_global_analytics'),
        },
    ].filter(item => item.show);
});

const personalItems = computed(() => {
    return [
        {
            title: 'My Profile',
            href: route('staff.profile.edit'),
            icon: Users,
            show: hasRole('staff'),
        },
        {
            title: 'My Payslips',
            href: route('staff.payslips.index'),
            icon: Wallet,
            show: true, // Visible to all staff members
        },
        {
            title: 'My Inventory',
            href: route('staff.inventory.index'),
            icon: Package,
            show: hasRole('staff'),
        },
        {
            title: 'My Support',
            href: '/support',
            icon: LifeBuoy,
            show: hasRole('staff'),
        },
    ];
});

const academicsItems = computed(() => {
    return [
        {
            title: 'Applicants',
            icon: Users,
            show: hasRole('admin') || hasRole('super_admin') || hasPermission('view_applications') || hasPermission('view_pg_applications'),
            items: [
                {
                    title: 'UG Applicants',
                    href: '/admin/admissions/ug',
                },
                {
                    title: 'PG Applicants',
                    href: '/admin/admissions/pg',
                },
            ].filter(sub => {
                if (sub.href === '/admin/admissions/ug') {
                    return hasRole('admin') || hasRole('super_admin') || hasPermission('view_applications');
                }
                if (sub.href === '/admin/admissions/pg') {
                    return hasRole('admin') || hasRole('super_admin') || hasPermission('view_pg_applications');
                }
                return true;
            }),
        },
        {
            title: 'Students',
            href: '/admin/students',
            icon: GraduationCap,
            show: hasRole(['admin', 'dean', 'dean_spgs', 'hod']) || hasPermission('view_students') || hasPermission('view_ug_students') || hasPermission('view_pg_students') || hasPermission('view_department_students') || hasPermission('view_faculty_students'),
        },
        {
            title: 'My Courses',
            href: route().has('admin.teaching.courses.index') ? route('admin.teaching.courses.index') : '#',
            icon: BookOpen,
            show: hasRole(['admin', 'lecturer', 'course_coordinator', 'dean', 'hod']) || hasPermission('manage_courses'),
        },
        {
            title: 'Self Course Allocation',
            href: route().has('admin.teaching.courses.self_allocation') ? route('admin.teaching.courses.self_allocation') : '/teaching/courses-self-allocation',
            icon: BookPlus,
            show: hasRole(['lecturer', 'course_coordinator']) || hasPermission('request_course_allocation'),
        },
        {
            title: 'Timetables',
            href: route().has('admin.timetables.index') ? route('admin.timetables.index') : '#',
            icon: Calendar,
            show: hasPermission('manage_timetables'),
        },
        {
            title: 'Campus Buildings',
            href: route().has('admin.buildings.index') ? route('admin.buildings.index') : '/admin/buildings',
            icon: Building,
            show: hasRole('admin') || hasPermission('view_buildings') || hasPermission('manage_buildings'),
        },
        {
            title: 'Academic Structure',
            href: route().has('admin.academics.faculties') ? route('admin.academics.faculties') : '/admin/academics/faculties',
            icon: Folder,
            show: hasRole(['admin', 'dean', 'hod']) || hasPermission('manage_courses') || hasPermission('view_courses') || hasPermission('view_department_courses') || hasPermission('view_faculty_courses') || hasPermission('manage_faculties') || hasPermission('manage_departments') || hasPermission('manage_programmes') || hasPermission('manage_academic_sessions'),
        },
        {
            title: 'Course Allocations',
            href: route().has('admin.course-allocations.index') ? route('admin.course-allocations.index') : '#',
            icon: CalendarRange,
            show: hasRole(['admin', 'dean', 'hod']) || hasPermission('assign_coordinators') || hasPermission('approve_course_allocations'),
        },
        {
            title: 'Allocation Requests',
            href: route().has('admin.course-allocations.requests.index') ? route('admin.course-allocations.requests.index') : '/admin/course-allocations/requests',
            icon: Inbox,
            show: hasRole(['admin', 'dean', 'hod']) || hasPermission('assign_coordinators') || hasPermission('approve_course_allocations'),
        },
        {
            title: 'Session & Semester',
            href: '/admin/sessions',
            icon: CalendarRange,
            show: hasPermission('manage_academic_sessions'),
        },
        {
            title: 'Results',
            href: '/admin/results',
            icon: FileText,
            show: hasPermission('view_results'),
        },
        {
            title: 'Course Registration',
            href: route('admin.course_registration.index'),
            icon: BookOpen,
            show: hasPermission('view_student_registrations') || hasPermission('manage_student_registrations'),
        },
        {
            title: 'Student Attendance',
            href: '/admin/student-attendance',
            icon: UserCheck,
            show: hasRole(['admin', 'super_admin', 'dean', 'hod']) || hasPermission('manage_courses') || hasPermission('view_results'),
        },
        {
            title: 'Virtual Classes',
            href: '/admin/virtual-classes',
            icon: Video,
            show: hasRole(['admin', 'super_admin']) || hasPermission('manage_virtual_classes'),
        },
    ].filter(i => i.show);
});

const postgraduateItems = computed(() => {
    const isSuperAdmin = hasRole('admin') || hasRole('super_admin');

    return [
        {
            title: 'SPGS Operations Desk',
            href: route().has('admin.postgraduate.research.index') ? route('admin.postgraduate.research.index') : '/admin/postgraduate/research',
            icon: FlaskConical,
            show: isSuperAdmin || hasPermission('view_pg_dashboard') || hasPermission('manage_postgraduate_school') || hasRole(['dean_spgs', 'dpgc_chair', 'hod']),
            items: [
                { title: 'Theses & Projects', href: '/admin/postgraduate/research' },
                { title: 'Milestones & Plagiarism', href: '/admin/postgraduate/research?tab=milestones' },
                { title: 'Progress Reports (APR)', href: '/admin/postgraduate/research?tab=aprs' },
                { title: 'Sundry Petitions', href: '/admin/postgraduate/research?tab=petitions' },
                { title: 'Defense & Broadsheets', href: '/admin/postgraduate/research?tab=defense' },
            ]
        },
        {
            title: 'Supervisors & Quota Registry',
            href: route().has('admin.postgraduate.staff.index') ? route('admin.postgraduate.staff.index') : '/admin/postgraduate/staff',
            icon: Users,
            show: isSuperAdmin || hasPermission('view_pg_supervisors') || hasPermission('manage_pg_supervisors') || hasRole(['dean_spgs', 'dean', 'hod', 'dpgc_chair']),
        },
        {
            title: 'Supervisory Workbench',
            href: route().has('staff.postgraduate.supervision.index') ? route('staff.postgraduate.supervision.index') : '/staff/postgraduate/supervision',
            icon: UserCheck,
            show: hasPermission('supervise_pg_students') || hasRole(['lecturer', 'staff']),
        },
        {
            title: 'PG Admissions Pool',
            href: '/admin/admissions/pg',
            icon: Award,
            show: isSuperAdmin || hasPermission('view_pg_applications') || hasRole('dean_spgs'),
        },
        {
            title: 'Enroll PG Student',
            href: route().has('admin.pg_students.create') ? route('admin.pg_students.create') : '/admin/pg-students/create',
            icon: GraduationCap,
            show: isSuperAdmin || hasPermission('create_students') || hasPermission('admit_pg_students') || hasPermission('manage_postgraduate_school') || hasRole('dean_spgs'),
        },
    ].filter(i => i.show);
});

const examinationsItems = computed(() => {
    return [
        {
            title: 'Examinations Hub',
            href: route().has('admin.exams.index') ? route('admin.exams.index') : '/admin/exams',
            icon: CalendarRange,
            show: hasRole(['admin', 'lecturer', 'course_coordinator', 'dean', 'hod', 'staff']) || hasPermission('manage_exams') || hasPermission('view_exams') || hasPermission('manage_courses'),
        },
        {
            title: 'QR Attendance Scanner',
            href: route().has('admin.exams.scanner') ? route('admin.exams.scanner') : '/admin/exams/scanner',
            icon: QrCode,
            show: hasRole(['admin', 'lecturer', 'course_coordinator', 'dean', 'hod', 'staff']) || hasPermission('manage_exams') || hasPermission('scan_exam_cards') || hasPermission('mark_exam_attendance') || hasPermission('manage_courses'),
        },
        {
            title: 'Incident Registry',
            href: route().has('admin.exams.incidents.index') ? route('admin.exams.incidents.index') : '/admin/exams/incidents',
            icon: ShieldAlert,
            show: hasRole(['admin', 'lecturer', 'course_coordinator', 'dean', 'hod', 'staff']) || hasPermission('manage_exams') || hasPermission('log_exam_incidents'),
        },
        {
            title: 'Exam Settings',
            href: route().has('admin.exams.settings.index') ? route('admin.exams.settings.index') : '/admin/exams/settings',
            icon: Settings,
            show: hasRole('admin') || hasPermission('manage_exam_settings') || hasPermission('manage_exams'),
        },
    ].filter(i => i.show);
});

const financeItems = computed(() => {
    return [
        {
            title: 'Finance Dashboard',
            href: route().has('admin.finance.dashboard') ? route('admin.finance.dashboard') : '#',
            icon: LayoutGrid,
            show: hasRole('admin') || hasPermission('view_payments'),
        },
        {
            title: 'Expenses',
            href: route().has('admin.finance.expenses.index') ? route('admin.finance.expenses.index') : '#',
            icon: DollarSign,
            show: hasPermission('view_expenses'),
        },
        {
            title: 'Payroll',
            href: route().has('admin.finance.payroll.index') ? route('admin.finance.payroll.index') : '#',
            icon: Banknote,
            show: hasPermission('run_payroll'),
        },
        {
            title: 'Staff Salaries',
            href: route().has('admin.finance.salary.index') ? route('admin.finance.salary.index') : '#',
            icon: Wallet,
            show: hasPermission('view_salaries'),
        },
        {
            title: 'Invoices',
            href: route().has('admin.invoices.index') ? route('admin.invoices.index') : '#',
            icon: CreditCard,
            show: hasPermission('view_payments'),
        },
        {
            title: 'Payments',
            href: '/admin/payments',
            icon: CreditCard,
            show: hasPermission('view_payments'),
        },
        {
            title: 'Finance Configuration',
            href: '/admin/finance',
            icon: Shield,
            show: hasPermission('manage_payments'),
        },
        {
            title: 'Scholarships',
            href: route().has('admin.scholarships.index') ? route('admin.scholarships.index') : '/admin/scholarships',
            icon: Award,
            show: hasPermission('manage_scholarships'),
        },
        {
            title: 'Bursary Reports',
            href: route().has('admin.finance.bursary.student-fees') ? route('admin.finance.bursary.student-fees') : '#',
            icon: FileText,
            show: hasPermission('view_bursary_reports'),
        },
    ].filter(i => i.show);
});

const administrationItems = computed(() => {
    return [
        {
            title: 'Announcements',
            href: '/admin/announcements',
            icon: Megaphone,
            show: hasPermission('manage_bulk_communications'),
        },
        {
            title: 'Staff Management',
            href: route().has('admin.staff.index') ? route('admin.staff.index') : '#',
            icon: Users,
            show: hasRole(['admin', 'dean', 'hod']) || hasPermission('manage_staff') || hasPermission('view_staff') || hasPermission('view_department_staff') || hasPermission('view_faculty_staff'),
        },
        {
            title: 'Support Tickets',
            href: '/admin/support-tickets',
            icon: LifeBuoy,
            show: hasRole('admin') || hasPermission('manage_system_settings') || hasPermission('manage_support'),
        },
        {
            title: 'Attendance',
            href: route('admin.attendance.index'),
            icon: Calendar,
            show: hasPermission('view_attendance'),
        },
        {
            title: 'Hostels',
            href: route('admin.hostels.index'),
            icon: Building,
            show: hasRole('admin') || hasPermission('manage_hostels') || hasPermission('manage_hostel_fees'),
        },
        {
            title: 'Hostel Bookings',
            href: route('admin.hostels.bookings.index'),
            icon: FileText,
            show: hasRole(['admin', 'female_hostel_supervisor', 'male_hostel_supervisor', 'hostel_viewer']) || hasPermission('manage_hostels') || hasPermission('manage_hostel_bookings') || hasPermission('view_hostel_bookings') || hasPermission('view_male_hostel_bookings') || hasPermission('view_female_hostel_bookings'),
        },
        {
            title: 'System Users',
            href: '/admin/users',
            icon: Shield,
            show: hasPermission('manage_system_settings') || hasPermission('manage_users'),
        },
        {
            title: 'Audit Logs',
            href: route().has('admin.activity-logs.index') ? route('admin.activity-logs.index') : '/admin/settings/logs',
            icon: Shield,
            show: hasPermission('manage_system_settings') || hasPermission('view_audit_logs') || hasPermission('view_activity_logs'),
        },
        {
            title: 'Designations',
            href: route().has('admin.designations.index') ? route('admin.designations.index') : '/admin/designations',
            icon: Award,
            show: hasPermission('manage_staff') || hasPermission('manage_users'),
        },
    ].filter(i => i.show);
});

const frontDeskItems = computed(() => {
    return [
        {
            title: 'Front Desk Dashboard',
            href: route().has('admin.front-desk.dashboard') ? route('admin.front-desk.dashboard') : '#',
            icon: LayoutGrid,
            show: hasRole(['admin', 'receptionist']),
        },
        {
            title: 'Visitors',
            href: route().has('admin.front-desk.visitors.index') ? route('admin.front-desk.visitors.index') : '#',
            icon: Users,
            show: hasPermission('manage_visitors'),
        },
        {
            title: 'Complaints',
            href: route().has('admin.front-desk.complaints.index') ? route('admin.front-desk.complaints.index') : '#',
            icon: FileText,
            show: hasPermission('manage_visitors'),
        },
        {
            title: 'Enquiries',
            href: route().has('admin.front-desk.enquiries.index') ? route('admin.front-desk.enquiries.index') : '#',
            icon: BookOpen,
            show: hasPermission('manage_visitors'),
        },
    ].filter(i => i.show);
});

const inventoryItems = computed(() => {
    return [
        {
            title: 'Store Items Directory',
            href: route().has('admin.inventory.index') ? route('admin.inventory.index') : '/admin/inventory',
            icon: Package,
            show: hasPermission('view_inventory'),
        },
        {
            title: 'Store Requisitions (SIV)',
            href: route().has('admin.inventory.requisitions.index') ? route('admin.inventory.requisitions.index') : '/admin/inventory/requisitions',
            icon: FileText,
            show: hasPermission('view_inventory') || hasPermission('view_inventory_requisitions'),
        },
        {
            title: 'Deployments & Custody',
            href: route().has('admin.inventory.assignments.index') ? route('admin.inventory.assignments.index') : '/admin/inventory/assignments',
            icon: Building,
            show: hasPermission('view_inventory') || hasPermission('view_inventory_assignments'),
        },
        {
            title: 'Store Categories',
            href: route().has('admin.inventory.categories.index') ? route('admin.inventory.categories.index') : '/admin/inventory/categories',
            icon: FolderTree,
            show: hasPermission('view_inventory') || hasPermission('view_inventory_categories'),
        },
        {
            title: 'Stock Audit Log',
            href: route().has('admin.inventory.audit-logs.index') ? route('admin.inventory.audit-logs.index') : '/admin/inventory/audit-logs',
            icon: Activity,
            show: hasPermission('view_inventory') || hasPermission('view_inventory_audit_logs'),
        },
    ].filter(i => i.show);
});

const libraryItems = computed(() => {
    const hasManageLibrary = hasPermission('manage_library_books') || hasPermission('manage_library_borrows');
    if (hasManageLibrary) {
        return [
            {
                title: 'Library System',
                href: '/admin/library',
                icon: Library,
                show: true,
            },
        ];
    } else if (hasPermission('view_library')) {
        return [
            {
                title: 'Library History',
                href: '/admin/library/history',
                icon: Library,
                show: true,
            },
        ];
    }
    return [];
});

const sickbayItems = computed(() => {
    const hasManageSickbay = hasPermission('register_walk_in') || 
                             hasPermission('write_sickbay_medical_logs') || 
                             hasPermission('manage_observation_beds') || 
                             hasPermission('manage_sickbay_inventory');
    if (hasManageSickbay) {
        return [
            {
                title: 'Sickbay Hub',
                icon: Activity,
                show: true,
                items: [
                    { title: 'Active Queue', href: '/admin/sickbay' },
                    { title: 'Observation Beds', href: '/admin/sickbay/beds' },
                    { title: 'Treatment Logs', href: '/admin/sickbay/logs' },
                    { title: 'Supplies Ledger', href: '/admin/sickbay/supplies' },
                    { title: 'Patient Search', href: '/admin/sickbay/patients' },
                    { title: 'Reports & Stats', href: '/admin/sickbay/reports' },
                ]
            },
        ];
    } else if (hasPermission('view_sickbay_portal')) {
        return [
            {
                title: 'My Sickbay History',
                href: '/admin/sickbay/history',
                icon: Activity,
                show: true,
            },
        ];
    }
    return [];
});

const footerNavItems = computed(() => {
    return [
        {
            title: 'System Settings',
            href: '/admin/settings',
            icon: Shield,
            show: hasPermission('manage_system_settings'),
        },
    ].filter(item => item.show);
});

</script>

<template>
    <Sidebar collapsible="icon" variant="floating">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" :as="RawLink" href="/dashboard">
                        <AppLogo />
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain v-if="overviewItems.length > 0" :items="overviewItems" label="Overview" />
            <NavMain v-if="frontDeskItems.length > 0" :items="frontDeskItems" label="Front Desk" />
            <NavMain v-if="personalItems.length > 0" :items="personalItems" label="Personal" />
            <NavMain v-if="academicsItems.length > 0" :items="academicsItems" label="Academics" />
            <NavMain v-if="postgraduateItems.length > 0" :items="postgraduateItems" label="Postgraduate School (SPGS)" />
            <NavMain v-if="examinationsItems.length > 0" :items="examinationsItems" label="Examinations" />
            <NavMain v-if="financeItems.length > 0" :items="financeItems" label="Finance" />
            <NavMain v-if="administrationItems.length > 0" :items="administrationItems" label="Administration" />
            <NavMain v-if="inventoryItems.length > 0" :items="inventoryItems" label="Inventory" />
            <NavMain v-if="libraryItems.length > 0" :items="libraryItems" label="Library" />
            <NavMain v-if="sickbayItems.length > 0" :items="sickbayItems" label="Sickbay" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
