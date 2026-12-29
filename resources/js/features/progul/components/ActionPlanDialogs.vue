<script setup lang="ts">
import { computed, reactive, ref, shallowRef, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldDescription, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import { formatCurrencyIdr } from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { ActionPlan, AgencySummary, ProgramActivation, SubActivityOption } from '@/types/domain';

const FUNDING_SOURCES = [
  'APBD Murni',
  'APBD-P',
  'DAU',
  'DAK Fisik',
  'DAK Non-Fisik',
  'DBH',
  'PAD',
  'BLUD',
  'Hibah / Lainnya',
];

const {
  programId,
  remainingWeight,
  activations = [],
  subActivities = [],
  agencies = [],
  programAgencies = [],
  defaultAgencyId = '',
} = defineProps<{
  programId: string;
  remainingWeight: number;
  activations?: ProgramActivation[];
  subActivities?: SubActivityOption[];
  agencies?: AgencySummary[];
  programAgencies?: AgencySummary[];
  defaultAgencyId?: string;
}>();

const emit = defineEmits<{
  updated: [];
}>();

const auth = useAuthStore();
const userAgencyId = computed(() => auth.user?.agency?.id ?? null);
const isOperatorOpd = computed(() => auth.primaryRole === 'operator_opd' && Boolean(userAgencyId.value));

// 1. Add / Edit Action Plan Dialog
const addOpen = shallowRef(false);
const editingPlanId = shallowRef<string | null>(null);
const savingPlan = shallowRef(false);
const planForm = reactive({
  title: '',
  description: '',
  program_activation_id: 'none',
  agency_id: '',
  sub_activity_id: 'none',
  funding_source: 'APBD Murni',
  is_physical: true,
  location_name: '',
  latitude: '-0.9471',
  longitude: '100.3605',
  weight_pct: 20,
  start_date: '2026-03-01',
  due_date: '2026-12-20',
});

const involvedAgencyIds = computed(() => {
  const ids = new Set<string>();
  if (defaultAgencyId) ids.add(defaultAgencyId);
  programAgencies.forEach((a) => ids.add(a.id));
  if (planForm.program_activation_id !== 'none') {
    const act = activations.find((a) => a.id === planForm.program_activation_id);
    if (act?.agency_id) ids.add(act.agency_id);
    act?.agencies?.forEach((a) => ids.add(a.id));
  }
  return ids;
});

const prioritizedAgencies = computed(() => {
  if (isOperatorOpd.value && userAgencyId.value) {
    return agencies.filter((a) => a.id === userAgencyId.value);
  }
  return agencies.filter((a) => involvedAgencyIds.value.has(a.id));
});

const otherAgencies = computed(() => {
  if (isOperatorOpd.value) return [];
  return agencies.filter((a) => !involvedAgencyIds.value.has(a.id));
});

const filteredSubActivitiesForPlan = computed(() => {
  if (!planForm.agency_id) return [];
  return subActivities.filter((s) => s.agency_id === planForm.agency_id);
});

watch(
  () => planForm.program_activation_id,
  (actId) => {
    if (isOperatorOpd.value && userAgencyId.value) {
      planForm.agency_id = userAgencyId.value;
      return;
    }
    if (actId === 'none' || editingPlanId.value !== null) return;
    const act = activations.find((a) => a.id === actId);
    const preferred = act?.agencies?.[0]?.id ?? act?.agency_id;
    if (preferred) {
      planForm.agency_id = preferred;
    }
  },
);

watch(
  () => planForm.agency_id,
  (nextAgencyId) => {
    if (planForm.sub_activity_id === 'none') return;
    const stillValid = subActivities.some((s) => s.id === planForm.sub_activity_id && s.agency_id === nextAgencyId);
    if (!stillValid) {
      planForm.sub_activity_id = 'none';
    }
  },
);

// 2. Tag Sub Kegiatan & Sumber Dana Dialog
interface TagItemDraft {
  sub_activity_id: string;
  selected: boolean;
  code: string;
  name: string;
  ceiling: number;
  financial_pct: number;
  funding_source: string;
  allocated_budget: number;
  notes: string;
}

const tagOpen = shallowRef(false);
const tagPlan = shallowRef<ActionPlan | null>(null);
const savingTag = shallowRef(false);
const tagDrafts = ref<TagItemDraft[]>([]);

function openTagSubActivities(plan: ActionPlan): void {
  tagPlan.value = plan;
  const targetAgencyId = plan.agency_id ?? defaultAgencyId;
  const existingBySubId = new Map(
    (plan.sub_activities ?? []).map((s) => [s.id, s]),
  );

  const opdSubs = subActivities.filter((s) => s.agency_id === targetAgencyId);
  tagDrafts.value = opdSubs.map((sub) => {
    const existing = existingBySubId.get(sub.id);
    return {
      sub_activity_id: sub.id,
      selected: Boolean(existing) || plan.sub_activity_id === sub.id,
      code: sub.code,
      name: sub.name,
      ceiling: sub.budget_ceiling ?? 0,
      financial_pct: sub.financial_pct,
      funding_source: existing?.pivot?.funding_source ?? 'APBD Murni',
      allocated_budget: existing?.pivot?.allocated_budget ?? (sub.budget_ceiling ?? 0),
      notes: existing?.pivot?.notes ?? '',
    };
  });
  tagOpen.value = true;
}

async function submitTagSubActivities(): Promise<void> {
  if (!tagPlan.value) return;
  savingTag.value = true;
  try {
    const items = tagDrafts.value
      .filter((d) => d.selected)
      .map((d) => ({
        sub_activity_id: d.sub_activity_id,
        funding_source: d.funding_source,
        allocated_budget: d.allocated_budget > 0 ? d.allocated_budget : null,
        notes: d.notes || null,
      }));

    await api.put(`/action-plans/${tagPlan.value.id}/sub-activities`, { items });
    toast.success(`Berhasil menautkan ${items.length} Sub Kegiatan & sumber dana.`);
    tagOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal menyimpan tautan Sub Kegiatan & sumber dana.');
  } finally {
    savingTag.value = false;
  }
}

// 3. Update Progress Dialog
const progressOpen = shallowRef(false);
const savingProgress = shallowRef(false);
const activePlan = shallowRef<ActionPlan | null>(null);
const progressForm = reactive({
  reported_progress_pct: 0,
  status: 'in_progress',
  decrease_reason: '',
});

const isProgressDecreasing = computed(
  () => activePlan.value !== null && Number(progressForm.reported_progress_pct) < activePlan.value.reported_progress_pct,
);

// 4. Upload Evidence Dialog (Spatie MediaLibrary)
const evidenceOpen = shallowRef(false);
const uploading = shallowRef(false);
const selectedFile = shallowRef<File | null>(null);
const evidenceForm = reactive({
  category: 'progress',
  title: '',
  description: '',
  latitude: '-0.9471',
  longitude: '100.3605',
});

function openAddPlan(): void {
  editingPlanId.value = null;
  planForm.title = '';
  planForm.description = '';
  planForm.program_activation_id = 'none';
  planForm.agency_id = isOperatorOpd.value && userAgencyId.value
    ? userAgencyId.value
    : (defaultAgencyId || (agencies[0]?.id ?? ''));
  planForm.sub_activity_id = 'none';
  planForm.funding_source = 'APBD Murni';
  planForm.is_physical = true;
  planForm.location_name = '';
  planForm.latitude = '-0.9471';
  planForm.longitude = '100.3605';
  planForm.weight_pct = remainingWeight > 0 ? Math.min(25, remainingWeight) : 10;
  planForm.start_date = '2026-03-01';
  planForm.due_date = '2026-12-20';
  addOpen.value = true;
}

function openEditPlan(plan: ActionPlan): void {
  editingPlanId.value = plan.id;
  planForm.title = plan.title;
  planForm.description = plan.description ?? '';
  planForm.program_activation_id = plan.program_activation_id ?? 'none';
  planForm.agency_id = plan.agency_id ?? defaultAgencyId;
  planForm.sub_activity_id = plan.sub_activity_id ?? 'none';
  planForm.is_physical = plan.is_physical;
  planForm.location_name = plan.location_name ?? '';
  planForm.latitude = plan.latitude ? String(plan.latitude) : '-0.9471';
  planForm.longitude = plan.longitude ? String(plan.longitude) : '100.3605';
  planForm.weight_pct = plan.weight_pct;
  planForm.start_date = plan.start_date.slice(0, 10);
  planForm.due_date = plan.due_date.slice(0, 10);
  addOpen.value = true;
}

function openUpdateProgress(plan: ActionPlan): void {
  activePlan.value = plan;
  progressForm.reported_progress_pct = plan.reported_progress_pct;
  progressForm.status = plan.status;
  progressForm.decrease_reason = '';
  progressOpen.value = true;
}

function openUploadEvidence(plan: ActionPlan): void {
  activePlan.value = plan;
  evidenceForm.title = `Eviden ${plan.title}`;
  evidenceForm.description = '';
  evidenceForm.latitude = plan.latitude ? String(plan.latitude) : '-0.9471';
  evidenceForm.longitude = plan.longitude ? String(plan.longitude) : '100.3605';
  selectedFile.value = null;
  evidenceOpen.value = true;
}

function handleFileChange(event: Event): void {
  const input = event.target as HTMLInputElement;
  selectedFile.value = input.files?.[0] ?? null;
}

async function submitPlan(): Promise<void> {
  if (!planForm.agency_id) {
    toast.error('OPD Pelaksana wajib dipilih sebelum menyimpan Rencana Aksi.');
    return;
  }
  savingPlan.value = true;
  try {
    const basePayload = {
      title: planForm.title,
      description: planForm.description,
      program_activation_id: planForm.program_activation_id !== 'none' ? planForm.program_activation_id : null,
      agency_id: planForm.agency_id,
      is_physical: planForm.is_physical,
      location_name: planForm.is_physical ? planForm.location_name : null,
      latitude: planForm.is_physical && planForm.latitude ? Number(planForm.latitude) : null,
      longitude: planForm.is_physical && planForm.longitude ? Number(planForm.longitude) : null,
      weight_pct: planForm.weight_pct,
      start_date: planForm.start_date,
      due_date: planForm.due_date,
    };

    if (editingPlanId.value !== null) {
      await api.patch(`/action-plans/${editingPlanId.value}`, basePayload);
      toast.success('Rencana Aksi berhasil diperbarui.');
    } else {
      await api.post(`/progul/${programId}/action-plans`, {
        ...basePayload,
        sub_activity_id: planForm.sub_activity_id !== 'none' ? planForm.sub_activity_id : null,
        funding_source: planForm.funding_source,
      });
      toast.success('Rencana Aksi baru berhasil ditambahkan.');
    }

    addOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal menyimpan Renaksi. Periksa tanggal, bobot, dan hak akses OPD.');
  } finally {
    savingPlan.value = false;
  }
}

async function submitProgress(): Promise<void> {
  if (!activePlan.value) return;
  savingProgress.value = true;
  try {
    await api.patch(`/action-plans/${activePlan.value.id}/progress`, progressForm);
    toast.success('Progres Renaksi diperbarui (klaim OPD).');
    progressOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal memperbarui progres.');
  } finally {
    savingProgress.value = false;
  }
}

async function submitEvidence(): Promise<void> {
  if (!activePlan.value) return;
  uploading.value = true;
  try {
    const fd = new FormData();
    fd.append('evidenceable_type', 'action_plan');
    fd.append('evidenceable_id', activePlan.value.id);
    fd.append('category', evidenceForm.category);
    fd.append('title', evidenceForm.title);
    fd.append('description', evidenceForm.description);
    if (evidenceForm.latitude) fd.append('latitude', evidenceForm.latitude);
    if (evidenceForm.longitude) fd.append('longitude', evidenceForm.longitude);
    if (selectedFile.value) fd.append('file', selectedFile.value);

    await api.post('/evidences', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    toast.success('Eviden diunggah via Spatie MediaLibrary & cek geotag/duplikasi otomatis.');
    evidenceOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal mengunggah eviden.');
  } finally {
    uploading.value = false;
  }
}

defineExpose({ openAddPlan, openEditPlan, openTagSubActivities, openUpdateProgress, openUploadEvidence });
</script>

<template>
  <!-- 1. Add / Edit Renaksi -->
  <Dialog v-model:open="addOpen">
    <DialogContent class="sm:max-w-lg max-h-[90vh] overflow-y-auto">
      <DialogHeader>
        <DialogTitle>{{ editingPlanId ? 'Edit Rencana Aksi (Renaksi)' : 'Tambah Rencana Aksi (Renaksi)' }}</DialogTitle>
        <DialogDescription>
          Sisa bobot tersedia menuju 100%: <strong>{{ remainingWeight.toFixed(1) }}%</strong>
        </DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitPlan">
        <FieldGroup>
          <Field v-if="activations.length > 0">
            <FieldLabel for="ap-activation">Aktivasi Progul (Opsional)</FieldLabel>
            <Select v-model="planForm.program_activation_id">
              <SelectTrigger id="ap-activation">
                <SelectValue placeholder="Pilih Aktivasi Progul" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="none">Tanpa Aktivasi Spesifik</SelectItem>
                  <SelectItem v-for="act in activations" :key="act.id" :value="act.id">
                    {{ act.code }} — {{ act.name }}
                  </SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>

          <Field>
            <FieldLabel for="ap-agency">OPD Pelaksana Rencana Aksi <span class="text-destructive">*</span></FieldLabel>
            <Select v-model="planForm.agency_id" :disabled="isOperatorOpd">
              <SelectTrigger id="ap-agency">
                <SelectValue placeholder="Pilih OPD Pelaksana (Wajib)" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup v-if="prioritizedAgencies.length > 0">
                  <SelectLabel>OPD Terlibat pada Progul / Aktivasi</SelectLabel>
                  <SelectItem v-for="ag in prioritizedAgencies" :key="ag.id" :value="ag.id">
                    {{ ag.short_name }} — {{ ag.name }}
                  </SelectItem>
                </SelectGroup>
                <SelectGroup v-if="otherAgencies.length > 0">
                  <SelectLabel>OPD Lainnya</SelectLabel>
                  <SelectItem v-for="ag in otherAgencies" :key="ag.id" :value="ag.id">
                    {{ ag.short_name }} — {{ ag.name }}
                  </SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>

          <div v-if="!editingPlanId" class="grid gap-3 sm:grid-cols-2">
            <Field>
              <FieldLabel for="ap-sub">Sub Kegiatan SIPD OPD (Opsional)</FieldLabel>
              <Select v-model="planForm.sub_activity_id">
                <SelectTrigger id="ap-sub">
                  <SelectValue placeholder="Pilih Sub Kegiatan OPD" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="none">Belum Ditautkan</SelectItem>
                    <SelectItem v-for="sub in filteredSubActivitiesForPlan" :key="sub.id" :value="sub.id">
                      {{ sub.code }} — {{ sub.name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="ap-fund">Sumber Dana</FieldLabel>
              <Select v-model="planForm.funding_source">
                <SelectTrigger id="ap-fund">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem v-for="src in FUNDING_SOURCES" :key="src" :value="src">
                      {{ src }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
          </div>

          <Field>
            <FieldLabel for="ap-title">Judul Rencana Aksi</FieldLabel>
            <Input id="ap-title" v-model="planForm.title" required />
          </Field>
          <Field orientation="horizontal">
            <FieldLabel for="ap-phys">Kegiatan Fisik (Wajib Lokasi &amp; Koordinat)</FieldLabel>
            <Switch id="ap-phys" v-model="planForm.is_physical" />
          </Field>
          <Field v-if="planForm.is_physical">
            <FieldLabel for="ap-loc">Nama Lokasi</FieldLabel>
            <Input id="ap-loc" v-model="planForm.location_name" placeholder="Jl. Khatib Sulaiman" :required="planForm.is_physical" />
          </Field>
          <div v-if="planForm.is_physical" class="grid grid-cols-2 gap-3">
            <Field>
              <FieldLabel for="ap-lat">Latitude</FieldLabel>
              <Input id="ap-lat" v-model="planForm.latitude" :required="planForm.is_physical" />
            </Field>
            <Field>
              <FieldLabel for="ap-lng">Longitude</FieldLabel>
              <Input id="ap-lng" v-model="planForm.longitude" :required="planForm.is_physical" />
            </Field>
          </div>
          <div class="grid grid-cols-3 gap-3">
            <Field>
              <FieldLabel for="ap-w">Bobot (%)</FieldLabel>
              <Input id="ap-w" v-model.number="planForm.weight_pct" type="number" step="0.5" min="0.5" max="100" required />
            </Field>
            <Field>
              <FieldLabel for="ap-start">Mulai</FieldLabel>
              <Input id="ap-start" v-model="planForm.start_date" type="date" required />
            </Field>
            <Field>
              <FieldLabel for="ap-due">Selesai</FieldLabel>
              <Input id="ap-due" v-model="planForm.due_date" type="date" required />
            </Field>
          </div>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="savingPlan">
            <Spinner v-if="savingPlan" data-icon="inline-start" />
            <span>{{ editingPlanId ? 'Simpan Perubahan' : 'Simpan Renaksi' }}</span>
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <!-- 2. Tag Sub Kegiatan & Sumber Dana -->
  <Dialog v-model:open="tagOpen">
    <DialogContent class="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
      <DialogHeader>
        <DialogTitle>Tag Sub Kegiatan SIPD &amp; Sumber Dana</DialogTitle>
        <DialogDescription>
          {{ tagPlan?.title }} — OPD Pelaksana: <strong>{{ tagPlan?.agency?.short_name ?? 'OPD' }}</strong>
        </DialogDescription>
      </DialogHeader>
      <div class="flex flex-col gap-3">
        <div v-if="tagDrafts.length === 0" class="rounded-md border border-dashed p-6 text-center text-sm text-muted-foreground">
          Belum ada Sub Kegiatan SIPD terdaftar untuk OPD {{ tagPlan?.agency?.short_name }}. Tambahkan terlebih dahulu di menu Kinerja OPD.
        </div>
        <div
          v-for="item in tagDrafts"
          :key="item.sub_activity_id"
          class="flex flex-col gap-2.5 rounded-lg border p-3"
          :class="item.selected ? 'border-primary bg-primary/5' : 'bg-background'"
        >
          <label class="flex cursor-pointer items-start gap-2.5">
            <input
              v-model="item.selected"
              type="checkbox"
              class="mt-1 size-4 accent-primary"
            />
            <div class="flex flex-1 flex-col gap-0.5">
              <div class="flex flex-wrap items-center gap-2">
                <Badge variant="outline" class="font-mono text-[11px]">{{ item.code }}</Badge>
                <span class="text-sm font-medium">{{ item.name }}</span>
              </div>
              <span class="text-xs text-muted-foreground">
                Pagu DPA: {{ formatCurrencyIdr(item.ceiling) }} · Serapan {{ item.financial_pct }}%
              </span>
            </div>
          </label>
          <div v-if="item.selected" class="grid gap-2 pl-6 sm:grid-cols-3">
            <Field>
              <FieldLabel class="text-xs">Sumber Dana</FieldLabel>
              <Select v-model="item.funding_source">
                <SelectTrigger class="h-8 text-xs">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem v-for="src in FUNDING_SOURCES" :key="src" :value="src">
                      {{ src }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel class="text-xs">Alokasi ke Renaksi (Rp)</FieldLabel>
              <Input v-model.number="item.allocated_budget" type="number" min="0" class="h-8 text-xs" />
            </Field>
            <Field>
              <FieldLabel class="text-xs">Catatan (Opsional)</FieldLabel>
              <Input v-model="item.notes" placeholder="Keterangan..." class="h-8 text-xs" />
            </Field>
          </div>
        </div>
      </div>
      <DialogFooter>
        <Button :disabled="savingTag" @click="submitTagSubActivities">
          <Spinner v-if="savingTag" data-icon="inline-start" />
          <span>Simpan Tagging Sub Kegiatan</span>
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>

  <!-- 3. Update Progress -->
  <Dialog v-model:open="progressOpen">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Update Progres Renaksi</DialogTitle>
        <DialogDescription>{{ activePlan?.title }}</DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitProgress">
        <FieldGroup>
          <Field>
            <FieldLabel for="pr-pct">Progres Klaim OPD (%)</FieldLabel>
            <Input
              id="pr-pct"
              v-model.number="progressForm.reported_progress_pct"
              type="number"
              min="0"
              max="100"
              step="0.5"
              required
            />
          </Field>
          <Alert v-if="isProgressDecreasing" variant="destructive">
            <AlertTitle>Progres Menurun</AlertTitle>
            <AlertDescription>
              Aturan §2b: progres tidak boleh turun tanpa alasan yang jelas (minimal 10 karakter).
            </AlertDescription>
          </Alert>
          <Field v-if="isProgressDecreasing">
            <FieldLabel for="pr-reason">Alasan Penurunan Progres</FieldLabel>
            <Textarea id="pr-reason" v-model="progressForm.decrease_reason" rows="2" required minlength="10" />
          </Field>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="savingProgress">Simpan Progres</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <!-- 4. Upload Evidence -->
  <Dialog v-model:open="evidenceOpen">
    <DialogContent class="sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Unggah Dokumentasi / Bukti Renaksi</DialogTitle>
        <DialogDescription>
          Disimpan melalui Spatie MediaLibrary dengan pemeriksaan EXIF geotag, timestamp, dan duplikasi hash.
        </DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitEvidence">
        <FieldGroup>
          <Field>
            <FieldLabel for="ev-cat">Kategori Bukti</FieldLabel>
            <Select v-model="evidenceForm.category">
              <SelectTrigger id="ev-cat">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="before">Foto Sebelum (0%)</SelectItem>
                  <SelectItem value="progress">Foto Progres</SelectItem>
                  <SelectItem value="after">Foto Selesai (100%)</SelectItem>
                  <SelectItem value="document">Dokumen / Berita Acara</SelectItem>
                  <SelectItem value="video">Video</SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>
          <Field>
            <FieldLabel for="ev-title">Judul Bukti</FieldLabel>
            <Input id="ev-title" v-model="evidenceForm.title" required />
          </Field>
          <div class="grid grid-cols-2 gap-3">
            <Field>
              <FieldLabel for="ev-lat">Latitude Foto</FieldLabel>
              <Input id="ev-lat" v-model="evidenceForm.latitude" />
            </Field>
            <Field>
              <FieldLabel for="ev-lng">Longitude Foto</FieldLabel>
              <Input id="ev-lng" v-model="evidenceForm.longitude" />
            </Field>
          </div>
          <Field>
            <FieldLabel for="ev-file">File Foto / Dokumen (Max 15 MB)</FieldLabel>
            <Input id="ev-file" type="file" accept="image/*,.pdf" @change="handleFileChange" />
            <FieldDescription>Bila foto JPEG memiliki EXIF GPS, sistem membandingkannya otomatis terhadap geofence 300 m.</FieldDescription>
          </Field>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="uploading">
            <Spinner v-if="uploading" data-icon="inline-start" />
            <span>Unggah &amp; Cek Otomatis</span>
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
