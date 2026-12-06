<script setup lang="ts">
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import { debounce } from 'lodash';
import { Search, X, Filter, BookOpen, Home, GraduationCap, FileText, ArrowUpDown, ArrowUp, ArrowDown, Printer } from 'lucide-vue-next';
import { ref, watch, computed } from 'vue';
import { route } from 'ziggy-js';
import Swal from 'sweetalert2';

import Pagination from '@/components/Pagination.vue';
import { Badge } from '@/components/ui/badge';
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import { Button } from '@/components/ui/button';
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import AdminLayout from '@/layouts/AdminLayout.vue';

const props = defineProps<{
    sessions: Array<{ id: string; name: string }>;
    semesters: Array<{ id: string; name: string; session_id: string }>;
    departments: Array<{ id: string; name: string }>;
    faculties: Array<{ id: string; name: string }>;
    courses: {
        data: Array<{
            id: string;
            code: string;
            title: string;
            units: number;
            level: string;
            department: { name: string };
            program: { name: string };
            graded_count: number;
            total_students: number;
            published_count: number;
        }>;
        links: any[];
    };
    filters: {
        search?: string;
        session_id: string;
        semester_id: string;
        department_id: string;
        level: string;
        has_registrations: boolean;
        publish_status: string;
        sort_by: string;
        sort_dir: string;
    };
    can: {
        publish_results: boolean;
    };
}>();

const form = ref({
    search: props.filters.search || '',
    session_id: props.filters.session_id || 'ALL',
    semester_id: props.filters.semester_id || 'ALL',
    department_id: props.filters.department_id || 'ALL',
    level: props.filters.level || 'ALL',
    has_registrations: props.filters.has_registrations || false,
    publish_status: props.filters.publish_status || 'all',
    sort_by: props.filters.sort_by || 'code',
    sort_dir: props.filters.sort_dir || 'asc',
});

// Watch for changes and update results
watch(form, debounce(() => {
    const filters = { ...form.value };
    (Object.keys(filters) as Array<keyof typeof filters>).forEach(key => {
        if (filters[key] === 'ALL') filters[key] = '';
    });

    router.get(route('admin.results.index'), filters, {
        preserveState: true,
        replace: true,
    });
}, 350), { deep: true });

const filteredSemesters = computed(() => {
    if (form.value.session_id === 'ALL') {
        return [];
    }
    return props.semesters.filter(s => s.session_id === form.value.session_id);
});

// Watch session_id to reset semester_id if necessary
watch(() => form.value.session_id, (newSession) => {
    if (newSession === 'ALL') {
        form.value.semester_id = 'ALL';
    } else {
        const exists = props.semesters.some(s => s.id === form.value.semester_id && s.session_id === newSession);
        if (!exists) {
            form.value.semester_id = 'ALL';
        }
    }
});

const toggleSort = (field: string) => {
    if (form.value.sort_by === field) {
        form.value.sort_dir = form.value.sort_dir === 'asc' ? 'desc' : 'asc';
    } else {
        form.value.sort_by = field;
        form.value.sort_dir = 'asc';
    }
};

const levels = ['100', '200', '300', '400', '500', '600'];

const getProgressVariant = (course: any) => {
    if (course.graded_count === 0) return 'outline';
    if (course.graded_count === course.total_students) return 'default';
    return 'secondary';
};

const getProgressColor = (course: any) => {
    if (course.graded_count === 0) return '';
    if (course.graded_count === course.total_students) return 'bg-green-50 text-green-700 border-green-200';
    return 'bg-yellow-50 text-yellow-700 border-yellow-200';
};

const handlePublishSession = (isPublish: boolean) => {
    const sessionName = props.sessions.find(s => s.id === form.value.session_id)?.name || '';
    const deptName = form.value.department_id !== 'ALL' 
        ? props.departments.find(d => d.id === form.value.department_id)?.name 
        : null;
    const levelName = form.value.level !== 'ALL' ? `${form.value.level} Level` : null;

    let filterDesc = `for ${sessionName}`;
    if (deptName && levelName) {
        filterDesc += ` (${deptName}, ${levelName})`;
    } else if (deptName) {
        filterDesc += ` (${deptName})`;
    } else if (levelName) {
        filterDesc += ` (${levelName})`;
    }

    const actionText = isPublish ? 'Publish' : 'Unpublish';
    const confirmButtonColor = isPublish ? '#10b981' : '#f43f5e';

    Swal.fire({
        title: `${actionText} Results?`,
        text: `Are you sure you want to ${actionText.toLowerCase()} results ${filterDesc}? Only graded courses will be affected when publishing.`,
        icon: isPublish ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonText: `Yes, ${actionText}`,
        confirmButtonColor: confirmButtonColor,
        cancelButtonText: 'Cancel',
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('admin.results.publish-session', { session: form.value.session_id }), {
                is_published: isPublish,
                department_id: form.value.department_id === 'ALL' ? null : form.value.department_id,
                level: form.value.level === 'ALL' ? null : form.value.level,
            }, {
                onSuccess: () => {
                    Swal.fire(
                        isPublish ? 'Published!' : 'Unpublished!',
                        `Results have been successfully ${isPublish ? 'published' : 'unpublished'}.`,
                        'success'
                    );
                },
                onError: () => {
                    Swal.fire('Error', 'An error occurred while updating the publishing status.', 'error');
                }
            });
        }
    });
};
</script>

<template>
    <Head title="Course Results" />

    <AdminLayout>
        <div class="space-y-8 p-8">
            <!-- Breadcrumb -->
            <Breadcrumb>
                <BreadcrumbList>
                    <BreadcrumbItem>
                        <BreadcrumbLink as-child>
                            <Link :href="route('dashboard')">
                                <Home class="h-4 w-4" />
                            </Link>
                        </BreadcrumbLink>
                    </BreadcrumbItem>
                    <BreadcrumbSeparator />
                    <BreadcrumbItem>
                        <BreadcrumbPage>Results</BreadcrumbPage>
                    </BreadcrumbItem>
                </BreadcrumbList>
            </Breadcrumb>

            <!-- Header -->
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-4 border-b pb-6">
                <div>
                    <h2 class="text-3xl font-bold tracking-tight text-foreground">Result Management</h2>
                    <p class="text-lg text-muted-foreground mt-1">Manage and upload course results for academic sessions</p>
                    <div class="flex items-center gap-2 mt-2">
                        <Badge variant="secondary" class="text-sm px-3 py-0.5">
                            <FileText class="h-3 w-3 mr-1" />
                            {{ courses.data.length }} Courses
                        </Badge>
                    </div>
                </div>
                <div class="flex items-center gap-2 self-end md:self-start">
                    <a 
                        v-if="form.session_id !== 'ALL'"
                        :href="route('admin.results.print', {
                            session_id: form.session_id === 'ALL' ? '' : form.session_id,
                            semester_id: form.semester_id === 'ALL' ? '' : form.semester_id,
                            department_id: form.department_id === 'ALL' ? '' : form.department_id,
                            level: form.level === 'ALL' ? '' : form.level,
                            publish_status: form.publish_status,
                            has_registrations: form.has_registrations ? 1 : 0
                        })" 
                        target="_blank"
                    >
                        <Button variant="outline" class="shadow-sm">
                            <Printer class="h-4 w-4 mr-1" />
                            Print Broadsheets
                        </Button>
                    </a>

                    <div v-if="props.can.publish_results && form.session_id !== 'ALL'" class="flex gap-2">
                        <Button 
                            variant="outline" 
                            class="border-rose-200 text-rose-700 hover:bg-rose-50"
                            @click="handlePublishSession(false)"
                        >
                            Unpublish Session
                        </Button>
                        <Button 
                            variant="default" 
                            class="bg-emerald-600 hover:bg-emerald-700 text-white"
                            @click="handlePublishSession(true)"
                        >
                            Publish Session
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <Card class="bg-muted/30 border-none shadow-none">
                <CardHeader class="pb-2">
                    <CardTitle class="text-lg font-medium">Filter Courses</CardTitle>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div class="space-y-2">
                        <Label for="course-search" class="text-xs font-medium uppercase text-muted-foreground">Search Course</Label>
                        <div class="relative">
                            <Search class="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground pointer-events-none" />
                            <Input
                                id="course-search"
                                v-model="form.search"
                                type="text"
                                placeholder="Search by course code or title (e.g. ACC 101)..."
                                class="bg-card pl-9 pr-9"
                            />
                            <button
                                v-if="form.search"
                                type="button"
                                aria-label="Clear search"
                                class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                                @click="form.search = ''"
                            >
                                <X class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-6 gap-4">
                        <div class="space-y-2">
                            <Label class="text-xs font-medium uppercase text-muted-foreground">Academic Session</Label>
                            <Select v-model="form.session_id">
                                <SelectTrigger class="bg-card w-full">
                                    <SelectValue placeholder="Select Session" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ALL">All Sessions</SelectItem>
                                    <SelectItem v-for="session in sessions" :key="session.id" :value="session.id">
                                        {{ session.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label class="text-xs font-medium uppercase text-muted-foreground">Semester</Label>
                            <Select v-model="form.semester_id" :disabled="form.session_id === 'ALL'">
                                <SelectTrigger class="bg-card w-full">
                                    <SelectValue placeholder="Select Semester" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ALL">All Semesters</SelectItem>
                                    <SelectItem v-for="sem in filteredSemesters" :key="sem.id" :value="sem.id">
                                        {{ sem.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label class="text-xs font-medium uppercase text-muted-foreground">Department</Label>
                            <Select v-model="form.department_id">
                                <SelectTrigger class="bg-card w-full">
                                    <SelectValue placeholder="All Departments" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ALL">All Departments</SelectItem>
                                    <SelectItem v-for="dept in departments" :key="dept.id" :value="dept.id">
                                        {{ dept.name }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label class="text-xs font-medium uppercase text-muted-foreground">Level</Label>
                            <Select v-model="form.level">
                                <SelectTrigger class="bg-card w-full">
                                    <SelectValue placeholder="All Levels" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="ALL">All Levels</SelectItem>
                                    <SelectItem v-for="lvl in levels" :key="lvl" :value="lvl">
                                        {{ lvl }} Level
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label class="text-xs font-medium uppercase text-muted-foreground">Publish Status</Label>
                            <Select v-model="form.publish_status">
                                <SelectTrigger class="bg-card w-full">
                                    <SelectValue placeholder="All Results" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">All Results</SelectItem>
                                    <SelectItem value="published">Published Only</SelectItem>
                                    <SelectItem value="unpublished">Unpublished Only</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div class="space-y-2">
                            <Label class="text-xs font-medium uppercase text-muted-foreground">Filter Options</Label>
                            <div class="flex items-center space-x-2 h-10 px-3 rounded-md border bg-card">
                                <Switch
                                    id="has_registrations"
                                    v-model:checked="form.has_registrations"
                                />
                                <Label for="has_registrations" class="text-sm font-normal cursor-pointer">
                                    With Registrations Only
                                </Label>
                            </div>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- Courses Table -->
            <Card class="shadow-sm border-muted">
                <CardContent class="p-0">
                    <Table>
                        <TableHeader>
                            <TableRow class="hover:bg-transparent border-b">
                                <TableHead class="h-12 w-[140px] cursor-pointer select-none" @click="toggleSort('code')">
                                    <div class="flex items-center gap-1">
                                        Course Code
                                        <ArrowUpDown v-if="form.sort_by !== 'code'" class="h-3 w-3" />
                                        <ArrowUp v-else-if="form.sort_dir === 'asc'" class="h-3 w-3 text-primary" />
                                        <ArrowDown v-else class="h-3 w-3 text-primary" />
                                    </div>
                                </TableHead>
                                <TableHead class="h-12">Course Title</TableHead>
                                <TableHead class="h-12 cursor-pointer select-none" @click="toggleSort('department')">
                                    <div class="flex items-center gap-1">
                                        Department
                                        <ArrowUpDown v-if="form.sort_by !== 'department'" class="h-3 w-3" />
                                        <ArrowUp v-else-if="form.sort_dir === 'asc'" class="h-3 w-3 text-primary" />
                                        <ArrowDown v-else class="h-3 w-3 text-primary" />
                                    </div>
                                </TableHead>
                                <TableHead class="h-12 w-[110px] cursor-pointer select-none" @click="toggleSort('level')">
                                    <div class="flex items-center gap-1">
                                        Level
                                        <ArrowUpDown v-if="form.sort_by !== 'level'" class="h-3 w-3" />
                                        <ArrowUp v-else-if="form.sort_dir === 'asc'" class="h-3 w-3 text-primary" />
                                        <ArrowDown v-else class="h-3 w-3 text-primary" />
                                    </div>
                                </TableHead>
                                <TableHead class="h-12 w-[180px]">Grading Progress</TableHead>
                                <TableHead class="h-12 w-[150px]">Publish Status</TableHead>
                                <TableHead class="h-12 w-[160px] text-right">Actions</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <tr v-if="courses.data.length === 0">
                                <td colspan="7" class="p-12 text-center text-muted-foreground">
                                    <div class="flex flex-col items-center gap-3">
                                        <div class="p-4 rounded-full bg-muted/50">
                                            <BookOpen class="h-8 w-8 text-muted-foreground/50" />
                                        </div>
                                        <div class="space-y-1">
                                            <p class="font-medium text-lg text-foreground">No courses found</p>
                                            <p class="text-sm">Try adjusting your filters to see more results.</p>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <TableRow v-for="course in courses.data" :key="course.id" class="hover:bg-muted/30 transition-colors">
                                <TableCell class="font-mono font-medium text-primary">{{ course.code }}</TableCell>
                                <TableCell>
                                    <div class="flex flex-col">
                                        <span class="font-medium text-foreground">{{ course.title }}</span>
                                        <span class="text-xs text-muted-foreground">{{ course.units }} Units</span>
                                    </div>
                                </TableCell>
                                <TableCell>{{ course.department?.name || 'N/A' }}</TableCell>
                                <TableCell>
                                    <Badge variant="outline">{{ course.level }}</Badge>
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        :variant="getProgressVariant(course)"
                                        :class="getProgressColor(course)"
                                    >
                                        {{ course.graded_count }} / {{ course.total_students }} Graded
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <Badge 
                                        v-if="course.total_students === 0"
                                        variant="outline"
                                        class="bg-gray-50 text-gray-500 border-gray-200"
                                    >
                                        No Students
                                    </Badge>
                                    <Badge 
                                        v-else-if="course.published_count === course.total_students"
                                        variant="default"
                                        class="bg-green-600 hover:bg-green-600 text-white"
                                    >
                                        Published
                                    </Badge>
                                    <Badge 
                                        v-else-if="course.published_count > 0"
                                        variant="secondary"
                                        class="bg-yellow-50 text-yellow-700 border-yellow-200"
                                    >
                                        Partial ({{ course.published_count }}/{{ course.total_students }})
                                    </Badge>
                                    <Badge 
                                        v-else
                                        variant="outline"
                                        class="bg-gray-100 text-gray-700 border-gray-300"
                                    >
                                        Unpublished
                                    </Badge>
                                </TableCell>
                                <TableCell class="text-right">
                                    <Link :href="route('admin.results.edit', { course: course.id, session_id: form.session_id === 'ALL' ? '' : form.session_id })">
                                        <Button size="sm" variant="default" class="shadow-sm">
                                            <GraduationCap class="h-4 w-4 mr-1" />
                                            Manage Results
                                        </Button>
                                    </Link>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>

            <div class="mt-6 flex justify-end">
                <Pagination :links="courses.links" />
            </div>
        </div>
    </AdminLayout>
</template>
