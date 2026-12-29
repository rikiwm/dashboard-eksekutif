<script setup lang="ts">
import { computed, reactive, shallowRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { LayoutGridIcon, ListIcon, PlayCircleIcon, PlusIcon, SearchIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
  DialogTrigger,
} from '@/components/ui/dialog';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import ProgulKpiStrip from '@/features/progul/components/ProgulKpiStrip.vue';
import ProgulTelemetryBoard from '@/features/progul/components/ProgulTelemetryBoard.vue';
import { api } from '@/lib/api';
import { formatCurrencyIdr, formatPercent } from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { AgencySummary, ApiEnvelope, FlagshipProgram, PolicyDocument } from '@/types/domain';

const auth = useAuthStore();
const dialogOpen = shallowRef(false);
const saving = shallowRef(false);
const searchQuery = shallowRef('');
const selectedAgencyId = shallowRef('all');
const statusFilter = shallowRef('all');
const viewMode = shallowRef<'table' | 'grid'>('grid');

const form = reactive({
  code: '',
  fiscal_year: 2026,
  name: '',
  description: '',
  lead_agency_id: '',
  agency_ids: [] as string[],
  budget_ceiling: 0,
  policy_id: 'none',
  is_public_published: true,
});

const { data: programs, isPending, refetch } = useQuery({
  queryKey: ['progul-list', 2026],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<FlagshipProgram[]>>('/progul', { params: { fiscal_year: 2026 } });
    return data.data;
  },
});

const { data: agencies } = useQuery({
  queryKey: ['agencies-basic'],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<AgencySummary[]>>('/organization');
    return data.data;
  },
});

const { data: policies } = useQuery({
  queryKey: ['policies-basic'],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<PolicyDocument[]>>('/policies');
    return data.data;
  },
});

const filteredPrograms = computed(() => {
  const list = programs.value ?? [];
  const q = searchQuery.value.trim().toLowerCase();
  return list.filter((p) => {
    if (selectedAgencyId.value !== 'all') {
      const matchesLead = p.lead_agency_id === selectedAgencyId.value;
      const matchesSupporting = (p.agencies ?? []).some((ag) => ag.id === selectedAgencyId.value);
      if (!matchesLead && !matchesSupporting) return false;
    }
    if (statusFilter.value === 'verified' && !['verified_field', 'verified_doc'].includes(p.verification_status)) return false;
    if (statusFilter.value === 'attention' && !['mismatch', 'needs_clarification'].includes(p.verification_status)) return false;
    if (q) {
      const agencyText = (p.agencies ?? []).map((a) => `${a.short_name} ${a.name}`).join(' ');
      const hay = `${p.code} ${p.name} ${p.lead_agency?.name ?? ''} ${agencyText}`.toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });
});

function ragBadgeVariant(rag?: 'green' | 'amber' | 'red'): 'default' | 'secondary' | 'destructive' {
  if (rag === 'red') return 'destructive';
  if (rag === 'amber') return 'secondary';
  return 'default';
}

function ragLabel(rag?: 'green' | 'amber' | 'red'): string {
  if (rag === 'red') return 'Merah (Kritis)';
  if (rag === 'amber') return 'Kuning (Atensi)';
  return 'Hijau (Aman)';
}

const MINI_RING_CIRC = 2 * Math.PI * 18;
function miniRingOffset(score: number): number {
  const clamped = Math.max(0, Math.min(100, score));
  return MINI_RING_CIRC - (clamped / 100) * MINI_RING_CIRC;
}

function miniRingStroke(score: number): string {
  if (score >= 80) return '#10b981';
  if (score >= 60) return '#f59e0b';
  return '#ef4444';
}

async function createProgram(): Promise<void> {
  saving.value = true;
  try {
    await api.post('/progul', {
      code: form.code,
      fiscal_year: form.fiscal_year,
      name: form.name,
      description: form.description,
      lead_agency_id: form.lead_agency_id,
      agency_ids: form.agency_ids,
      budget_ceiling: form.budget_ceiling,
      policy_ids: form.policy_id !== 'none' ? [form.policy_id] : [],
      is_public_published: form.is_public_published,
    });
    toast.success('Program Unggulan baru berhasil didaftarkan (Draft).');
    dialogOpen.value = false;
    form.code = '';
    form.name = '';
    form.description = '';
    form.agency_ids = [];
    form.budget_ceiling = 0;
    form.policy_id = 'none';
    await refetch();
  } catch {
    toast.error('Gagal menyimpan Program Unggulan. Pastikan kode unik dan semua field wajib terisi.');
  } finally {
    saving.value = false;
  }
}

async function activateProgram(program: FlagshipProgram): Promise<void> {
  try {
    await api.post(`/progul/${program.id}/activation`, {
      status: 'active',
      note: 'Diaktivasi melalui panel Monitoring Progul.',
    });
    toast.success(`${program.name} resmi diaktivasi dan baseline target dikunci.`);
    await refetch();
  } catch {
    toast.error('Gagal mengaktivasi Progul (periksa izin progul.activate).');
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Monitoring Progul (Program Unggulan)</h1>
          <p class="text-xs text-muted-foreground">
            Siklus tahunan (Q1–Q4): Nama Progul → Aktivasi → Renaksi → Bukti → Output → Outcome → Dampak Publik (IKM)
          </p>
        </div>

        <Dialog v-if="auth.can('progul.create')" v-model:open="dialogOpen">
          <DialogTrigger as-child>
            <Button size="sm" class="rounded-xl shadow-md">
              <PlusIcon data-icon="inline-start" />
              <span>Tambah Progul</span>
            </Button>
          </DialogTrigger>
        <DialogContent class="sm:max-w-lg">
          <DialogHeader>
            <DialogTitle>Daftarkan Program Unggulan Baru</DialogTitle>
            <DialogDescription>Program dibuat dalam status Draft sebelum diaktivasi oleh otoritas berwenang.</DialogDescription>
          </DialogHeader>
          <form class="flex flex-col gap-4" @submit.prevent="createProgram">
            <FieldGroup>
              <Field>
                <FieldLabel for="prog-code">Kode Progul</FieldLabel>
                <Input id="prog-code" v-model="form.code" placeholder="PROGUL-2026-05" required />
              </Field>
              <Field>
                <FieldLabel for="prog-name">Nama Program Unggulan</FieldLabel>
                <Input id="prog-name" v-model="form.name" placeholder="Revitalisasi Pasar Tradisional" required />
              </Field>
              <Field>
                <FieldLabel for="prog-agency">OPD Pengampu Utama (Lead)</FieldLabel>
                <Select v-model="form.lead_agency_id">
                  <SelectTrigger id="prog-agency">
                    <SelectValue placeholder="Pilih OPD Pengampu" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem v-for="ag in agencies ?? []" :key="ag.id" :value="ag.id">
                        {{ ag.name }}
                      </SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
              <Field>
                <FieldLabel>OPD Pendukung / Terlibat (Multi-OPD)</FieldLabel>
                <div class="max-h-32 overflow-y-auto rounded-md border p-2">
                  <label
                    v-for="ag in agencies ?? []"
                    :key="ag.id"
                    class="flex cursor-pointer items-center gap-2 rounded px-1.5 py-1 text-xs hover:bg-muted/60"
                  >
                    <input
                      v-model="form.agency_ids"
                      type="checkbox"
                      :value="ag.id"
                      class="size-3.5 accent-primary"
                    />
                    <span class="font-medium">{{ ag.short_name }}</span>
                    <span class="truncate text-muted-foreground">{{ ag.name }}</span>
                  </label>
                </div>
              </Field>
              <Field>
                <FieldLabel for="prog-policy">Dasar Hukum (Perwako / SK / Juknis)</FieldLabel>
                <Select v-model="form.policy_id">
                  <SelectTrigger id="prog-policy">
                    <SelectValue placeholder="Pilih Dasar Hukum" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="none">Belum ditautkan (Draft)</SelectItem>
                      <SelectItem v-for="pol in policies ?? []" :key="pol.id" :value="pol.id">
                        {{ pol.number }} — {{ pol.title }}
                      </SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
              <Field>
                <FieldLabel for="prog-budget">Pagu Anggaran (Rp)</FieldLabel>
                <Input id="prog-budget" v-model.number="form.budget_ceiling" type="number" min="0" required />
              </Field>
              <Field orientation="horizontal">
                <FieldLabel for="prog-pub">Publikasikan ke API padang.go.id</FieldLabel>
                <Switch id="prog-pub" v-model="form.is_public_published" />
              </Field>
              <Field>
                <FieldLabel for="prog-desc">Deskripsi</FieldLabel>
                <Textarea id="prog-desc" v-model="form.description" rows="2" />
              </Field>
            </FieldGroup>
            <DialogFooter>
              <Button type="submit" :disabled="saving">Simpan Draft Progul</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>

    <ProgulKpiStrip v-if="programs" :programs="programs" />
    <ProgulTelemetryBoard v-if="programs && programs.length > 0" :programs="programs" />

      <!-- Filter & View Toolbar (Compact Neumorphic) -->
      <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
          <div class="w-full sm:w-56">
            <InputGroup>
              <InputGroupAddon align="inline-start">
                <SearchIcon class="size-3.5 text-muted-foreground" />
              </InputGroupAddon>
              <InputGroupInput v-model="searchQuery" placeholder="Cari kode atau nama Progul..." class="h-8 text-xs" />
            </InputGroup>
          </div>

          <div class="w-full sm:w-44">
            <Select v-model="selectedAgencyId">
              <SelectTrigger aria-label="Filter OPD" class="h-8 text-xs">
                <SelectValue placeholder="Semua OPD" />
              </SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="all">Semua OPD</SelectItem>
                  <SelectItem v-for="ag in agencies ?? []" :key="ag.id" :value="ag.id">
                    {{ ag.short_name }}
                  </SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </div>

          <div class="neu-inset-sm flex items-center gap-1 rounded-xl p-0.5">
            <button
              type="button"
              class="rounded-lg px-2.5 py-1 text-xs font-medium transition-all"
              :class="statusFilter === 'all' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
              @click="statusFilter = 'all'"
            >
              Semua
            </button>
            <button
              type="button"
              class="rounded-lg px-2.5 py-1 text-xs font-medium transition-all"
              :class="statusFilter === 'verified' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
              @click="statusFilter = 'verified'"
            >
              Terverifikasi
            </button>
            <button
              type="button"
              class="rounded-lg px-2.5 py-1 text-xs font-medium transition-all"
              :class="statusFilter === 'attention' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
              @click="statusFilter = 'attention'"
            >
              Butuh Atensi
            </button>
          </div>
        </div>

        <div class="neu-inset-sm flex items-center gap-1 rounded-xl p-0.5">
          <button
            type="button"
            aria-label="Tampilan Tabel"
            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium transition-all"
            :class="viewMode === 'table' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
            @click="viewMode = 'table'"
          >
            <ListIcon class="size-3.5" />
            <span>Tabel</span>
          </button>
          <button
            type="button"
            aria-label="Tampilan Kartu"
            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium transition-all"
            :class="viewMode === 'grid' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
            @click="viewMode = 'grid'"
          >
            <LayoutGridIcon class="size-3.5" />
            <span>Kartu</span>
          </button>
        </div>
      </div>

      <Skeleton v-if="isPending" class="h-56 w-full" />

      <!-- Compact Table Mode -->
      <Card v-else-if="viewMode === 'table'" size="sm" class="gap-3 py-3">
        <CardHeader>
          <CardTitle class="text-base">Daftar Program Unggulan TA 2026 ({{ filteredPrograms.length }})</CardTitle>
          <CardDescription class="text-xs">Menampilkan progres dilaporkan vs terverifikasi, gap fakta lapangan, dan status aktivasi</CardDescription>
        </CardHeader>
        <CardContent>
          <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
            <Table>
              <TableHeader>
                <TableRow class="border-border/40 hover:bg-transparent">
                  <TableHead>Program Unggulan</TableHead>
                  <TableHead>OPD &amp; PIC Jabatan</TableHead>
                  <TableHead>Status Aktivasi</TableHead>
                  <TableHead class="text-right">Dilaporkan / Terverifikasi</TableHead>
                  <TableHead>Status Fakta</TableHead>
                  <TableHead class="text-right">Aksi</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow
                  v-for="p in filteredPrograms"
                  :key="p.id"
                  class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                >
                  <TableCell class="whitespace-normal py-2">
                    <div class="flex flex-col gap-0.5">
                      <RouterLink :to="`/progul/${p.id}`" class="text-xs font-semibold hover:underline">
                        {{ p.name }}
                      </RouterLink>
                      <span class="font-mono text-[11px] text-muted-foreground">
                        {{ p.code }} · {{ p.activations_count ?? 0 }} Akt · {{ p.action_plans_count ?? 0 }} Renaksi · {{ formatCurrencyIdr(p.budget_ceiling) }}
                      </span>
                    </div>
                  </TableCell>
                  <TableCell class="whitespace-normal py-2">
                    <div class="flex flex-col gap-1">
                      <div class="flex flex-wrap items-center gap-1">
                        <Badge variant="default" class="px-1.5 py-0 text-[10px]">{{ p.lead_agency?.short_name }}</Badge>
                        <Badge
                          v-for="ag in (p.agencies ?? []).filter((a) => a.id !== p.lead_agency_id)"
                          :key="ag.id"
                          variant="outline"
                          class="px-1.5 py-0 text-[10px]"
                        >
                          {{ ag.short_name }}
                        </Badge>
                      </div>
                      <span class="text-[11px] text-muted-foreground">
                        {{ p.pic_position?.active_official?.name ?? p.pic_position?.title ?? '—' }}
                      </span>
                    </div>
                  </TableCell>
                  <TableCell class="py-2">
                    <div class="flex flex-col items-start gap-1">
                      <StatusBadge :status="p.status" kind="program" />
                      <Badge :variant="ragBadgeVariant(p.rag_status)" class="px-1.5 py-0 text-[10px]">
                        RAG: {{ ragLabel(p.rag_status) }}
                      </Badge>
                      <Badge v-if="p.is_public_published" variant="outline" class="px-1.5 py-0 text-[10px]">API padang.go.id</Badge>
                    </div>
                  </TableCell>
                  <TableCell class="py-2 text-right">
                    <div class="flex flex-col items-end gap-0.5 tabular-nums">
                      <span class="font-mono text-xs font-semibold">{{ formatPercent(p.verified_progress_pct) }}</span>
                      <span class="text-[11px] text-muted-foreground">
                        Klaim: {{ formatPercent(p.reported_progress_pct) }} (Gap {{ formatPercent(p.verification_gap ?? 0) }})
                      </span>
                    </div>
                  </TableCell>
                  <TableCell class="py-2">
                    <StatusBadge :status="p.verification_status" />
                  </TableCell>
                  <TableCell class="py-2 text-right">
                    <div class="flex justify-end gap-1.5">
                      <Button
                        v-if="(p.status === 'draft' || p.status === 'submitted') && auth.can('progul.activate')"
                        size="xs"
                        variant="secondary"
                        @click="activateProgram(p)"
                      >
                        <PlayCircleIcon data-icon="inline-start" />
                        <span>Aktivasi</span>
                      </Button>
                      <Button size="xs" variant="outline" as-child>
                        <RouterLink :to="`/progul/${p.id}`">Buka</RouterLink>
                      </Button>
                    </div>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>
        </CardContent>
      </Card>

      <!-- Compact Cockpit Card Mode -->
      <div v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        <Card
          v-for="p in filteredPrograms"
          :key="p.id"
          size="sm"
          class="group relative overflow-hidden gap-2.5 py-3 transition-all duration-200 hover:-translate-y-0.5"
        >
          <CardHeader class="pb-0">
            <div class="flex items-start justify-between gap-2">
              <div class="flex min-w-0 flex-1 flex-col gap-1">
                <div class="flex flex-wrap items-center gap-1">
                  <Badge variant="outline" class="neu-inset-sm border-0 px-1.5 py-0 font-mono text-[10px]">{{ p.code }}</Badge>
                  <StatusBadge :status="p.status" kind="program" />
                  <Badge :variant="ragBadgeVariant(p.rag_status)" class="gap-1 px-1.5 py-0 text-[10px]">
                    <span
                      class="size-1.5 rounded-full"
                      :class="
                        p.rag_status === 'red'
                          ? 'animate-ping bg-white'
                          : p.rag_status === 'amber'
                            ? 'bg-amber-600'
                            : 'bg-emerald-300'
                      "
                    />
                    <span>{{ ragLabel(p.rag_status) }}</span>
                  </Badge>
                </div>
                <CardTitle class="text-sm font-semibold leading-snug">
                  <RouterLink :to="`/progul/${p.id}`" class="hover:text-primary hover:underline">
                    {{ p.name }}
                  </RouterLink>
                </CardTitle>
                <CardDescription class="flex flex-wrap items-center gap-1 text-[11px]">
                  <span class="font-medium text-foreground/80">{{ p.lead_agency?.short_name ?? p.lead_agency?.name }}</span>
                  <Badge
                    v-for="ag in (p.agencies ?? []).filter((a) => a.id !== p.lead_agency_id)"
                    :key="ag.id"
                    variant="outline"
                    class="px-1.5 py-0 text-[10px]"
                  >
                    +{{ ag.short_name }}
                  </Badge>
                </CardDescription>
              </div>

              <!-- Compact Circular Confidence Ring -->
              <div class="flex shrink-0 flex-col items-center gap-0.5">
                <div class="relative flex size-10 items-center justify-center">
                  <svg class="-rotate-90 size-10" viewBox="0 0 44 44" aria-label="Skor Kepercayaan">
                    <circle cx="22" cy="22" r="18" fill="none" stroke="rgba(148,163,184,0.2)" stroke-width="4" />
                    <circle
                      cx="22"
                      cy="22"
                      r="18"
                      fill="none"
                      :stroke="miniRingStroke(p.confidence_score)"
                      stroke-width="4"
                      stroke-linecap="round"
                      :stroke-dasharray="MINI_RING_CIRC"
                      :stroke-dashoffset="miniRingOffset(p.confidence_score)"
                      class="transition-all duration-500"
                    />
                  </svg>
                  <span class="absolute font-mono text-[10px] font-bold tabular-nums">
                    {{ Math.round(p.confidence_score) }}
                  </span>
                </div>
                <StatusBadge :status="p.verification_status" />
              </div>
            </div>
          </CardHeader>

          <CardContent class="flex flex-col gap-2">
            <div class="neu-inset-sm grid gap-1.5 rounded-xl p-2.5">
              <div class="flex flex-col gap-1 text-[11px]">
                <div class="flex justify-between">
                  <span class="text-muted-foreground">Klaim Dilaporkan</span>
                  <span class="font-mono font-semibold text-sky-600 tabular-nums dark:text-sky-400">{{ formatPercent(p.reported_progress_pct) }}</span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                  <div
                    class="h-full rounded-full bg-gradient-to-r from-sky-500 to-cyan-400 transition-all duration-500"
                    :style="{ width: `${Math.min(100, p.reported_progress_pct)}%` }"
                  />
                </div>
              </div>

              <div class="flex flex-col gap-1 text-[11px]">
                <div class="flex justify-between">
                  <span class="text-muted-foreground">
                    Terverifikasi (Gap {{ formatPercent(p.verification_gap ?? 0) }})
                  </span>
                  <span class="font-mono font-semibold text-emerald-600 tabular-nums dark:text-emerald-400">{{ formatPercent(p.verified_progress_pct) }}</span>
                </div>
                <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                  <div
                    class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-400 transition-all duration-500"
                    :style="{ width: `${Math.min(100, p.verified_progress_pct)}%` }"
                  />
                </div>
              </div>
            </div>

            <div class="neu-inset-sm grid grid-cols-3 gap-1.5 rounded-xl px-2 py-1.5 text-center text-[10px]">
              <div>
                <div class="text-[9px] tracking-wide text-muted-foreground uppercase">Output</div>
                <div class="font-mono text-[11px] font-bold tabular-nums">
                  {{ p.level_performance?.output.reported_pct !== null && p.level_performance?.output.reported_pct !== undefined ? `${p.level_performance.output.reported_pct}%` : '—' }}
                </div>
              </div>
              <div>
                <div class="text-[9px] tracking-wide text-muted-foreground uppercase">Outcome</div>
                <div class="font-mono text-[11px] font-bold tabular-nums">
                  {{ p.level_performance?.outcome.reported_pct !== null && p.level_performance?.outcome.reported_pct !== undefined ? `${p.level_performance.outcome.reported_pct}%` : '—' }}
                </div>
              </div>
              <div>
                <div class="text-[9px] tracking-wide text-muted-foreground uppercase">Dampak IKM</div>
                <div class="font-mono text-[11px] font-bold tabular-nums">
                  {{ p.level_performance?.impact.reported_pct !== null && p.level_performance?.impact.reported_pct !== undefined ? `${p.level_performance.impact.reported_pct}%` : '—' }}
                </div>
              </div>
            </div>

            <div v-if="p.sipd_budget?.linked_count" class="flex items-center justify-between text-[11px] text-muted-foreground">
              <span>Serapan SIPD ({{ p.sipd_budget.linked_count }} sub keg)</span>
              <span class="font-mono font-semibold text-violet-600 tabular-nums dark:text-violet-400">{{ p.sipd_budget.absorption_pct }}%</span>
            </div>
          </CardContent>

          <CardFooter class="flex items-center justify-between border-t border-border/40 py-2 pt-2 text-[11px] text-muted-foreground">
            <span class="font-mono text-[10px]">
              {{ p.activations_count ?? 0 }} Akt · {{ p.action_plans_count ?? 0 }} Renaksi · {{ formatCurrencyIdr(p.budget_ceiling) }}
            </span>
            <div class="flex items-center gap-1.5">
              <Button
                v-if="(p.status === 'draft' || p.status === 'submitted') && auth.can('progul.activate')"
                size="xs"
                variant="secondary"
                @click="activateProgram(p)"
              >
                <PlayCircleIcon data-icon="inline-start" />
                <span>Aktivasi</span>
              </Button>
              <Button size="xs" variant="default" as-child>
                <RouterLink :to="`/progul/${p.id}`">Buka Cockpit</RouterLink>
              </Button>
            </div>
          </CardFooter>
        </Card>
      </div>
    </div>
  </ExecutiveLayout>
</template>
