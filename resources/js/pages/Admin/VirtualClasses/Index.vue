<script setup lang="ts">
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';
import { route } from 'ziggy-js';
import {
    Video, Search, RotateCcw, ExternalLink, Copy, Check,
    Eye, RefreshCw, Download, Calendar, Clock, Users
} from 'lucide-vue-next';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import {
    Table, TableBody, TableCell, TableHead, TableHeader, TableRow,
} from '@/components/ui/table';
import {
    Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle,
} from '@/components/ui/dialog';

interface VirtualClassRow {
    id: string;
    course_id: string;
    course_code: string;
    course_title: string;
    faculty_name: string;
    department_name: string;
    programme_name: string;
    session_name: string;
    lecturer_name: string;
    topic: string;
    lecture_date: string | null;
    formatted_date: string;
    start_time: string | null;
    end_time: string | null;
    meeting_url: string | null;
    attendees_count: number;
    attendance_synced_at: string | null;
    is_live: boolean;
}

const props = defineProps<{
    virtualClasses: {
        data: VirtualClassRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    filters: {
        session_id: string;
        faculty_id: string;
        department_id: string;
        programme_id: string;
        search: string;
    };
    sessions: Array<{ id: string; name: string }>;
    faculties: Array<{ id: string; name: string }>;
    departments: Array<{ id: string; name: string; faculty_id: string }>;
    programmes: Array<{ id: string; name: string; department_id: string }>;
}>();

const breadcrumbs = [
    { title: 'Virtual Classes', href: '/admin/virtual-classes' },
];

const sessionId = ref(props.filters.session_id || 'all');
const facultyId = ref(props.filters.faculty_id || 'all');
const departmentId = ref(props.filters.department_id || 'all');
const programmeId = ref(props.filters.programme_id || 'all');
const search = ref(props.filters.search || '');

const filteredDepartments = computed(() => {
    if (facultyId.value === 'all') return props.departments;
    return props.departments.filter(d => String(d.faculty_id) === String(facultyId.value));
});

const filteredProgrammes = computed(() => {
    let list = props.programmes;
    if (departmentId.value !== 'all') {
        return list.filter(p => String(p.department_id) === String(departmentId.value));
    }
    if (facultyId.value !== 'all') {
        const deptIds = new Set(filteredDepartments.value.map(d => String(d.id)));
        return list.filter(p => deptIds.has(String(p.department_id)));
    }
    return list;
});

let searchTimer: ReturnType<typeof setTimeout> | null = null;

const applyFilters = () => {
    router.get(
        route('admin.virtual_classes.index'),
        {
            session_id: sessionId.value,
            faculty_id: facultyId.value,
            department_id: departmentId.value,
            programme_id: programmeId.value,
            search: search.value.trim(),
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
};

watch(facultyId, () => {
    if (departmentId.value !== 'all' && !filteredDepartments.value.some(d => String(d.id) === String(departmentId.value))) {
        departmentId.value = 'all';
    }
    if (programmeId.value !== 'all' && !filteredProgrammes.value.some(p => String(p.id) === String(programmeId.value))) {
        programmeId.value = 'all';
    }
    applyFilters();
});

watch(departmentId, () => {
    if (programmeId.value !== 'all' && !filteredProgrammes.value.some(p => String(p.id) === String(programmeId.value))) {
        programmeId.value = 'all';
    }
    applyFilters();
});

watch([sessionId, programmeId], () => applyFilters());

watch(search, () => {
    if (searchTimer) clearTimeout(searchTimer);
    searchTimer = setTimeout(() => applyFilters(), 350);
});

const resetFilters = () => {
    sessionId.value = 'all';
    facultyId.value = 'all';
    departmentId.value = 'all';
    programmeId.value = 'all';
    search.value = '';
    applyFilters();
};

const copiedId = ref<string | null>(null);
const copyMeetLink = async (id: string, url: string | null) => {
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        copiedId.value = id;
        setTimeout(() => {
            if (copiedId.value === id) copiedId.value = null;
        }, 2000);
    } catch {
        // Ignore clipboard errors
    }
};

const syncingId = ref<string | null>(null);
const syncAttendance = (id: string) => {
    syncingId.value = id;
    router.post(
        route('admin.virtual_classes.sync', id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                syncingId.value = null;
            },
        }
    );
};

const showAttendeesModal = ref(false);
const attendeesLoading = ref(false);
const selectedSession = ref<{
    id: string;
    course_code?: string;
    topic: string;
    lecture_date: string;
    meeting_url?: string | null;
} | null>(null);
const attendees = ref<Array<{
    id: string;
    student_name: string;
    matriculation_number: string;
    email: string;
    department: string;
    joined_at: string;
    left_at: string;
    duration_minutes: number | null;
    source: string;
}>>([]);

const openAttendees = async (vc: VirtualClassRow) => {
    showAttendeesModal.value = true;
    attendeesLoading.value = true;
    selectedSession.value = {
        id: vc.id,
        course_code: vc.course_code,
        topic: vc.topic,
        lecture_date: vc.formatted_date,
        meeting_url: vc.meeting_url,
    };
    attendees.value = [];

    try {
        const res = await fetch(route('admin.virtual_classes.attendance', vc.id), {
            headers: { Accept: 'application/json' },
        });
        const data = await res.json();
        attendees.value = data.attendees || [];
    } catch {
        attendees.value = [];
    } finally {
        attendeesLoading.value = false;
    }
};
</script>

<template>
    <Head title="Virtual Classes" />

    <AdminLayout :breadcrumbs="breadcrumbs">
        <div class="p-4 sm:p-6 space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight flex items-center gap-2">
                        <Video class="w-6 h-6 text-emerald-600" />
                        Virtual Classes
                    </h1>
                    <p class="text-sm text-muted-foreground mt-1">
                        Monitor all scheduled Google Meet classes, join live sessions, copy shareable links, and review attendance.
                    </p>
                </div>
                <Badge variant="outline" class="w-fit text-xs font-semibold px-3 py-1">
                    {{ virtualClasses.total }} Virtual Class(es)
                </Badge>
            </div>

            <!-- Filter Bar -->
            <Card class="border shadow-xs rounded-2xl">
                <CardContent class="p-4 space-y-3">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                        <div class="relative">
                            <Search class="w-4 h-4 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2" />
                            <Input
                                v-model="search"
                                placeholder="Search course, topic, lecturer..."
                                class="pl-9"
                            />
                        </div>

                        <select v-model="sessionId" class="h-9 rounded-md border border-input bg-background px-3 text-sm">
                            <option value="all">All Sessions</option>
                            <option v-for="s in sessions" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>

                        <select v-model="facultyId" class="h-9 rounded-md border border-input bg-background px-3 text-sm">
                            <option value="all">All Faculties</option>
                            <option v-for="f in faculties" :key="f.id" :value="f.id">{{ f.name }}</option>
                        </select>

                        <select v-model="departmentId" class="h-9 rounded-md border border-input bg-background px-3 text-sm">
                            <option value="all">All Departments</option>
                            <option v-for="d in filteredDepartments" :key="d.id" :value="d.id">{{ d.name }}</option>
                        </select>

                        <select v-model="programmeId" class="h-9 rounded-md border border-input bg-background px-3 text-sm">
                            <option value="all">All Programmes</option>
                            <option v-for="p in filteredProgrammes" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                    </div>

                    <div class="flex justify-end">
                        <Button variant="ghost" size="sm" class="text-xs gap-1.5" @click="resetFilters">
                            <RotateCcw class="w-3.5 h-3.5" />
                            Reset Filters
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <!-- Virtual Classes Table -->
            <Card class="border shadow-xs rounded-2xl overflow-hidden">
                <CardHeader class="p-4 sm:p-5 border-b">
                    <CardTitle class="text-base">Scheduled Virtual Classes</CardTitle>
                    <CardDescription class="text-xs">Join, copy & share Meet links, or inspect student attendance.</CardDescription>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead class="text-xs">Course & Topic</TableHead>
                                    <TableHead class="text-xs">Faculty / Dept / Programme</TableHead>
                                    <TableHead class="text-xs">Lecturer</TableHead>
                                    <TableHead class="text-xs">Schedule</TableHead>
                                    <TableHead class="text-xs text-center">Attendees</TableHead>
                                    <TableHead class="text-xs text-right">Actions</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="vc in virtualClasses.data" :key="vc.id">
                                    <TableCell class="text-xs">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <Badge variant="outline" class="font-mono text-[11px]">{{ vc.course_code }}</Badge>
                                            <Badge v-if="vc.is_live" class="bg-emerald-600 text-white text-[10px]">Live Now</Badge>
                                        </div>
                                        <div class="font-semibold text-slate-900 dark:text-white mt-1">{{ vc.topic }}</div>
                                        <div class="text-[11px] text-muted-foreground">{{ vc.course_title }} • {{ vc.session_name }}</div>
                                    </TableCell>
                                    <TableCell class="text-xs">
                                        <div class="font-medium">{{ vc.department_name }}</div>
                                        <div class="text-[11px] text-muted-foreground">{{ vc.faculty_name }}</div>
                                        <div class="text-[11px] text-muted-foreground">{{ vc.programme_name }}</div>
                                    </TableCell>
                                    <TableCell class="text-xs font-medium">{{ vc.lecturer_name }}</TableCell>
                                    <TableCell class="text-xs">
                                        <div class="flex items-center gap-1 font-medium">
                                            <Calendar class="w-3.5 h-3.5 text-emerald-600" />
                                            {{ vc.formatted_date }}
                                        </div>
                                        <div v-if="vc.start_time" class="flex items-center gap-1 text-[11px] text-muted-foreground mt-0.5">
                                            <Clock class="w-3.5 h-3.5" />
                                            {{ vc.start_time }} - {{ vc.end_time }}
                                        </div>
                                    </TableCell>
                                    <TableCell class="text-center">
                                        <Badge variant="secondary" class="text-xs font-semibold gap-1">
                                            <Users class="w-3 h-3" />
                                            {{ vc.attendees_count }}
                                        </Badge>
                                    </TableCell>
                                    <TableCell class="text-right">
                                        <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                            <a v-if="vc.meeting_url" :href="vc.meeting_url" target="_blank" rel="noopener noreferrer">
                                                <Button size="sm" variant="outline" class="h-8 text-xs gap-1 text-emerald-700 border-emerald-200 hover:bg-emerald-50">
                                                    <ExternalLink class="w-3.5 h-3.5" />
                                                    Join
                                                </Button>
                                            </a>
                                            <Button
                                                v-if="vc.meeting_url"
                                                size="sm"
                                                variant="outline"
                                                class="h-8 text-xs gap-1"
                                                @click="copyMeetLink(vc.id, vc.meeting_url)"
                                            >
                                                <Check v-if="copiedId === vc.id" class="w-3.5 h-3.5 text-emerald-600" />
                                                <Copy v-else class="w-3.5 h-3.5" />
                                                {{ copiedId === vc.id ? 'Copied!' : 'Copy Link' }}
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                class="h-8 text-xs gap-1"
                                                @click="openAttendees(vc)"
                                            >
                                                <Eye class="w-3.5 h-3.5" />
                                                Attendance
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                                <TableRow v-if="virtualClasses.data.length === 0">
                                    <TableCell colspan="6" class="text-center py-12 text-sm text-muted-foreground">
                                        No virtual classes match the selected filters.
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>

                    <!-- Pagination -->
                    <div v-if="virtualClasses.links && virtualClasses.links.length > 3" class="p-4 border-t flex items-center justify-end gap-1 flex-wrap">
                        <Button
                            v-for="(link, idx) in virtualClasses.links"
                            :key="idx"
                            size="sm"
                            :variant="link.active ? 'default' : 'outline'"
                            :disabled="!link.url"
                            class="h-8 text-xs"
                            @click="link.url && router.visit(link.url, { preserveScroll: true, preserveState: true })"
                            v-html="link.label"
                        />
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Attendees Modal -->
        <Dialog v-model:open="showAttendeesModal">
            <DialogContent class="w-[calc(100vw-1.5rem)] max-w-[780px] p-4 sm:p-6 max-h-[90vh] flex flex-col rounded-2xl">
                <DialogHeader>
                    <DialogTitle class="flex items-center justify-between gap-2 text-base sm:text-lg pr-6">
                        <span class="flex items-center gap-2">
                            <Video class="w-5 h-5 text-emerald-600" />
                            Virtual Class Attendance
                        </span>
                        <div class="flex items-center gap-2" v-if="selectedSession">
                            <Button
                                size="sm"
                                variant="outline"
                                class="gap-1.5 text-xs"
                                :disabled="syncingId === selectedSession.id"
                                @click="syncAttendance(selectedSession.id)"
                            >
                                <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': syncingId === selectedSession.id }" />
                                Sync Meet
                            </Button>
                            <a :href="route('admin.virtual_classes.attendance.export', selectedSession.id)">
                                <Button size="sm" variant="outline" class="gap-1.5 text-xs">
                                    <Download class="w-3.5 h-3.5" />
                                    Export CSV
                                </Button>
                            </a>
                        </div>
                    </DialogTitle>
                    <DialogDescription v-if="selectedSession" class="text-xs">
                        {{ selectedSession.course_code }} • {{ selectedSession.topic }} • {{ selectedSession.lecture_date }}
                    </DialogDescription>
                </DialogHeader>

                <div class="flex-1 overflow-y-auto border rounded-xl mt-2">
                    <div v-if="attendeesLoading" class="p-10 text-center text-xs text-muted-foreground">
                        Loading attendee list...
                    </div>
                    <Table v-else>
                        <TableHeader>
                            <TableRow>
                                <TableHead class="text-xs">Student</TableHead>
                                <TableHead class="text-xs">Matric No.</TableHead>
                                <TableHead class="text-xs">Joined At</TableHead>
                                <TableHead class="text-xs">Duration</TableHead>
                                <TableHead class="text-xs text-right">Source</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="att in attendees" :key="att.id">
                                <TableCell class="text-xs font-semibold">
                                    <div>{{ att.student_name }}</div>
                                    <div class="text-[11px] text-muted-foreground font-normal">{{ att.email }}</div>
                                </TableCell>
                                <TableCell class="text-xs font-mono">{{ att.matriculation_number }}</TableCell>
                                <TableCell class="text-xs">{{ att.joined_at }}</TableCell>
                                <TableCell class="text-xs">{{ att.duration_minutes ? `${att.duration_minutes} mins` : '—' }}</TableCell>
                                <TableCell class="text-right">
                                    <Badge variant="outline" class="text-[10px] uppercase">{{ att.source }}</Badge>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="attendees.length === 0">
                                <TableCell colspan="5" class="text-center py-10 text-xs text-muted-foreground">
                                    No attendees recorded yet.
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="showAttendeesModal = false">Close</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AdminLayout>
</template>
