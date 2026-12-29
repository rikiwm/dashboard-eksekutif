<script setup lang="ts">
import { computed, reactive, ref, shallowRef, useTemplateRef } from 'vue';
import { useRoute } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import {
  ArrowLeftIcon,
  Building2Icon,
  CheckCircle2Icon,
  FileCheckIcon,
  FileUpIcon,
  Link2Icon,
  MapPinIcon,
  PencilIcon,
  PlusIcon,
  ShieldAlertIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import ActionPlanDialogs from '@/features/progul/components/ActionPlanDialogs.vue';
import IndicatorDialogs from '@/features/progul/components/IndicatorDialogs.vue';
import ProgulActivationDialog from '@/features/progul/components/ProgulActivationDialog.vue';
import ProgulDetailTelemetryHero from '@/features/progul/components/ProgulDetailTelemetryHero.vue';
import ProgulEvidenceMap from '@/features/progul/components/ProgulEvidenceMap.vue';
import ProgulLogicStepper from '@/features/progul/components/ProgulLogicStepper.vue';
import { api } from '@/lib/api';
import { formatDateId, formatIssueSource, formatPercent } from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { ActionPlan, ApiEnvelope, EvidenceItem, FlagshipProgram, ProgramActivation } from '@/types/domain';

const route = useRoute();
const auth = useAuthStore();
const programId = route.params.id as string;

const actionPlanDialogsRef = useTemplateRef<InstanceType<typeof ActionPlanDialogs>>('actionPlanDialogsRef');
const indicatorDialogsRef = useTemplateRef<InstanceType<typeof IndicatorDialogs>>('indicatorDialogsRef');
const activationOpen = shallowRef(false);
const activeTab = shallowRef('aktivasi');
const renaksiAgencyFilter = shallowRef('all');
const renaksiActivationFilter = shallowRef('all');

const filteredActionPlans = computed(() => {
  const list = program.value?.action_plans ?? [];
  return list.filter((plan) => {
    if (renaksiAgencyFilter.value !== 'all' && plan.agency_id !== renaksiAgencyFilter.value) return false;
    if (renaksiActivationFilter.value !== 'all' && plan.program_activation_id !== renaksiActivationFilter.value) return false;
    return true;
  });
});

const renaksiAgencyOptions = computed(() => {
  const map = new Map<string, string>();
  for (const plan of program.value?.action_plans ?? []) {
    if (plan.agency_id && plan.agency?.short_name) {
      map.set(plan.agency_id, plan.agency.short_name);
    }
  }
  return Array.from(map.entries()).map(([id, short_name]) => ({ id, short_name }));
});

// Multi-OPD Progul dialog
const progAgenciesOpen = shallowRef(false);
const selectedProgAgencyIds = ref<string[]>([]);
const savingProgAgencies = shallowRef(false);

// Add Activation dialog
const addActOpen = shallowRef(false);
const savingAct = shallowRef(false);
const actForm = reactive({
  code: '',
  name: '',
  description: '',
  agency_ids: [] as string[],
});

// Multi-OPD Activation dialog
const actAgenciesOpen = shallowRef(false);
const activeActivation = shallowRef<ProgramActivation | null>(null);
const selectedActAgencyIds = ref<string[]>([]);
const savingActAgencies = shallowRef(false);

function openProgAgenciesDialog(): void {
  if (!program.value) return;
  const ids = new Set<string>([program.value.lead_agency_id]);
  (program.value.agencies ?? []).forEach((a) => ids.add(a.id));
  selectedProgAgencyIds.value = Array.from(ids);
  progAgenciesOpen.value = true;
}

async function saveProgAgencies(): Promise<void> {
  if (!program.value || selectedProgAgencyIds.value.length === 0) return;
  savingProgAgencies.value = true;
  try {
    await api.patch(`/progul/${program.value.id}/agencies`, {
      agency_ids: selectedProgAgencyIds.value,
    });
    toast.success('Daftar OPD Progul berhasil diperbarui.');
    progAgenciesOpen.value = false;
    await refetch();
  } catch {
    toast.error('Gagal memperbarui OPD Progul.');
  } finally {
    savingProgAgencies.value = false;
  }
}

function openAddActivationDialog(): void {
  if (!program.value) return;
  const nextIdx = (program.value.activations?.length ?? 0) + 1;
  actForm.code = `${program.value.code}.${String(nextIdx).padStart(2, '0')}`;
  actForm.name = '';
  actForm.description = '';
  actForm.agency_ids = [program.value.lead_agency_id];
  addActOpen.value = true;
}

async function submitNewActivation(): Promise<void> {
  if (!program.value || actForm.agency_ids.length === 0) {
    toast.error('Pilih minimal 1 OPD pengampu aktivasi.');
    return;
  }
  savingAct.value = true;
  try {
    await api.post(`/progul/${program.value.id}/activations`, actForm);
    toast.success('Aktivasi Progul baru ditambahkan.');
    addActOpen.value = false;
    await refetch();
  } catch {
    toast.error('Gagal menambahkan aktivasi (periksa keunikan kode).');
  } finally {
    savingAct.value = false;
  }
}

function openActAgenciesDialog(act: ProgramActivation): void {
  activeActivation.value = act;
  const ids = new Set<string>();
  if (act.agency_id) ids.add(act.agency_id);
  (act.agencies ?? []).forEach((a) => ids.add(a.id));
  selectedActAgencyIds.value = Array.from(ids);
  actAgenciesOpen.value = true;
}

async function saveActAgencies(): Promise<void> {
  if (!activeActivation.value || selectedActAgencyIds.value.length === 0) {
    toast.error('Pilih minimal 1 OPD untuk aktivasi ini.');
    return;
  }
  savingActAgencies.value = true;
  try {
    await api.patch(`/activations/${activeActivation.value.id}/agencies`, {
      agency_ids: selectedActAgencyIds.value,
    });
    toast.success('OPD Aktivasi berhasil diperbarui.');
    actAgenciesOpen.value = false;
    await refetch();
  } catch {
    toast.error('Gagal memperbarui OPD Aktivasi.');
  } finally {
    savingActAgencies.value = false;
  }
}

const { data: program, isPending, refetch } = useQuery({
  queryKey: ['progul-detail', programId],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<FlagshipProgram>>(`/progul/${programId}`);
    return data.data;
  },
});

const totalWeight = computed(() =>
  (program.value?.action_plans ?? []).reduce((sum, p) => sum + p.weight_pct, 0),
);
const remainingWeight = computed(() => Math.max(0, 100 - totalWeight.value));

async function togglePublicPublish(checked: boolean): Promise<void> {
  if (!program.value) return;
  try {
    await api.patch(`/progul/${program.value.id}/public-publish`, {
      is_public_published: checked,
    });
    toast.success(`Publikasi API padang.go.id ${checked ? 'diaktifkan' : 'dinonaktifkan'}.`);
    await refetch();
  } catch {
    toast.error('Gagal mengubah status publikasi API.');
  }
}

async function requestDynamicVisit(plan: ActionPlan): Promise<void> {
  try {
    await api.post('/verification/visits/dynamic', {
      target_type: 'action_plan',
      target_id: plan.id,
      notes: `Permintaan verifikasi lapangan dinamis untuk Renaksi: ${plan.title}`,
    });
    toast.success('Permintaan verifikasi dinamis dikirim ke Tim Khusus.');
    await refetch();
  } catch {
    toast.error('Gagal mengajukan verifikasi dinamis.');
  }
}

async function reviewEvidence(ev: EvidenceItem, status: 'valid' | 'needs_clarification' | 'rejected'): Promise<void> {
  try {
    await api.patch(`/evidences/${ev.id}/review`, {
      verification_status: status,
      review_note: `Desk review Tim Khusus: ${status}`,
    });
    toast.success(`Eviden ditandai sebagai '${status}'.`);
    await refetch();
  } catch {
    toast.error('Gagal mereviu eviden.');
  }
}

async function approveAchievementOpd(achievementId: string): Promise<void> {
  try {
    await api.post(`/achievements/${achievementId}/approve-opd`);
    toast.success('Capaian indikator disetujui oleh Kepala OPD.');
    await refetch();
  } catch {
    toast.error('Gagal menyetujui capaian (hanya Kepala OPD).');
  }
}

async function transitionAchievement(
  achievementId: string,
  status: 'draft' | 'submitted' | 'approved_opd' | 'desk_reviewed' | 'needs_clarification' | 'verified_doc' | 'verified_field' | 'mismatch',
  note?: string,
): Promise<void> {
  try {
    await api.post(`/achievements/${achievementId}/transition`, { status, note });
    toast.success(`Status capaian diperbarui menjadi '${status}'.`);
    await refetch();
  } catch {
    toast.error('Gagal memperbarui status capaian.');
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <div class="flex items-center justify-between gap-3">
        <Button variant="outline" size="sm" as-child>
          <RouterLink to="/progul">
            <ArrowLeftIcon data-icon="inline-start" />
            <span>Kembali ke Daftar Progul</span>
          </RouterLink>
        </Button>
      </div>

      <Skeleton v-if="isPending" class="h-64 w-full" />

      <template v-else-if="program">
        <!-- Futuristic Telemetry Header Cockpit -->
        <ProgulDetailTelemetryHero
          :program="program"
          @open-agencies="openProgAgenciesDialog"
          @open-activation="activationOpen = true"
          @toggle-public="togglePublicPublish"
        />

        <div v-if="program.cross_consistency_checks?.length" class="flex flex-col gap-2">
          <Alert
            v-for="chk in program.cross_consistency_checks"
            :key="chk.code"
            :variant="chk.severity === 'destructive' ? 'destructive' : 'default'"
          >
            <ShieldAlertIcon class="size-4" />
            <AlertTitle>Peringatan Konsistensi ({{ chk.code }})</AlertTitle>
            <AlertDescription class="text-xs">{{ chk.message }}</AlertDescription>
          </Alert>
        </div>

        <ProgulLogicStepper :program="program" />

        <Tabs v-model="activeTab" class="flex min-w-0 flex-col gap-3">
          <TabsList class="w-fit flex-wrap">
          <TabsTrigger value="aktivasi">Aktivasi Progul ({{ program.activations?.length ?? 0 }})</TabsTrigger>
          <TabsTrigger value="renaksi">Renaksi &amp; Bukti ({{ program.action_plans?.length ?? 0 }})</TabsTrigger>
          <TabsTrigger value="indikator">Indikator Output / Outcome / Dampak ({{ program.indicators?.length ?? 0 }})</TabsTrigger>
          <TabsTrigger value="peta">Peta Bukti &amp; Kunjungan</TabsTrigger>
          <TabsTrigger value="kebijakan">Dasar Hukum ({{ program.policies?.length ?? 0 }})</TabsTrigger>
          <TabsTrigger value="sinyal">
            Sinyal Publik &amp; Temuan ({{ (program.public_issues?.length ?? 0) + (program.findings?.length ?? 0) }})
          </TabsTrigger>
        </TabsList>

        <!-- TAB 0: AKTIVASI PROGUL -->
        <TabsContent value="aktivasi">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-3">
              <div>
                <CardTitle class="text-sm font-semibold">Daftar Aktivasi Progul ({{ program.start_year ?? 2025 }}–{{ program.end_year ?? 2029 }})</CardTitle>
                <CardDescription class="text-xs">
                  Sub-program/aktivasi resmi di bawah {{ program.code }} — {{ program.name }} beserta multi-OPD pengampu.
                </CardDescription>
              </div>
              <Button v-if="auth.can('progul.update')" size="sm" @click="openAddActivationDialog">
                <PlusIcon data-icon="inline-start" />
                <span>Tambah Aktivasi</span>
              </Button>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Kode</TableHead>
                    <TableHead>Nama Aktivasi</TableHead>
                    <TableHead>OPD Pengampu (Multi-OPD)</TableHead>
                    <TableHead class="text-right">Renaksi</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead v-if="auth.can('progul.update')" class="text-right">Aksi</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  <TableRow v-if="!program.activations?.length">
                    <TableCell :colspan="auth.can('progul.update') ? 6 : 5" class="py-8 text-center text-muted-foreground">
                      Belum ada aktivasi terdaftar.
                    </TableCell>
                  </TableRow>
                  <TableRow v-for="act in program.activations ?? []" :key="act.id">
                    <TableCell class="font-mono text-xs font-semibold">{{ act.code }}</TableCell>
                    <TableCell class="whitespace-normal font-medium">{{ act.name }}</TableCell>
                    <TableCell>
                      <div class="flex flex-wrap gap-1">
                        <template v-if="act.agencies && act.agencies.length > 0">
                          <Badge
                            v-for="ag in act.agencies"
                            :key="ag.id"
                            :variant="ag.id === act.agency_id ? 'secondary' : 'outline'"
                          >
                            {{ ag.short_name }}
                          </Badge>
                        </template>
                        <Badge v-else variant="outline">
                          {{ act.agency?.short_name ?? program.lead_agency?.short_name }}
                        </Badge>
                      </div>
                    </TableCell>
                    <TableCell class="text-right tabular-nums">{{ act.action_plans_count ?? 0 }}</TableCell>
                    <TableCell>
                      <Badge :variant="act.is_active ? 'default' : 'secondary'">
                        {{ act.is_active ? 'Aktif' : 'Nonaktif' }}
                      </Badge>
                    </TableCell>
                    <TableCell v-if="auth.can('progul.update')" class="text-right">
                      <Button size="xs" variant="outline" @click="openActAgenciesDialog(act)">
                        <Building2Icon data-icon="inline-start" />
                        <span>Atur OPD</span>
                      </Button>
                    </TableCell>
                  </TableRow>
                </TableBody>
              </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <!-- TAB 1: RENAKSI & BUKTI -->
        <TabsContent value="renaksi" class="flex flex-col gap-3">
          <div class="neu-surface flex flex-wrap items-center justify-between gap-2.5 rounded-xl px-3.5 py-2.5">
            <div class="flex flex-wrap items-center gap-2.5 text-xs">
              <div class="flex items-center gap-1.5">
                <span class="font-medium text-muted-foreground">Total Bobot:</span>
                <Badge :variant="Math.abs(totalWeight - 100) < 0.01 ? 'default' : 'destructive'" class="px-1.5 py-0 text-[10px]">
                  {{ totalWeight.toFixed(1) }}% / 100%
                </Badge>
              </div>
              <Select v-if="renaksiAgencyOptions.length > 0" v-model="renaksiAgencyFilter">
                <SelectTrigger class="h-8 w-40 text-xs">
                  <SelectValue placeholder="Filter OPD" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="all">Semua OPD</SelectItem>
                    <SelectItem v-for="ag in renaksiAgencyOptions" :key="ag.id" :value="ag.id">
                      {{ ag.short_name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
              <Select v-if="(program.activations ?? []).length > 0" v-model="renaksiActivationFilter">
                <SelectTrigger class="h-8 w-48 text-xs">
                  <SelectValue placeholder="Filter Aktivasi" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="all">Semua Aktivasi</SelectItem>
                    <SelectItem v-for="act in program.activations ?? []" :key="act.id" :value="act.id">
                      {{ act.code }} — {{ act.name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </div>
            <Button
              v-if="auth.can('progul.update')"
              size="sm"
              @click="actionPlanDialogsRef?.openAddPlan()"
            >
              <PlusIcon data-icon="inline-start" />
              <span>Tambah Renaksi</span>
            </Button>
          </div>

          <Card v-for="plan in filteredActionPlans" :key="plan.id" size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <div class="flex flex-wrap items-start justify-between gap-2.5">
                <div class="flex min-w-0 flex-1 flex-col gap-1">
                  <div class="flex flex-wrap items-center gap-1.5">
                    <Badge v-if="plan.activation" variant="outline" class="px-1.5 py-0 font-mono text-[10px]">
                      {{ plan.activation.code }}
                    </Badge>
                    <Badge v-if="plan.agency" variant="secondary" class="px-1.5 py-0 text-[10px]">
                      {{ plan.agency.short_name }}
                    </Badge>
                    <CardTitle class="text-sm font-semibold leading-snug">{{ plan.title }}</CardTitle>
                  </div>
                  <CardDescription class="flex flex-wrap items-center gap-1.5 text-[11px]">
                    <MapPinIcon class="size-3 shrink-0" />
                    <span>{{ plan.location_name ?? 'Non-Fisik' }}</span>
                    <span>· Bobot {{ plan.weight_pct }}%</span>
                    <span>· Tenggat {{ formatDateId(plan.due_date) }}</span>
                  </CardDescription>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                  <StatusBadge :status="plan.verification_status" />
                  <div class="neu-inset-sm flex flex-wrap items-center gap-1 rounded-xl p-1">
                    <Button
                      v-if="auth.can('progul.update')"
                      size="xs"
                      variant="ghost"
                      @click="actionPlanDialogsRef?.openEditPlan(plan)"
                    >
                      <PencilIcon data-icon="inline-start" />
                      <span>Edit</span>
                    </Button>
                    <Button
                      v-if="auth.can('progul.update')"
                      size="xs"
                      variant="outline"
                      @click="actionPlanDialogsRef?.openTagSubActivities(plan)"
                    >
                      <Link2Icon data-icon="inline-start" />
                      <span>Tag Sub Kegiatan</span>
                    </Button>
                    <Button
                      v-if="auth.can('progul.update')"
                      size="xs"
                      variant="outline"
                      @click="actionPlanDialogsRef?.openUpdateProgress(plan)"
                    >
                      <PencilIcon data-icon="inline-start" />
                      <span>Update Progres</span>
                    </Button>
                    <Button
                      v-if="auth.can('evidence.upload')"
                      size="xs"
                      variant="outline"
                      @click="actionPlanDialogsRef?.openUploadEvidence(plan)"
                    >
                      <FileUpIcon data-icon="inline-start" />
                      <span>Unggah Bukti</span>
                    </Button>
                    <Button
                      v-if="auth.can('verification.request_dynamic')"
                      size="xs"
                      variant="secondary"
                      @click="requestDynamicVisit(plan)"
                    >
                      <ShieldAlertIcon data-icon="inline-start" />
                      <span>Minta Verifikasi</span>
                    </Button>
                  </div>
                </div>
              </div>
            </CardHeader>
            <CardContent class="flex flex-col gap-3">
              <div class="grid gap-2.5 lg:grid-cols-12">
                <!-- Left 7 Cols: Dual Progress Bars -->
                <div class="neu-inset flex flex-col justify-center gap-2 rounded-xl p-3 lg:col-span-7">
                  <div class="flex flex-col gap-1">
                    <div class="flex items-center justify-between gap-2">
                      <span class="text-[11px] font-medium text-muted-foreground">Klaim OPD</span>
                      <span class="font-mono text-xs font-semibold text-sky-600 tabular-nums dark:text-sky-400">
                        {{ formatPercent(plan.reported_progress_pct) }}
                      </span>
                    </div>
                    <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
                      <div
                        class="h-full rounded-full bg-sky-500 transition-all duration-500"
                        :style="{ width: `${Math.min(100, plan.reported_progress_pct)}%` }"
                      />
                    </div>
                  </div>

                  <div class="flex flex-col gap-1">
                    <div class="flex items-center justify-between gap-2">
                      <div class="flex items-center gap-1.5">
                        <span class="text-[11px] font-medium text-muted-foreground">Fakta Terverifikasi</span>
                        <Badge
                          v-if="plan.reported_progress_pct - plan.verified_progress_pct > 0"
                          :variant="plan.reported_progress_pct - plan.verified_progress_pct >= 15 ? 'destructive' : 'secondary'"
                          class="px-1.5 py-0 text-[10px]"
                        >
                          Gap {{ formatPercent(Math.max(0, plan.reported_progress_pct - plan.verified_progress_pct)) }}
                        </Badge>
                      </div>
                      <span class="font-mono text-xs font-semibold text-emerald-600 tabular-nums dark:text-emerald-400">
                        {{ formatPercent(plan.verified_progress_pct) }}
                      </span>
                    </div>
                    <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
                      <div
                        class="h-full rounded-full bg-emerald-500 transition-all duration-500"
                        :style="{ width: `${Math.min(100, plan.verified_progress_pct)}%` }"
                      />
                    </div>
                  </div>
                </div>

                <!-- Right 5 Cols: Sub Kegiatan & Sumber Dana -->
                <div class="neu-inset flex flex-col justify-between gap-1.5 rounded-xl p-3 lg:col-span-5">
                  <div class="text-[11px] font-medium text-muted-foreground">Tautan Sub Kegiatan &amp; Sumber Dana</div>
                  <div v-if="plan.sub_activities && plan.sub_activities.length > 0" class="flex flex-col gap-1">
                    <div
                      v-for="sub in plan.sub_activities"
                      :key="sub.id"
                      class="flex flex-wrap items-center gap-1.5 text-xs"
                    >
                      <Badge variant="default" class="px-1.5 py-0 text-[10px]">
                        {{ sub.pivot?.funding_source ?? 'APBD Murni' }}
                      </Badge>
                      <span class="font-mono text-xs font-medium">{{ sub.code }}</span>
                      <span class="text-[11px] text-muted-foreground tabular-nums">({{ sub.financial_pct }}%)</span>
                    </div>
                  </div>
                  <div v-else-if="plan.sub_activity" class="truncate font-mono text-xs font-medium">
                    {{ plan.sub_activity.code }} (Serapan {{ plan.sub_activity.financial_pct }}%)
                  </div>
                  <div v-else class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs text-muted-foreground">Belum ditautkan</span>
                    <Button
                      v-if="auth.can('progul.update')"
                      size="xs"
                      variant="outline"
                      @click="actionPlanDialogsRef?.openTagSubActivities(plan)"
                    >
                      <Link2Icon data-icon="inline-start" />
                      <span>Tautkan</span>
                    </Button>
                  </div>
                </div>
              </div>

              <!-- Evidences (Spatie MediaLibrary + Desk Review) -->
              <div v-if="plan.evidences && plan.evidences.length" class="flex flex-col gap-1.5">
                <div class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                  Dokumentasi / Bukti (Spatie MediaLibrary + Cek Otomatis) · {{ plan.evidences.length }}
                </div>
                <div
                  v-for="ev in plan.evidences"
                  :key="ev.id"
                  class="neu-inset-sm flex flex-wrap items-center justify-between gap-2.5 rounded-xl px-3 py-2 text-xs"
                >
                  <div class="flex items-center gap-2.5">
                    <a
                      v-if="ev.thumb_url || ev.media_url"
                      :href="ev.media_url ?? '#'"
                      target="_blank"
                      rel="noopener noreferrer"
                      class="shrink-0 overflow-hidden rounded-lg border"
                    >
                      <img :src="ev.thumb_url ?? ev.media_url ?? ''" :alt="ev.title" class="size-11 object-cover" />
                    </a>
                    <div class="flex flex-col gap-1">
                      <div class="flex flex-wrap items-center gap-1.5">
                        <Badge variant="outline" class="px-1.5 py-0 text-[10px]">{{ ev.category }}</Badge>
                        <span class="font-medium">{{ ev.title }}</span>
                      </div>
                      <div class="flex flex-wrap gap-1">
                        <Badge
                          v-for="chk in ev.checks ?? []"
                          :key="chk.id"
                          :variant="chk.passed ? 'secondary' : 'destructive'"
                          class="px-1.5 py-0 text-[10px]"
                        >
                          <CheckCircle2Icon v-if="chk.passed" class="size-2.5" />
                          <span>{{ chk.check_type }}: {{ chk.passed ? 'OK' : 'Gagal' }}</span>
                        </Badge>
                      </div>
                    </div>
                  </div>

                  <div class="flex flex-wrap items-center gap-1.5">
                    <StatusBadge :status="ev.verification_status" />
                    <template v-if="auth.can('evidence.review')">
                      <Button size="xs" variant="outline" @click="reviewEvidence(ev, 'valid')">Valid</Button>
                      <Button size="xs" variant="ghost" @click="reviewEvidence(ev, 'needs_clarification')">Klarifikasi</Button>
                      <Button size="xs" variant="destructive" @click="reviewEvidence(ev, 'rejected')">Tolak</Button>
                    </template>
                  </div>
                </div>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <!-- TAB 2: INDIKATOR OUTPUT / OUTCOME / DAMPAK IKM -->
        <TabsContent value="indikator" class="flex flex-col gap-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-xs text-muted-foreground">
              Target tahunan Q1–Q4 dikunci sebagai baseline; revisi APBD-P cukup disetujui Bappeda.
            </p>
            <Button
              v-if="auth.can('progul.update')"
              size="sm"
              @click="indicatorDialogsRef?.openAddIndicator()"
            >
              <PlusIcon data-icon="inline-start" />
              <span>Tambah Indikator</span>
            </Button>
          </div>

          <Card size="sm" class="py-3">
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
              <Table>
                <TableHeader>
                  <TableRow>
                    <TableHead>Level</TableHead>
                    <TableHead>Indikator</TableHead>
                    <TableHead>Target Baseline</TableHead>
                    <TableHead>Capaian &amp; Survei IKM</TableHead>
                    <TableHead>Terverifikasi</TableHead>
                    <TableHead class="text-right">Aksi</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  <TableRow v-for="ind in program.indicators ?? []" :key="ind.id">
                    <TableCell>
                      <Badge variant="outline" class="uppercase">{{ ind.level }}</Badge>
                    </TableCell>
                    <TableCell class="whitespace-normal">
                      <div class="flex flex-col gap-1">
                        <span class="font-medium">{{ ind.name }}</span>
                        <span class="text-xs text-muted-foreground">{{ ind.code }} · Satuan: {{ ind.unit }} · {{ ind.aggregation_method }}</span>
                        <span v-if="ind.operational_definition" class="text-[11px] text-muted-foreground">
                          Def: {{ ind.operational_definition }}
                        </span>
                      </div>
                    </TableCell>
                    <TableCell>
                      <div v-for="t in ind.targets ?? []" :key="t.id" class="text-xs">
                        v{{ t.version }} ({{ t.period }}): <strong>{{ t.target_value }}</strong>
                        <span v-if="t.revision_reason" class="text-muted-foreground"> — {{ t.revision_reason }}</span>
                      </div>
                    </TableCell>
                    <TableCell>
                      <div v-for="a in ind.achievements ?? []" :key="a.id" class="neu-inset-sm flex flex-col gap-1.5 rounded-lg p-2 text-xs">
                        <div>
                          {{ a.period }}: <strong>{{ a.reported_value }}</strong> ({{ formatPercent(a.reported_performance_pct) }})
                        </div>
                        <div v-if="a.survey_metadata" class="text-muted-foreground">
                          {{ a.survey_metadata.survey_name }} · {{ a.survey_metadata.institution }} (n={{ a.survey_metadata.sample_size }})
                        </div>
                        <div v-if="a.evidences?.length" class="flex flex-wrap gap-1">
                          <a
                            v-for="ev in a.evidences"
                            :key="ev.id"
                            :href="ev.media_url ?? '#'"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="underline text-primary"
                          >
                            {{ ev.title }}
                          </a>
                        </div>
                        <div class="flex flex-wrap gap-1 pt-0.5">
                          <Button
                            v-if="auth.can('evidence.upload')"
                            size="xs"
                            variant="outline"
                            @click="indicatorDialogsRef?.openUploadAchievementEvidence(a, ind)"
                          >
                            <FileUpIcon data-icon="inline-start" />
                            <span>Bukti ({{ a.evidences?.length ?? 0 }})</span>
                          </Button>
                          <Button
                            v-if="(a.approval_status === 'draft' || a.approval_status === 'needs_clarification') && auth.can('achievement.submit')"
                            size="xs"
                            variant="secondary"
                            @click="transitionAchievement(a.id, 'submitted')"
                          >
                            Ajukan OPD
                          </Button>
                          <Button
                            v-if="a.approval_status === 'submitted' && auth.can('achievement.approve_opd')"
                            size="xs"
                            variant="secondary"
                            @click="approveAchievementOpd(a.id)"
                          >
                            <FileCheckIcon data-icon="inline-start" />
                            <span>Setujui OPD</span>
                          </Button>
                          <Button
                            v-if="a.approval_status === 'submitted' && auth.can('achievement.approve_opd')"
                            size="xs"
                            variant="ghost"
                            @click="transitionAchievement(a.id, 'draft', 'Dikembalikan Kepala OPD untuk perbaikan')"
                          >
                            Kembalikan
                          </Button>
                          <Button
                            v-if="(a.approval_status === 'approved_opd' || a.approval_status === 'desk_reviewed') && auth.can('evidence.review')"
                            size="xs"
                            variant="outline"
                            @click="transitionAchievement(a.id, 'verified_doc', 'Bukti capaian lolos desk review')"
                          >
                            Lolos Desk
                          </Button>
                          <Button
                            v-if="(a.approval_status === 'approved_opd' || a.approval_status === 'desk_reviewed') && auth.can('evidence.review')"
                            size="xs"
                            variant="destructive"
                            @click="transitionAchievement(a.id, 'needs_clarification', 'Bukti perlu dilengkapi')"
                          >
                            Klarifikasi
                          </Button>
                          <Button
                            v-if="(a.approval_status === 'verified_doc' || a.approval_status === 'desk_reviewed') && auth.can('verification.conduct')"
                            size="xs"
                            variant="default"
                            @click="transitionAchievement(a.id, 'verified_field', 'Hasil uji petik lapangan sesuai fakta')"
                          >
                            Verifikasi Lapangan
                          </Button>
                          <Button
                            v-if="(a.approval_status === 'verified_doc' || a.approval_status === 'desk_reviewed') && auth.can('verification.conduct')"
                            size="xs"
                            variant="destructive"
                            @click="transitionAchievement(a.id, 'mismatch', 'Temuan lapangan tidak sesuai laporan')"
                          >
                            Tidak Sesuai
                          </Button>
                        </div>
                      </div>
                    </TableCell>
                    <TableCell>
                      <div v-for="a in ind.achievements ?? []" :key="a.id" class="flex flex-col gap-1">
                        <span class="text-sm font-semibold">{{ a.verified_value ?? '—' }}</span>
                        <StatusBadge :status="a.approval_status" />
                      </div>
                    </TableCell>
                    <TableCell class="text-right">
                      <div class="flex justify-end gap-1.5">
                        <Button
                          v-if="auth.can('achievement.submit')"
                          size="xs"
                          variant="outline"
                          @click="indicatorDialogsRef?.openRecordAchievement(ind)"
                        >
                          Input Capaian
                        </Button>
                        <Button
                          v-if="auth.can('target.approve_revision')"
                          size="xs"
                          variant="secondary"
                          @click="indicatorDialogsRef?.openReviseTarget(ind)"
                        >
                          Revisi Target
                        </Button>
                      </div>
                    </TableCell>
                  </TableRow>
                </TableBody>
              </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <!-- TAB: PETA BUKTI & KUNJUNGAN -->
        <TabsContent value="peta">
          <ProgulEvidenceMap v-if="activeTab === 'peta'" :program="program" />
        </TabsContent>

        <!-- TAB 3: DASAR HUKUM -->
        <TabsContent value="kebijakan">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Dasar Hukum Terkait</CardTitle>
              <CardDescription class="text-xs">Perwako, SK, dan Juknis yang memayungi pelaksanaan Progul ini</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-2">
              <Alert v-if="!program.policies?.length" variant="destructive">
                <AlertTitle>Peringatan R-POL-01</AlertTitle>
                <AlertDescription>
                  Progul ini belum tertaut dasar hukum aktif. Bappeda &amp; Bagian Hukum perlu segera menautkan Perwako/SK.
                </AlertDescription>
              </Alert>
              <div
                v-for="pol in program.policies ?? []"
                :key="pol.id"
                class="neu-inset-sm flex items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-xs"
              >
                <div class="flex flex-col gap-0.5">
                  <span class="font-medium">{{ pol.number }} — {{ pol.title }}</span>
                  <span class="text-[11px] text-muted-foreground">Berlaku s.d. {{ formatDateId(pol.effective_until) }}</span>
                </div>
                <Badge variant="secondary">{{ pol.status }}</Badge>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <!-- TAB 4: SINYAL PUBLIK & TEMUAN -->
        <TabsContent value="sinyal" class="grid gap-3 lg:grid-cols-2">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Temuan Rule Engine ({{ program.findings?.length ?? 0 }})</CardTitle>
              <CardDescription class="text-xs">Deteksi otomatis anomali &amp; rekomendasi tindak lanjut</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-2">
              <div v-if="!program.findings?.length" class="text-xs text-muted-foreground">
                Tidak ada temuan terbuka pada Progul ini.
              </div>
              <Alert
                v-for="f in program.findings ?? []"
                :key="f.id"
                :variant="f.severity === 'critical' || f.severity === 'high' ? 'destructive' : 'default'"
              >
                <AlertTitle class="flex items-center justify-between gap-2 text-xs font-semibold">
                  <span>{{ f.rule_definition?.code }} · {{ f.title }}</span>
                  <StatusBadge :status="f.severity" kind="severity" />
                </AlertTitle>
                <AlertDescription class="text-xs">
                  Rekomendasi: {{ f.recommendation }}
                </AlertDescription>
              </Alert>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Sinyal Aduan Masyarakat ({{ program.public_issues?.length ?? 0 }})</CardTitle>
              <CardDescription class="text-xs">Laporan 3 kanal (SP4N-LAPOR!, Medsos, Kanal OPD) yang tertag ke Progul ini</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-2">
              <div v-if="!program.public_issues?.length" class="text-xs text-muted-foreground">
                Belum ada aduan masyarakat yang tertag ke Progul ini.
              </div>
              <div
                v-for="iss in program.public_issues ?? []"
                :key="iss.id"
                class="neu-inset-sm flex flex-col gap-1 rounded-xl px-3 py-2 text-xs"
              >
                <div class="flex items-center justify-between gap-2">
                  <Badge variant="outline" class="px-1.5 py-0 text-[10px]">{{ formatIssueSource(iss.source) }}</Badge>
                  <Badge :variant="iss.sentiment === 'negative' ? 'destructive' : 'default'" class="px-1.5 py-0 text-[10px]">
                    {{ iss.sentiment }}
                  </Badge>
                </div>
                <span class="font-medium">{{ iss.title }}</span>
                <span class="text-[11px] text-muted-foreground">{{ iss.description }}</span>
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>

      <ActionPlanDialogs
        ref="actionPlanDialogsRef"
        :program-id="program.id"
        :remaining-weight="remainingWeight"
        :activations="program.activations ?? []"
        :sub-activities="program.available_sub_activities ?? []"
        :agencies="program.all_agencies ?? []"
        :program-agencies="program.agencies ?? []"
        :default-agency-id="program.lead_agency_id"
        @updated="refetch"
      />
      <IndicatorDialogs
        ref="indicatorDialogsRef"
        :program-id="program.id"
        :fiscal-year="program.fiscal_year"
        @updated="refetch"
      />
      <ProgulActivationDialog
        v-model:open="activationOpen"
        :program="program"
        @updated="refetch"
      />

      <!-- Dialog Kelola Multi-OPD Progul -->
      <Dialog v-model:open="progAgenciesOpen">
        <DialogContent class="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Kelola OPD Terlibat — {{ program.code }}</DialogTitle>
            <DialogDescription>Pilih satu atau lebih OPD pelaksana/pendukung untuk Program Unggulan ini.</DialogDescription>
          </DialogHeader>
          <div class="max-h-72 overflow-y-auto rounded-md border p-2">
            <label
              v-for="ag in program.all_agencies ?? []"
              :key="ag.id"
              class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-xs hover:bg-muted/60"
            >
              <input
                v-model="selectedProgAgencyIds"
                type="checkbox"
                :value="ag.id"
                class="size-3.5 accent-primary"
              />
              <span class="font-semibold">{{ ag.short_name }}</span>
              <span class="truncate text-muted-foreground">{{ ag.name }}</span>
            </label>
          </div>
          <DialogFooter>
            <Button :disabled="savingProgAgencies" @click="saveProgAgencies">Simpan OPD Progul</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <!-- Dialog Tambah Aktivasi Multi-OPD -->
      <Dialog v-model:open="addActOpen">
        <DialogContent class="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>Tambah Aktivasi Progul</DialogTitle>
            <DialogDescription>Daftarkan sub-program aktivasi baru beserta multi-OPD pengampunya.</DialogDescription>
          </DialogHeader>
          <form class="flex flex-col gap-4" @submit.prevent="submitNewActivation">
            <FieldGroup>
              <Field>
                <FieldLabel for="act-code">Kode Aktivasi</FieldLabel>
                <Input id="act-code" v-model="actForm.code" required />
              </Field>
              <Field>
                <FieldLabel for="act-name">Nama Aktivasi</FieldLabel>
                <Input id="act-name" v-model="actForm.name" required />
              </Field>
              <Field>
                <FieldLabel>OPD Pengampu / Terlibat (Multi-OPD)</FieldLabel>
                <div class="max-h-44 overflow-y-auto rounded-md border p-2">
                  <label
                    v-for="ag in program.all_agencies ?? []"
                    :key="ag.id"
                    class="flex cursor-pointer items-center gap-2 rounded px-2 py-1 text-xs hover:bg-muted/60"
                  >
                    <input
                      v-model="actForm.agency_ids"
                      type="checkbox"
                      :value="ag.id"
                      class="size-3.5 accent-primary"
                    />
                    <span class="font-semibold">{{ ag.short_name }}</span>
                    <span class="truncate text-muted-foreground">{{ ag.name }}</span>
                  </label>
                </div>
              </Field>
              <Field>
                <FieldLabel for="act-desc">Deskripsi</FieldLabel>
                <Textarea id="act-desc" v-model="actForm.description" rows="2" />
              </Field>
            </FieldGroup>
            <DialogFooter>
              <Button type="submit" :disabled="savingAct">Simpan Aktivasi</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      <!-- Dialog Atur Multi-OPD Aktivasi -->
      <Dialog v-model:open="actAgenciesOpen">
        <DialogContent class="sm:max-w-md">
          <DialogHeader>
            <DialogTitle>Atur Multi-OPD — {{ activeActivation?.code }}</DialogTitle>
            <DialogDescription>{{ activeActivation?.name }}</DialogDescription>
          </DialogHeader>
          <div class="max-h-72 overflow-y-auto rounded-md border p-2">
            <label
              v-for="ag in program.all_agencies ?? []"
              :key="ag.id"
              class="flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 text-xs hover:bg-muted/60"
            >
              <input
                v-model="selectedActAgencyIds"
                type="checkbox"
                :value="ag.id"
                class="size-3.5 accent-primary"
              />
              <span class="font-semibold">{{ ag.short_name }}</span>
              <span class="truncate text-muted-foreground">{{ ag.name }}</span>
            </label>
          </div>
          <DialogFooter>
            <Button :disabled="savingActAgencies" @click="saveActAgencies">Simpan OPD Aktivasi</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </template>
    </div>
  </ExecutiveLayout>
</template>
