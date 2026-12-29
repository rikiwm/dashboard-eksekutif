<script setup lang="ts">
import { computed, onMounted, onUnmounted, reactive, shallowRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  CheckCircle2Icon,
  CheckSquareIcon,
  ClipboardCheckIcon,
  CloudOffIcon,
  CloudUploadIcon,
  ExternalLinkIcon,
  FileSearchIcon,
  HelpCircleIcon,
  LocateFixedIcon,
  RefreshCwIcon,
  SearchIcon,
  ShieldCheckIcon,
  WifiIcon,
  XCircleIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import MotionNumber from '@/components/MotionNumber.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import VerificationTelemetryCockpit from '@/features/verification/components/VerificationTelemetryCockpit.vue';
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
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope, EvidenceItem, FieldVisit, VerificationCycle } from '@/types/domain';

interface OfflineVisitPayload {
  visit_id: string;
  target_label: string;
  result: string;
  verified_value: number;
  checkin_latitude: number;
  checkin_longitude: number;
  notes: string;
  queued_at: string;
}

const OFFLINE_STORAGE_KEY = 'ewk_offline_visits';

const TARGET_TYPE_LABELS: Record<string, string> = {
  action_plan: 'Renaksi Progul',
  public_service: 'Layanan Publik',
  sub_activity: 'Sub Kegiatan OPD',
  indicator_achievement: 'Capaian Indikator',
};

const SELECTION_REASON_LABELS: Record<string, string> = {
  risk: 'Risiko Tinggi',
  random: 'Sampel Acak',
  executive_request: 'Arahan Pimpinan',
};

const auth = useAuthStore();
const activeTab = shallowRef<'visits' | 'evidences'>('visits');
const activeVisit = shallowRef<FieldVisit | null>(null);
const visitDialogOpen = shallowRef(false);
const saving = shallowRef(false);
const locating = shallowRef(false);
const syncing = shallowRef(false);
const refreshing = shallowRef(false);
const isOnline = shallowRef(typeof navigator !== 'undefined' ? navigator.onLine : true);
const visitSearch = shallowRef('');
const visitModeFilter = shallowRef<'all' | 'quarterly' | 'dynamic'>('all');
const visitResultFilter = shallowRef<string>('all');
const evidenceStatusFilter = shallowRef<string>('all');
const reviewDialogOpen = shallowRef(false);
const activeEvidence = shallowRef<EvidenceItem | null>(null);
const reviewNote = shallowRef('');
const reviewing = shallowRef(false);
const offlineQueue = shallowRef<OfflineVisitPayload[]>(loadOfflineQueue());
const visitPhotoFile = shallowRef<File | null>(null);

const visitForm = reactive({
  result: 'sesuai',
  verified_value: 100,
  checkin_latitude: '-0.9244',
  checkin_longitude: '100.3622',
  notes: '',
});

function loadOfflineQueue(): OfflineVisitPayload[] {
  try {
    const raw = localStorage.getItem(OFFLINE_STORAGE_KEY);
    if (!raw) return [];
    const parsed = JSON.parse(raw) as unknown;
    return Array.isArray(parsed) ? (parsed as OfflineVisitPayload[]) : [];
  } catch {
    return [];
  }
}

function persistOfflineQueue(items: OfflineVisitPayload[]): void {
  offlineQueue.value = items;
  localStorage.setItem(OFFLINE_STORAGE_KEY, JSON.stringify(items));
}

function handleOnlineChange(): void {
  isOnline.value = navigator.onLine;
}

onMounted(() => {
  window.addEventListener('online', handleOnlineChange);
  window.addEventListener('offline', handleOnlineChange);
});

onUnmounted(() => {
  window.removeEventListener('online', handleOnlineChange);
  window.removeEventListener('offline', handleOnlineChange);
});

const { data: cycles, refetch: refetchCycles } = useQuery({
  queryKey: ['verification-cycles'],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<VerificationCycle[]>>('/verification/cycles');
    return data.data;
  },
});

const { data: visits, refetch: refetchVisits } = useQuery({
  queryKey: ['verification-visits'],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<FieldVisit[]>>('/verification/visits');
    return data.data;
  },
});

const { data: evidences, refetch: refetchEvidences } = useQuery({
  queryKey: ['verification-evidences', evidenceStatusFilter],
  queryFn: async () => {
    const params = evidenceStatusFilter.value !== 'all'
      ? { verification_status: evidenceStatusFilter.value }
      : undefined;
    const { data } = await api.get<ApiEnvelope<EvidenceItem[]>>('/verification/evidences', { params });
    return data.data;
  },
});

const kpiStats = computed(() => {
  const visitList = visits.value ?? [];
  const totalVisits = visitList.length;
  const sesuaiCount = visitList.filter((v) => v.result === 'sesuai').length;
  const sebagianCount = visitList.filter((v) => v.result === 'sebagian').length;
  const tidakSesuaiCount = visitList.filter((v) => v.result === 'tidak_sesuai').length;
  const pendingVisitCount = visitList.filter((v) => v.result === 'pending').length;
  const completedVisits = totalVisits - pendingVisitCount;
  const completionPct = totalVisits > 0 ? (completedVisits / totalVisits) * 100 : 0;
  const conformityPct = completedVisits > 0 ? (sesuaiCount / completedVisits) * 100 : 0;

  const evList = evidences.value ?? [];
  const totalEvidences = evList.length;
  const validEvidences = evList.filter((e) => e.verification_status === 'valid').length;
  const pendingEvidences = evList.filter(
    (e) => e.verification_status === 'pending' || e.verification_status === 'needs_clarification',
  ).length;
  const validEvidencePct = totalEvidences > 0 ? (validEvidences / totalEvidences) * 100 : 0;

  return {
    totalVisits,
    completedVisits,
    completionPct,
    sesuaiCount,
    sebagianCount,
    tidakSesuaiCount,
    conformityPct,
    totalEvidences,
    validEvidences,
    pendingEvidences,
    validEvidencePct,
  };
});

const filteredVisits = computed(() => {
  const query = visitSearch.value.trim().toLowerCase();
  return (visits.value ?? []).filter((v) => {
    if (visitModeFilter.value === 'dynamic' && v.visit_mode !== 'dynamic') return false;
    if (visitModeFilter.value === 'quarterly' && v.visit_mode === 'dynamic') return false;
    if (visitResultFilter.value !== 'all' && v.result !== visitResultFilter.value) return false;

    if (!query) return true;
    const label = (v.target?.title ?? v.target?.name ?? v.target_id).toLowerCase();
    const notes = (v.notes ?? '').toLowerCase();
    const typeLabel = (TARGET_TYPE_LABELS[v.target_type] ?? v.target_type).toLowerCase();
    return label.includes(query) || notes.includes(query) || typeLabel.includes(query);
  });
});

function formatTargetType(type: string): string {
  return TARGET_TYPE_LABELS[type] ?? type;
}

function formatSelectionReason(reason: string): string {
  return SELECTION_REASON_LABELS[reason] ?? reason;
}

async function refreshAll(): Promise<void> {
  refreshing.value = true;
  try {
    await Promise.all([refetchCycles(), refetchVisits(), refetchEvidences()]);
    toast.success('Data verifikasi & desk review diperbarui.');
  } finally {
    refreshing.value = false;
  }
}

async function generateSampling(cycle: VerificationCycle): Promise<void> {
  try {
    const { data } = await api.post<ApiEnvelope<{ generated_count: number }>>(`/verification/cycles/${cycle.id}/sample`);
    toast.success(`Berhasil menyusun ${data.data.generated_count} sampel kunjungan (70% risiko / 30% acak) untuk Progul, Sub Kegiatan OPD & Layanan.`);
    await Promise.all([refetchCycles(), refetchVisits()]);
  } catch {
    toast.error('Gagal menyusun sampel kunjungan.');
  }
}

function openCompleteDialog(visit: FieldVisit): void {
  activeVisit.value = visit;
  visitForm.result = visit.result === 'pending' ? 'sesuai' : visit.result;
  visitForm.verified_value = visit.verified_value ?? 85;
  visitForm.notes = visit.notes ?? '';
  visitPhotoFile.value = null;
  visitDialogOpen.value = true;
}

function handleVisitPhotoChange(event: Event): void {
  const input = event.target as HTMLInputElement;
  visitPhotoFile.value = input.files?.[0] ?? null;
}

function captureDeviceGps(): void {
  if (!('geolocation' in navigator)) {
    toast.error('Perangkat atau browser tidak mendukung Geolocation.');
    return;
  }
  locating.value = true;
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      visitForm.checkin_latitude = pos.coords.latitude.toFixed(6);
      visitForm.checkin_longitude = pos.coords.longitude.toFixed(6);
      locating.value = false;
      toast.success(`Koordinat GPS terkunci (${visitForm.checkin_latitude}, ${visitForm.checkin_longitude}).`);
    },
    () => {
      locating.value = false;
      toast.error('Izin lokasi ditolak atau sinyal GPS tidak tersedia.');
    },
    { enableHighAccuracy: true, timeout: 10000 },
  );
}

async function submitVisitResult(): Promise<void> {
  if (!activeVisit.value) return;
  const payload: OfflineVisitPayload = {
    visit_id: activeVisit.value.id,
    target_label: activeVisit.value.target?.title ?? activeVisit.value.target?.name ?? activeVisit.value.target_id,
    result: visitForm.result,
    verified_value: visitForm.verified_value,
    checkin_latitude: Number(visitForm.checkin_latitude),
    checkin_longitude: Number(visitForm.checkin_longitude),
    notes: visitForm.notes,
    queued_at: new Date().toISOString(),
  };

  if (!isOnline.value) {
    persistOfflineQueue([...offlineQueue.value, payload]);
    visitDialogOpen.value = false;
    toast.info('Perangkat offline — hasil kunjungan disimpan di antrean lokal dan siap disinkronkan saat online.');
    return;
  }

  saving.value = true;
  try {
    await api.post(`/verification/visits/${activeVisit.value.id}/complete`, {
      result: payload.result,
      verified_value: payload.verified_value,
      checkin_latitude: payload.checkin_latitude,
      checkin_longitude: payload.checkin_longitude,
      notes: payload.notes,
    });
    if (visitPhotoFile.value) {
      const fd = new FormData();
      fd.append('evidenceable_type', 'field_visit');
      fd.append('evidenceable_id', activeVisit.value.id);
      fd.append('category', 'progress');
      fd.append('title', `Foto Lapangan — ${payload.target_label}`);
      fd.append('latitude', String(payload.checkin_latitude));
      fd.append('longitude', String(payload.checkin_longitude));
      fd.append('file', visitPhotoFile.value);
      await api.post('/evidences', fd, { headers: { 'Content-Type': 'multipart/form-data' } });
    }
    toast.success('Hasil verifikasi Tim Khusus disimpan dan angka terverifikasi diperbarui.');
    visitDialogOpen.value = false;
    visitPhotoFile.value = null;
    await Promise.all([refetchVisits(), refetchEvidences()]);
  } catch {
    persistOfflineQueue([...offlineQueue.value, payload]);
    visitDialogOpen.value = false;
    toast.warning('Koneksi bermasalah — hasil disimpan ke antrean offline lokal.');
  } finally {
    saving.value = false;
  }
}

async function syncOfflineQueue(): Promise<void> {
  if (offlineQueue.value.length === 0) return;
  syncing.value = true;
  const remaining: OfflineVisitPayload[] = [];
  let syncedCount = 0;

  for (const item of offlineQueue.value) {
    try {
      await api.post(`/verification/visits/${item.visit_id}/complete`, {
        result: item.result,
        verified_value: item.verified_value,
        checkin_latitude: item.checkin_latitude,
        checkin_longitude: item.checkin_longitude,
        notes: item.notes,
      });
      syncedCount += 1;
    } catch {
      remaining.push(item);
    }
  }

  persistOfflineQueue(remaining);
  syncing.value = false;
  if (syncedCount > 0) {
    toast.success(`${syncedCount} laporan kunjungan offline berhasil disinkronkan.`);
    await refetchVisits();
  }
  if (remaining.length > 0) {
    toast.error(`${remaining.length} laporan gagal disinkronkan dan tetap di antrean.`);
  }
}

function openReviewDialog(evidence: EvidenceItem): void {
  activeEvidence.value = evidence;
  reviewNote.value = evidence.review_note ?? '';
  reviewDialogOpen.value = true;
}

async function submitEvidenceReview(status: 'valid' | 'needs_clarification' | 'rejected'): Promise<void> {
  if (!activeEvidence.value) return;
  reviewing.value = true;
  try {
    await api.patch(`/evidences/${activeEvidence.value.id}/review`, {
      verification_status: status,
      review_note: reviewNote.value || undefined,
    });
    toast.success(`Eviden ditandai "${status}".`);
    reviewDialogOpen.value = false;
    await refetchEvidences();
  } catch {
    toast.error('Gagal menyimpan hasil desk review eviden.');
  } finally {
    reviewing.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <!-- Header -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Verifikasi Lapangan — Tim Khusus</h1>
          <p class="text-xs text-muted-foreground">
            Siklus triwulanan (70% risiko tinggi + 30% acak), desk review eviden, GPS check-in, dan antrean offline PWA
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <span
            class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium"
            :class="isOnline ? 'text-emerald-700 dark:text-emerald-300' : 'text-destructive'"
          >
            <WifiIcon v-if="isOnline" class="size-3" />
            <CloudOffIcon v-else class="size-3" />
            <span>{{ isOnline ? 'Online · Siap Sinkron' : 'Offline Mode' }}</span>
          </span>
          <Button
            v-if="offlineQueue.length > 0"
            size="sm"
            variant="secondary"
            class="rounded-xl"
            :disabled="syncing || !isOnline"
            @click="syncOfflineQueue"
          >
            <CloudUploadIcon data-icon="inline-start" />
            <span>Sinkronkan {{ offlineQueue.length }} Antrean</span>
          </Button>
          <Button
            size="sm"
            variant="outline"
            class="rounded-xl"
            :disabled="refreshing"
            @click="refreshAll"
          >
            <RefreshCwIcon data-icon="inline-start" :class="{ 'animate-spin': refreshing }" />
            <span>Muat Ulang</span>
          </Button>
        </div>
      </div>

      <!-- 4 Compact Neumorphic KPI Cards -->
      <div class="grid gap-2.5 md:grid-cols-2 lg:grid-cols-4">
        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Kunjungan Uji Petik</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-foreground">
              <ClipboardCheckIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline gap-1.5 font-mono text-lg font-bold tabular-nums">
            <MotionNumber :value="kpiStats.completedVisits" />
            <span class="text-xs font-normal text-muted-foreground">/ {{ kpiStats.totalVisits }} sampel</span>
          </div>
          <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-emerald-500 transition-all duration-700 ease-out"
              :style="{ width: `${Math.min(100, kpiStats.completionPct)}%` }"
            />
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            {{ Math.round(kpiStats.completionPct) }}% target lapangan selesai diperiksa
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Kesesuaian Fakta</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-emerald-600 dark:text-emerald-400">
              <ShieldCheckIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="kpiStats.conformityPct" :decimals="1" suffix="%" />
            </span>
            <div class="flex flex-wrap gap-1">
              <Badge variant="secondary" class="neu-inset-sm border-0 px-1.5 py-0 text-[10px] text-emerald-700 dark:text-emerald-300">
                Sesuai: {{ kpiStats.sesuaiCount }}
              </Badge>
              <Badge variant="destructive" class="px-1.5 py-0 text-[10px]">
                TS: {{ kpiStats.tidakSesuaiCount }}
              </Badge>
            </div>
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            Sebagian: {{ kpiStats.sebagianCount }} kunjungan perlu klarifikasi
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Desk Review Eviden</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-foreground">
              <FileSearchIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline gap-1.5 font-mono text-lg font-bold tabular-nums">
            <MotionNumber :value="kpiStats.pendingEvidences" />
            <span class="text-xs font-normal text-muted-foreground">antrean reviu</span>
          </div>
          <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-cyan-500 transition-all duration-700 ease-out"
              :style="{ width: `${Math.min(100, kpiStats.validEvidencePct)}%` }"
            />
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            {{ kpiStats.validEvidences }} dari {{ kpiStats.totalEvidences }} eviden lolos validasi
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Antrean Offline PWA</span>
            <div
              class="neu-inset-sm flex size-7 items-center justify-center rounded-lg"
              :class="offlineQueue.length > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'"
            >
              <CloudUploadIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="offlineQueue.length" />
              <span class="text-xs font-normal text-muted-foreground"> tertunda</span>
            </span>
            <Badge variant="outline" class="neu-inset-sm border-0 px-1.5 py-0 text-[10px]">
              {{ (cycles ?? []).length }} Siklus
            </Badge>
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            Penyimpanan lokal aman saat sinyal lapangan terputus
          </p>
        </div>
      </div>

      <!-- Verification Telemetry Cockpit -->
      <VerificationTelemetryCockpit
        :cycles="cycles ?? []"
        :visits="visits ?? []"
        :evidences="evidences ?? []"
        :can-sample="auth.can('verification.sample')"
        @generate-sampling="generateSampling"
      />

      <!-- Tabs: Kunjungan & Desk Review -->
      <Tabs v-model="activeTab" class="flex min-w-0 flex-col gap-3">
        <TabsList class="w-fit">
          <TabsTrigger value="visits">Kunjungan &amp; Uji Petik ({{ (visits ?? []).length }})</TabsTrigger>
          <TabsTrigger value="evidences">
            Antrean Desk Review Eviden ({{ kpiStats.pendingEvidences }})
          </TabsTrigger>
        </TabsList>

        <TabsContent value="visits" class="min-w-0">
          <Card size="sm" class="gap-3 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle class="text-base">Daftar Kunjungan &amp; Uji Petik Lapangan</CardTitle>
                <CardDescription class="text-xs">
                  Hasil verifikasi Tim Khusus langsung mengoreksi angka terverifikasi dan tidak dapat diubah OPD
                </CardDescription>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-48">
                  <SearchIcon class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                  <Input
                    v-model="visitSearch"
                    placeholder="Cari target atau catatan..."
                    class="h-7 pl-8 text-xs"
                  />
                </div>
                <div class="neu-inset-sm flex items-center gap-1 rounded-xl p-0.5">
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="visitModeFilter === 'all' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
                    @click="visitModeFilter = 'all'"
                  >
                    Semua
                  </button>
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="visitModeFilter === 'quarterly' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
                    @click="visitModeFilter = 'quarterly'"
                  >
                    Triwulan
                  </button>
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="visitModeFilter === 'dynamic' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
                    @click="visitModeFilter = 'dynamic'"
                  >
                    Dinamis
                  </button>
                </div>
                <Select v-model="visitResultFilter">
                  <SelectTrigger class="h-7 w-36 text-xs">
                    <SelectValue placeholder="Filter Hasil" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="all">Semua Hasil</SelectItem>
                      <SelectItem value="pending">Pending</SelectItem>
                      <SelectItem value="sesuai">Sesuai</SelectItem>
                      <SelectItem value="sebagian">Sebagian</SelectItem>
                      <SelectItem value="tidak_sesuai">Tidak Sesuai</SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </div>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow class="border-border/40 hover:bg-transparent">
                      <TableHead class="w-32">Mode &amp; Objek</TableHead>
                      <TableHead>Target Verifikasi</TableHead>
                      <TableHead class="w-40">Alasan Pilih</TableHead>
                      <TableHead class="w-24 text-right">Nilai</TableHead>
                      <TableHead class="w-28">Hasil</TableHead>
                      <TableHead class="w-28 text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-if="filteredVisits.length === 0">
                      <TableCell colspan="6" class="py-8 text-center text-xs text-muted-foreground">
                        Tidak ada kunjungan uji petik yang sesuai dengan filter saat ini.
                      </TableCell>
                    </TableRow>
                    <TableRow
                      v-for="v in filteredVisits"
                      :key="v.id"
                      class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                    >
                      <TableCell>
                        <div class="flex flex-col items-start gap-0.5">
                          <Badge :variant="v.visit_mode === 'dynamic' ? 'destructive' : 'outline'" class="px-1.5 py-0 text-[10px]">
                            {{ v.visit_mode === 'dynamic' ? 'Dinamis' : 'Triwulan' }}
                          </Badge>
                          <span class="text-[11px] text-muted-foreground">{{ formatTargetType(v.target_type) }}</span>
                        </div>
                      </TableCell>
                      <TableCell class="whitespace-normal">
                        <div class="flex flex-col gap-0.5">
                          <span class="text-xs font-semibold">{{ v.target?.title ?? v.target?.name ?? v.target_id }}</span>
                          <span v-if="v.notes" class="text-[11px] text-muted-foreground">{{ v.notes }}</span>
                        </div>
                      </TableCell>
                      <TableCell>
                        <Badge variant="secondary" class="neu-surface-sm border-0 px-1.5 py-0 font-mono text-[10px]">
                          {{ formatSelectionReason(v.selection_reason) }} · {{ v.risk_score }}
                        </Badge>
                      </TableCell>
                      <TableCell class="text-right font-mono text-xs font-semibold tabular-nums">{{ v.verified_value ?? '—' }}</TableCell>
                      <TableCell>
                        <StatusBadge :status="v.result" />
                      </TableCell>
                      <TableCell class="text-right">
                        <Button
                          v-if="auth.can('verification.conduct')"
                          size="xs"
                          variant="outline"
                          class="rounded-lg"
                          @click="openCompleteDialog(v)"
                        >
                          <CheckSquareIcon data-icon="inline-start" />
                          <span>Input Hasil</span>
                        </Button>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="evidences" class="min-w-0">
          <Card size="sm" class="gap-3 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle class="text-base">Antrean Desk Review Eviden (Spatie MediaLibrary)</CardTitle>
                <CardDescription class="text-xs">Pemeriksaan geotag, timestamp, dan duplikasi SHA-256 sebelum uji petik lapangan</CardDescription>
              </div>
              <Select v-model="evidenceStatusFilter">
                <SelectTrigger class="h-7 w-44 text-xs">
                  <SelectValue placeholder="Filter Status" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="all">Semua Status</SelectItem>
                    <SelectItem value="pending">Pending</SelectItem>
                    <SelectItem value="needs_clarification">Perlu Klarifikasi</SelectItem>
                    <SelectItem value="valid">Valid</SelectItem>
                    <SelectItem value="rejected">Ditolak</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow class="border-border/40 hover:bg-transparent">
                      <TableHead class="w-24">Pratinjau</TableHead>
                      <TableHead>Judul &amp; Pengunggah</TableHead>
                      <TableHead>Validasi Otomatis (EXIF / Geotag / Hash)</TableHead>
                      <TableHead class="w-28">Status</TableHead>
                      <TableHead class="w-24 text-right">Reviu</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-if="(evidences ?? []).length === 0">
                      <TableCell colspan="5" class="py-8 text-center text-xs text-muted-foreground">
                        Tidak ada eviden pada filter status ini.
                      </TableCell>
                    </TableRow>
                    <TableRow
                      v-for="ev in evidences ?? []"
                      :key="ev.id"
                      class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                    >
                      <TableCell>
                        <a
                          v-if="ev.media_url"
                          :href="ev.media_url"
                          target="_blank"
                          rel="noopener noreferrer"
                          class="inline-flex items-center gap-1 text-xs text-primary underline"
                        >
                          <div v-if="ev.thumb_url" class="neu-surface-sm overflow-hidden rounded-lg p-0.5">
                            <img
                              :src="ev.thumb_url"
                              :alt="ev.title"
                              class="h-10 w-14 rounded-md object-cover"
                            />
                          </div>
                          <ExternalLinkIcon v-else class="size-4" />
                        </a>
                        <span v-else class="text-[11px] text-muted-foreground">Tautan/Non-media</span>
                      </TableCell>
                      <TableCell class="whitespace-normal">
                        <div class="flex flex-col gap-0.5">
                          <span class="text-xs font-semibold">{{ ev.title }}</span>
                          <span class="text-[11px] text-muted-foreground">
                            {{ ev.category }} · {{ ev.uploader?.name ?? 'Operator' }}
                          </span>
                          <span v-if="ev.review_note" class="text-[11px] text-amber-600 dark:text-amber-400">{{ ev.review_note }}</span>
                        </div>
                      </TableCell>
                      <TableCell>
                        <div class="flex flex-wrap gap-1">
                          <Badge
                            v-for="chk in ev.checks ?? []"
                            :key="chk.id"
                            :variant="chk.passed ? 'outline' : 'destructive'"
                            class="px-1.5 py-0 text-[10px]"
                          >
                            {{ chk.check_type }}: {{ chk.passed ? 'OK' : 'Gagal' }}
                          </Badge>
                        </div>
                      </TableCell>
                      <TableCell>
                        <StatusBadge :status="ev.verification_status" />
                      </TableCell>
                      <TableCell class="text-right">
                        <Button
                          v-if="auth.can('verification.conduct')"
                          size="xs"
                          variant="outline"
                          class="rounded-lg"
                          @click="openReviewDialog(ev)"
                        >
                          <FileSearchIcon data-icon="inline-start" />
                          <span>Reviu</span>
                        </Button>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>

    <Dialog v-model:open="visitDialogOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Catat Hasil Kunjungan Tim Khusus</DialogTitle>
          <DialogDescription>Check-in geofence lokasi dan penetapan progres/capaian/SLA riil di lapangan.</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-4" @submit.prevent="submitVisitResult">
          <FieldGroup>
            <Field>
              <FieldLabel for="v-result">Hasil Verifikasi</FieldLabel>
              <Select v-model="visitForm.result">
                <SelectTrigger id="v-result">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="sesuai">Sesuai Fakta Lapangan</SelectItem>
                    <SelectItem value="sebagian">Sesuai Sebagian (Perlu Klarifikasi)</SelectItem>
                    <SelectItem value="tidak_sesuai">Tidak Sesuai Fakta</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="v-val">Nilai Terverifikasi (Progres % / Capaian / Menit SLA)</FieldLabel>
              <Input id="v-val" v-model.number="visitForm.verified_value" type="number" step="0.1" required />
            </Field>
            <div class="flex items-center justify-between">
              <span class="text-xs font-medium text-muted-foreground">Koordinat Check-in Lapangan</span>
              <Button type="button" size="sm" variant="secondary" :disabled="locating" @click="captureDeviceGps">
                <LocateFixedIcon data-icon="inline-start" />
                <span>{{ locating ? 'Mengunci GPS...' : 'Ambil GPS Perangkat' }}</span>
              </Button>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <Field>
                <FieldLabel for="v-lat">Check-in Latitude</FieldLabel>
                <Input id="v-lat" v-model="visitForm.checkin_latitude" />
              </Field>
              <Field>
                <FieldLabel for="v-lng">Check-in Longitude</FieldLabel>
                <Input id="v-lng" v-model="visitForm.checkin_longitude" />
              </Field>
            </div>
            <Field>
              <FieldLabel for="v-photo">Foto Eviden Lapangan (Kamera Perangkat / Galeri)</FieldLabel>
              <Input
                id="v-photo"
                type="file"
                accept="image/*"
                capture="environment"
                @change="handleVisitPhotoChange"
              />
            </Field>
            <Field>
              <FieldLabel for="v-notes">Berita Acara / Catatan Lapangan</FieldLabel>
              <Textarea id="v-notes" v-model="visitForm.notes" rows="3" />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit" :disabled="saving">
              {{ isOnline ? 'Tetapkan Hasil Verifikasi' : 'Simpan ke Antrean Offline' }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <Dialog v-model:open="reviewDialogOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Desk Review Eviden</DialogTitle>
          <DialogDescription>{{ activeEvidence?.title }}</DialogDescription>
        </DialogHeader>
        <div class="flex flex-col gap-4">
          <div v-if="activeEvidence" class="neu-inset flex items-center gap-3 rounded-xl p-3 text-xs">
            <img
              v-if="activeEvidence.thumb_url"
              :src="activeEvidence.thumb_url"
              :alt="activeEvidence.title"
              class="size-14 shrink-0 rounded-lg object-cover"
            />
            <div class="flex min-w-0 flex-1 flex-col gap-1">
              <span class="truncate font-semibold text-foreground">{{ activeEvidence.title }}</span>
              <span class="text-muted-foreground">
                Kategori: {{ activeEvidence.category }} · Pengunggah: {{ activeEvidence.uploader?.name ?? 'Operator' }}
              </span>
              <div class="flex flex-wrap gap-1 pt-0.5">
                <Badge
                  v-for="chk in activeEvidence.checks ?? []"
                  :key="chk.id"
                  :variant="chk.passed ? 'outline' : 'destructive'"
                  class="text-[10px]"
                >
                  {{ chk.check_type }}: {{ chk.passed ? 'OK' : 'Gagal' }}
                </Badge>
              </div>
            </div>
          </div>

          <Field>
            <FieldLabel for="r-note">Catatan Pemeriksa</FieldLabel>
            <Textarea id="r-note" v-model="reviewNote" rows="3" placeholder="Catatan kesesuaian geotag/foto/dokumen..." />
          </Field>
          <div class="flex flex-wrap justify-end gap-2">
            <Button
              variant="destructive"
              :disabled="reviewing"
              @click="submitEvidenceReview('rejected')"
            >
              <XCircleIcon data-icon="inline-start" />
              <span>Tolak</span>
            </Button>
            <Button
              variant="outline"
              :disabled="reviewing"
              @click="submitEvidenceReview('needs_clarification')"
            >
              <HelpCircleIcon data-icon="inline-start" />
              <span>Perlu Klarifikasi</span>
            </Button>
            <Button
              :disabled="reviewing"
              @click="submitEvidenceReview('valid')"
            >
              <CheckCircle2Icon data-icon="inline-start" />
              <span>Valid</span>
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  </ExecutiveLayout>
</template>
