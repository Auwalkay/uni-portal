<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, markRaw } from 'vue';
import { LayoutGrid, BookOpen, Sun, CreditCard, FileText, User, GraduationCap, CalendarClock, CalendarCheck, Home, LifeBuoy, Library, Activity, Megaphone, HelpCircle } from 'lucide-vue-next';

const RawLink = markRaw(Link);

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

const page = usePage();
const summerRegistrationOpen = computed(() => Boolean(page.props.summerRegistrationOpen));

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: 'Dashboard',
        href: '/student/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Announcements',
        href: '/student/announcements',
        icon: Megaphone,
    },
    {
        title: 'Accommodation',
        href: '/student/accommodation',
        icon: Home,
    },
    {
        title: 'My Profile',
        href: '/student/profile',
        icon: User,
    },
    {
        title: 'Course Registration',
        href: '/student/courses',
        icon: BookOpen,
    },
    ...(summerRegistrationOpen.value
        ? [{
            title: 'Register for Summer',
            href: '/student/courses/register?mode=summer',
            icon: Sun,
        }]
        : []),
    {
        title: 'Results',
        href: '/student/results',
        icon: FileText,
    },
    {
        title: 'Timetable',
        href: '/student/timetable',
        icon: CalendarClock,
    },
    {
        title: 'My Attendance',
        href: '/student/attendance',
        icon: CalendarCheck,
    },
    {
        title: 'Exam Docket Pass',
        href: '/student/exam-docket',
        icon: FileText,
    },
    {
        title: 'Payments',
        href: '/student/payments',
        icon: CreditCard,
    },
    {
        title: 'Library Catalog',
        href: '/student/library',
        icon: Library,
    },
    {
        title: 'Sickbay Logs',
        href: '/student/sickbay',
        icon: Activity,
    },
    {
        title: 'Support Tickets',
        href: '/student/support',
        icon: LifeBuoy,
    },
    {
        title: 'User Manual',
        href: '/student/manual',
        icon: HelpCircle,
    },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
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
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
