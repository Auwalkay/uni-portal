<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { Plus, Trash2, Save, Edit, CheckCircle2, ShieldCheck, Sliders } from 'lucide-vue-next';
import Swal from 'sweetalert2';
import { ref } from 'vue';
import { route } from 'ziggy-js';

import AdminLayout from '@/layouts/AdminLayout.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

interface GradeRule {
    grade: string;
    min: number;
    max: number;
    point: number;
}

interface GradingScale {
    id: string;
    name: string;
    stream: 'UG' | 'PG' | 'ALL';
    is_default: boolean;
    is_active: boolean;
    rules: GradeRule[];
}

const props = defineProps<{
    settings: {
        result_max_ca_score: number;
        result_max_exam_score: number;
        lecturers_can_enter_exam_scores: boolean;
        ca_upload_enabled: boolean;
        ca_upload_starts_at?: string;
        ca_upload_ends_at?: string;
    };
    gradingScales: GradingScale[];
}>();

const breadcrumbs = [
    { title: 'Examinations Hub', href: '/admin/exams' },
    { title: 'Exam Settings', href: '/admin/exams/settings' },
];

const scoreForm = useForm({
    result_max_ca_score: props.settings.result_max_ca_score ?? 30,
    result_max_exam_score: props.settings.result_max_exam_score ?? 70,
    lecturers_can_enter_exam_scores: Boolean(props.settings.lecturers_can_enter_exam_scores),
    ca_upload_enabled: props.settings.ca_upload_enabled ?? true,
    ca_upload_starts_at: props.settings.ca_upload_starts_at ? props.settings.ca_upload_starts_at.slice(0, 16) : '',
    ca_upload_ends_at: props.settings.ca_upload_ends_at ? props.settings.ca_upload_ends_at.slice(0, 16) : '',
});

const saveScoreSettings = () => {
    scoreForm.post(route('admin.exams.settings.update'), {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire('Saved', 'Exam scoring settings updated.', 'success');
        },
        onError: (errors) => {
            const msg = Object.values(errors)[0] || 'Failed to update exam settings.';
            Swal.fire('Error', String(msg), 'error');
        },
    });
};

const isScaleModalOpen = ref(false);
const editingScaleId = ref<string | null>(null);
const scaleForm = useForm({
    name: '',
    stream: 'UG' as 'UG' | 'PG' | 'ALL',
    is_default: false,
    is_active: true,
    rules: [] as GradeRule[],
});

const openCreateScale = () => {
    editingScaleId.value = null;
    scaleForm.name = '';
    scaleForm.stream = 'UG';
    scaleForm.is_default = false;
    scaleForm.is_active = true;
    scaleForm.rules = [
        { grade: 'A', min: 70, max: 100, point: 5.0 },
        { grade: 'B', min: 60, max: 69, point: 4.0 },
        { grade: 'C', min: 50, max: 59, point: 3.0 },
        { grade: 'D', min: 45, max: 49, point: 2.0 },
        { grade: 'E', min: 40, max: 44, point: 1.0 },
        { grade: 'F', min: 0, max: 39, point: 0.0 },
    ];
    isScaleModalOpen.value = true;
};

const openEditScale = (scale: GradingScale) => {
    editingScaleId.value = scale.id;
    scaleForm.name = scale.name;
    scaleForm.stream = scale.stream;
    scaleForm.is_default = Boolean(scale.is_default);
    scaleForm.is_active = Boolean(scale.is_active);
    scaleForm.rules = (scale.rules || []).map(r => ({ ...r }));
    isScaleModalOpen.value = true;
};

const addRuleRow = () => {
    scaleForm.rules.push({ grade: '', min: 0, max: 0, point: 0 });
};

const removeRuleRow = (idx: number) => {
    scaleForm.rules.splice(idx, 1);
};

const saveScale = () => {
    const opts = {
        preserveScroll: true,
        onSuccess: () => {
            isScaleModalOpen.value = false;
            Swal.fire('Saved', 'Grading scale saved successfully.', 'success');
        },
        onError: (errors: Record<string, string>) => {
            const msg = Object.values(errors)[0] || 'Failed to save grading scale.';
            Swal.fire('Error', String(msg), 'error');
        },
    };

    if (editingScaleId.value) {
        scaleForm.put(route('admin.exams.settings.scales.update', editingScaleId.value), opts);
    } else {
        scaleForm.post(route('admin.exams.settings.scales.store'), opts);
    }
};

const deleteScale = (scale: GradingScale) => {
    Swal.fire({
        title: `Delete "${scale.name}"?`,
        text: 'This grading scale will be permanently removed.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        confirmButtonText: 'Yes, Delete',
    }).then((res) => {
        if (!res.isConfirmed) return;
        router.delete(route('admin.exams.settings.scales.destroy', scale.id), {
            preserveScroll: true,
        });
    });
};
</script>

<template>
    <Head title="Exam Settings" />

    <AdminLayout :breadcrumbs="breadcrumbs">
        <div class="space-y-8 p-6 md:p-8 max-w-6xl mx-auto">
            <div>
                <h2 class="text-3xl font-bold tracking-tight text-foreground">Exam &amp; Grading Settings</h2>
                <p class="text-muted-foreground mt-1">
                    Configure CA/Exam score split, lecturer exam entry permissions, and flexible grading scales.
                </p>
            </div>

            <!-- Score Split & Access Control -->
            <Card>
                <CardHeader>
                    <CardTitle class="flex items-center gap-2">
                        <Sliders class="h-5 w-5 text-indigo-600" />
                        Score Split &amp; Lecturer Access Control
                    </CardTitle>
                    <CardDescription>
                        Test (CA) + Exam maximum scores must sum to 100. By default, only Exams Office / Admin (`enter_exam_scores`) can enter Exam scores.
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-6">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-2">
                            <Label for="max_ca">Max Test / CA Score</Label>
                            <Input
                                id="max_ca"
                                type="number"
                                min="0"
                                max="100"
                                v-model="scoreForm.result_max_ca_score"
                            />
                            <p class="text-xs text-muted-foreground">Default: 30</p>
                        </div>
                        <div class="space-y-2">
                            <Label for="max_exam">Max Exam Score</Label>
                            <Input
                                id="max_exam"
                                type="number"
                                min="0"
                                max="100"
                                v-model="scoreForm.result_max_exam_score"
                            />
                            <p class="text-xs text-muted-foreground">Default: 70</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-between rounded-lg border p-4 bg-muted/20">
                        <div class="space-y-0.5 pr-4">
                            <Label for="lecturer_exam_toggle" class="text-sm font-semibold">Allow Lecturers to Enter Exam Scores</Label>
                            <p class="text-xs text-muted-foreground">
                                When disabled (recommended), lecturers can only enter Test / CA scores; only users with `enter_exam_scores` or `manage_results` can enter Exam scores.
                            </p>
                        </div>
                        <Switch
                            id="lecturer_exam_toggle"
                            :checked="scoreForm.lecturers_can_enter_exam_scores"
                            @update:checked="scoreForm.lecturers_can_enter_exam_scores = $event"
                        />
                    </div>

                    <div class="rounded-lg border p-4 space-y-4 bg-muted/10">
                        <div class="flex items-center justify-between">
                            <div class="space-y-0.5 pr-4">
                                <Label for="ca_upload_enabled" class="text-sm font-semibold">Enable CA / Test Score Upload</Label>
                                <p class="text-xs text-muted-foreground">
                                    Turn off to immediately stop lecturers from uploading or editing CA scores (Exams Office / Admin can still override).
                                </p>
                            </div>
                            <Switch
                                id="ca_upload_enabled"
                                :checked="scoreForm.ca_upload_enabled"
                                @update:checked="scoreForm.ca_upload_enabled = $event"
                            />
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="space-y-1.5">
                                <Label for="ca_upload_starts_at">CA Upload Opens (Optional)</Label>
                                <Input
                                    id="ca_upload_starts_at"
                                    type="datetime-local"
                                    v-model="scoreForm.ca_upload_starts_at"
                                    :disabled="!scoreForm.ca_upload_enabled"
                                />
                            </div>
                            <div class="space-y-1.5">
                                <Label for="ca_upload_ends_at">CA Upload Closes (Optional)</Label>
                                <Input
                                    id="ca_upload_ends_at"
                                    type="datetime-local"
                                    v-model="scoreForm.ca_upload_ends_at"
                                    :disabled="!scoreForm.ca_upload_enabled"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <Button @click="saveScoreSettings" :disabled="scoreForm.processing">
                            <Save class="h-4 w-4 mr-2" />
                            Save Score Settings
                        </Button>
                    </div>
                </CardContent>
            </Card>

            <!-- Grading Scales -->
            <Card>
                <CardHeader class="flex flex-row items-center justify-between gap-4">
                    <div>
                        <CardTitle class="flex items-center gap-2">
                            <ShieldCheck class="h-5 w-5 text-emerald-600" />
                            Grading Scale Types
                        </CardTitle>
                        <CardDescription>
                            Add or customize grading scales for Undergraduate, Postgraduate, or future programmes.
                        </CardDescription>
                    </div>
                    <Button @click="openCreateScale" class="gap-2">
                        <Plus class="h-4 w-4" />
                        Add Grading Scale
                    </Button>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div
                        v-for="scale in gradingScales"
                        :key="scale.id"
                        class="rounded-xl border p-4 space-y-3 bg-card"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-2">
                                <h3 class="font-bold text-base">{{ scale.name }}</h3>
                                <Badge variant="outline">{{ scale.stream }}</Badge>
                                <Badge v-if="scale.is_default" class="bg-emerald-600 text-white hover:bg-emerald-600">
                                    <CheckCircle2 class="h-3 w-3 mr-1" /> Default
                                </Badge>
                            </div>
                            <div class="flex items-center gap-2">
                                <Button variant="outline" size="sm" @click="openEditScale(scale)">
                                    <Edit class="h-3.5 w-3.5 mr-1" /> Edit
                                </Button>
                                <Button
                                    v-if="!scale.is_default"
                                    variant="ghost"
                                    size="sm"
                                    class="text-rose-600 hover:bg-rose-50"
                                    @click="deleteScale(scale)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </Button>
                            </div>
                        </div>

                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Grade</TableHead>
                                    <TableHead>Score Range</TableHead>
                                    <TableHead class="text-right">Grade Point</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="(rule, idx) in scale.rules" :key="idx">
                                    <TableCell class="font-bold">{{ rule.grade }}</TableCell>
                                    <TableCell class="font-mono">{{ rule.min }} – {{ rule.max }}</TableCell>
                                    <TableCell class="text-right font-mono">{{ Number(rule.point).toFixed(2) }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Add / Edit Scale Dialog -->
        <Dialog :open="isScaleModalOpen" @update:open="isScaleModalOpen = $event">
            <DialogContent class="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{{ editingScaleId ? 'Edit Grading Scale' : 'New Grading Scale' }}</DialogTitle>
                    <DialogDescription>
                        Define grade letters, score ranges (0–100), and grade points without overlapping bands.
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4 py-2">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="space-y-1.5">
                            <Label>Scale Name</Label>
                            <Input v-model="scaleForm.name" placeholder="e.g. Undergraduate 5.0 Scale" />
                        </div>
                        <div class="space-y-1.5">
                            <Label>Stream</Label>
                            <Select v-model="scaleForm.stream">
                                <SelectTrigger><SelectValue /></SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="UG">Undergraduate (UG)</SelectItem>
                                    <SelectItem value="PG">Postgraduate (PG)</SelectItem>
                                    <SelectItem value="ALL">All Streams</SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    <div class="flex items-center space-x-2">
                        <Switch
                            id="scale_default"
                            :checked="scaleForm.is_default"
                            @update:checked="scaleForm.is_default = $event"
                        />
                        <Label for="scale_default" class="text-sm font-medium cursor-pointer">
                            Set as active default scale for this stream
                        </Label>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <Label>Grade Bands</Label>
                            <Button type="button" variant="outline" size="sm" @click="addRuleRow">
                                <Plus class="h-3.5 w-3.5 mr-1" /> Add Band
                            </Button>
                        </div>
                        <div class="space-y-2">
                            <div
                                v-for="(rule, idx) in scaleForm.rules"
                                :key="idx"
                                class="grid grid-cols-12 gap-2 items-center"
                            >
                                <div class="col-span-3">
                                    <Input v-model="rule.grade" placeholder="Grade (e.g. A)" />
                                </div>
                                <div class="col-span-3">
                                    <Input type="number" v-model="rule.min" placeholder="Min" min="0" max="100" />
                                </div>
                                <div class="col-span-3">
                                    <Input type="number" v-model="rule.max" placeholder="Max" min="0" max="100" />
                                </div>
                                <div class="col-span-2">
                                    <Input type="number" step="0.1" v-model="rule.point" placeholder="Pt" min="0" max="10" />
                                </div>
                                <div class="col-span-1 text-right">
                                    <Button type="button" variant="ghost" size="icon" class="text-rose-600" @click="removeRuleRow(idx)">
                                        <Trash2 class="h-4 w-4" />
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" @click="isScaleModalOpen = false">Cancel</Button>
                    <Button @click="saveScale" :disabled="scaleForm.processing">Save Scale</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </AdminLayout>
</template>
