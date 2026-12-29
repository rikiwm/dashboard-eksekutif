<script setup lang="ts">
import { computed, reactive, ref, shallowRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  AlertTriangleIcon,
  ExternalLinkIcon,
  FileCheck2Icon,
  FileTextIcon,
  LayoutGridIcon,
  ListIcon,
  PencilIcon,
  PlusIcon,
  ScaleIcon,
  SearchIcon,
  ShieldCheckIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import MotionNumber from '@/components/MotionNumber.vue';
import PoliciesTelemetryCockpit from '@/features/policies/components/PoliciesTelemetryCockpit.vue';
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
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import { formatDateId } from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope, FlagshipProgram, PolicyDocument } from '@/types/domain';

interface ExtendedPolicy extends PolicyDocument {
  media_url?: string | null;
  is_expired?: boolean;
}

const DOC_TYPE_TABS: { value: string; label: string }[] = [
  { value: 'all', label: 'Semua' },
  { value: 'perwako', label: 'Perwako' },
  { value: 'sk', label: 'SK Wali Kota' },
  { value: 'juknis', label: 'Juknis' },
  { value: 'se', label: 'Surat Edaran' },
];

const auth = useAuthStore();
const searchQuery = shallowRef('');
const typeFilter = shallowRef('all');
const statusFilter = shallowRef('all');
const viewMode = shallowRef<'table' | 'grid'>('table');
const dialogOpen = shallowRef(false);
const saving = shallowRef(false);
const editingPolicy = ref<ExtendedPolicy | null>(null);
const selectedFile = shallowRef<File | null>(null);

const form = reactive({
  document_type: 'perwako',
  number: '',
  title: '',
  issued_date: '2026-01-15',
  effective_until: '',
  status: 'active',
  summary: '',
  linked_progul_id: 'none',
});

const { data: policies, refetch } = useQuery({
  queryKey: ['policies'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<ExtendedPolicy[]>>('/policies');
    return res.data.data;
  },
});

const { data: programs } = useQuery({
  queryKey: ['progul-for-policies'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<FlagshipProgram[]>>('/progul', { params: { fiscal_year: 2026 } });
    return res.data.data;
  },
});

const kpiStats = computed(() => {
  const list = policies.value ?? [];
  const progList = programs.value ?? [];
  const total = list.length;
  const activeCount = list.filter((p) => p.status === 'active' && !p.is_expired).length;
  const expiredCount = list.filter((p) => p.is_expired || p.status === 'expired').length;
  const pdfCount = list.filter((p) => Boolean(p.media_url)).length;
  const pdfPct = total > 0 ? (pdfCount / total) * 100 : 0;

  const coveredIds = new Set<string>();
  for (const pol of list) {
    if (pol.status === 'active' && !pol.is_expired) {
      for (const prog of pol.flagship_programs ?? []) {
        coveredIds.add(prog.id);
      }
    }
  }
  const coveredProgul = progList.filter((p) => coveredIds.has(p.id)).length;
  const coveragePct = progList.length > 0 ? (coveredProgul / progList.length) * 100 : 0;

  return {
    total,
    activeCount,
    expiredCount,
    pdfCount,
    pdfPct,
    coveredProgul,
    totalProgul: progList.length,
    coveragePct,
  };
});

const filtered = computed(() => {
  const list = policies.value ?? [];
  const q = searchQuery.value.trim().toLowerCase();
  return list.filter((pol) => {
    if (typeFilter.value !== 'all' && pol.document_type !== typeFilter.value) return false;
    if (statusFilter.value === 'active' && (pol.status !== 'active' || pol.is_expired)) return false;
    if (statusFilter.value === 'expired' && !pol.is_expired && pol.status !== 'expired') return false;
    if (statusFilter.value === 'revoked' && pol.status !== 'revoked') return false;
    if (!q) return true;
    return (
      pol.number.toLowerCase().includes(q) ||
      pol.title.toLowerCase().includes(q) ||
      (pol.summary ?? '').toLowerCase().includes(q)
    );
  });
});

function openCreate(): void {
  editingPolicy.value = null;
  form.document_type = 'perwako';
  form.number = '';
  form.title = '';
  form.issued_date = '2026-01-15';
  form.effective_until = '';
  form.status = 'active';
  form.summary = '';
  form.linked_progul_id = 'none';
  selectedFile.value = null;
  dialogOpen.value = true;
}

function openEdit(pol: ExtendedPolicy): void {
  editingPolicy.value = pol;
  form.document_type = pol.document_type;
  form.number = pol.number;
  form.title = pol.title;
  form.issued_date = pol.issued_date?.slice(0, 10) ?? '';
  form.effective_until = pol.effective_until?.slice(0, 10) ?? '';
  form.status = pol.status;
  form.summary = pol.summary ?? '';
  form.linked_progul_id = pol.flagship_programs?.[0]?.id ?? 'none';
  selectedFile.value = null;
  dialogOpen.value = true;
}

function handleFile(event: Event): void {
  const input = event.target as HTMLInputElement;
  selectedFile.value = input.files?.[0] ?? null;
}

async function submitPolicy(): Promise<void> {
  saving.value = true;
  try {
    const fd = new FormData();
    fd.append('document_type', form.document_type);
    fd.append('number', form.number);
    fd.append('title', form.title);
    fd.append('issued_date', form.issued_date);
    if (form.effective_until) fd.append('effective_until', form.effective_until);
    fd.append('status', form.status);
    if (form.summary) fd.append('summary', form.summary);
    if (form.linked_progul_id !== 'none') {
      fd.append('flagship_program_ids[]', form.linked_progul_id);
    }
    if (selectedFile.value) {
      fd.append('file', selectedFile.value);
    }

    if (editingPolicy.value) {
      fd.append('_method', 'PATCH');
      await api.post(`/policies/${editingPolicy.value.id}`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      toast.success('Dokumen kebijakan diperbarui.');
    } else {
      await api.post('/policies', fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });
      toast.success('Dokumen kebijakan baru disimpan.');
    }
    dialogOpen.value = false;
    await refetch();
  } catch {
    toast.error('Gagal menyimpan dokumen kebijakan.');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <!-- Header -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Arahan &amp; Kebijakan Wali Kota</h1>
          <p class="text-xs text-muted-foreground">
            Payung regulasi (Perwako, SK, Juknis, SE) yang menjadi dasar hukum Progul via Spatie MediaLibrary (R-POL-01 &amp; R-POL-02)
          </p>
        </div>
        <Button v-if="auth.can('policy.manage')" size="sm" class="rounded-xl shadow-md" @click="openCreate">
          <PlusIcon data-icon="inline-start" />
          <span>Tambah Dasar Hukum</span>
        </Button>
      </div>

      <!-- 4 Compact Neumorphic KPI Cards -->
      <div class="grid gap-2.5 md:grid-cols-2 lg:grid-cols-4">
        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Total Dokumen Regulasi</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-cyan-600 dark:text-cyan-400">
              <ScaleIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="kpiStats.total" />
              <span class="text-xs font-normal text-muted-foreground"> regulasi</span>
            </span>
            <Badge variant="secondary" class="neu-inset-sm border-0 px-1.5 py-0 text-[10px] text-emerald-700 dark:text-emerald-300">
              Aktif: {{ kpiStats.activeCount }}
            </Badge>
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            Perwako, SK Wali Kota, Juknis &amp; Surat Edaran
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Cakupan Payung Progul</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-emerald-600 dark:text-emerald-400">
              <ShieldCheckIcon class="size-3.5" />
            </div>
          </div>
          <div class="font-mono text-lg font-bold tabular-nums">
            <MotionNumber :value="kpiStats.coveragePct" :decimals="1" suffix="%" />
          </div>
          <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-emerald-500 transition-all duration-700 ease-out"
              :style="{ width: `${Math.min(100, kpiStats.coveragePct)}%` }"
            />
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            {{ kpiStats.coveredProgul }} dari {{ kpiStats.totalProgul }} Progul berdasar hukum aktif
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Lampiran PDF MediaLibrary</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-indigo-600 dark:text-indigo-400">
              <FileCheck2Icon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline gap-1.5 font-mono text-lg font-bold tabular-nums">
            <MotionNumber :value="kpiStats.pdfCount" />
            <span class="text-xs font-normal text-muted-foreground">/ {{ kpiStats.total }} arsip</span>
          </div>
          <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-cyan-500 transition-all duration-700 ease-out"
              :style="{ width: `${Math.min(100, kpiStats.pdfPct)}%` }"
            />
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            {{ Math.round(kpiStats.pdfPct) }}% dokumen dilengkapi salinan digital
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Status Kedaluwarsa (R-POL-02)</span>
            <div
              class="neu-inset-sm flex size-7 items-center justify-center rounded-lg"
              :class="kpiStats.expiredCount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
            >
              <AlertTriangleIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="kpiStats.expiredCount" />
            </span>
            <Badge :variant="kpiStats.expiredCount > 0 ? 'destructive' : 'secondary'" class="px-1.5 py-0 text-[10px]">
              {{ kpiStats.expiredCount > 0 ? 'Perlu Pembaruan' : 'Semua Berlaku' }}
            </Badge>
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            Pemantauan otomatis masa berlaku dasar hukum
          </p>
        </div>
      </div>

      <!-- Policy & Legal Governance Cockpit -->
      <PoliciesTelemetryCockpit :policies="policies ?? []" :programs="programs ?? []" />

      <!-- Filter Toolbar + View Switcher -->
      <div class="flex flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2">
          <div class="w-full sm:w-56">
            <InputGroup>
              <InputGroupAddon><SearchIcon class="size-3.5" /></InputGroupAddon>
              <InputGroupInput v-model="searchQuery" placeholder="Cari nomor atau judul..." class="h-8 text-xs" />
            </InputGroup>
          </div>
          <div class="neu-inset-sm flex flex-wrap items-center gap-1 rounded-xl p-0.5">
            <button
              v-for="tab in DOC_TYPE_TABS"
              :key="tab.value"
              type="button"
              class="rounded-lg px-2 py-1 text-xs font-medium transition-all"
              :class="typeFilter === tab.value ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
              @click="typeFilter = tab.value"
            >
              {{ tab.label }}
            </button>
          </div>
          <Select v-model="statusFilter">
            <SelectTrigger class="h-8 w-36 text-xs">
              <SelectValue placeholder="Semua Status" />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="all">Semua Status</SelectItem>
                <SelectItem value="active">Aktif</SelectItem>
                <SelectItem value="expired">Kedaluwarsa</SelectItem>
                <SelectItem value="revoked">Dicabut</SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>
        </div>

        <div class="neu-inset-sm flex items-center gap-1 rounded-xl p-0.5">
          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium transition-all"
            :class="viewMode === 'table' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
            @click="viewMode = 'table'"
          >
            <ListIcon class="size-3.5" />
            <span>Tabel</span>
          </button>
          <button
            type="button"
            class="inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium transition-all"
            :class="viewMode === 'grid' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
            @click="viewMode = 'grid'"
          >
            <LayoutGridIcon class="size-3.5" />
            <span>Kartu</span>
          </button>
        </div>
      </div>

      <!-- Table View -->
      <Card v-if="viewMode === 'table'" size="sm" class="gap-3 py-3">
        <CardHeader>
          <CardTitle class="text-base">Repositori Dokumen Kebijakan ({{ filtered.length }})</CardTitle>
          <CardDescription class="text-xs">Setiap Progul aktif wajib tertaut minimal satu dasar hukum aktif</CardDescription>
        </CardHeader>
        <CardContent>
          <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
            <Table>
              <TableHeader>
                <TableRow class="border-border/40 hover:bg-transparent">
                  <TableHead class="w-24">Jenis</TableHead>
                  <TableHead>Nomor &amp; Judul</TableHead>
                  <TableHead class="w-40">Masa Berlaku</TableHead>
                  <TableHead class="w-32">Progul Tertaut</TableHead>
                  <TableHead class="w-24">Status</TableHead>
                  <TableHead class="w-28 text-right">Aksi</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow v-if="filtered.length === 0">
                  <TableCell colspan="6" class="py-8 text-center text-xs text-muted-foreground">
                    Tidak ada dokumen kebijakan yang sesuai dengan filter saat ini.
                  </TableCell>
                </TableRow>
                <TableRow
                  v-for="pol in filtered"
                  :key="pol.id"
                  class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                >
                  <TableCell>
                    <Badge variant="outline" class="neu-surface-sm border-0 px-1.5 py-0 text-[10px] uppercase">
                      {{ pol.document_type }}
                    </Badge>
                  </TableCell>
                  <TableCell class="whitespace-normal">
                    <div class="flex flex-col gap-0.5">
                      <span class="text-xs font-semibold">{{ pol.number }}</span>
                      <span class="text-[11px] text-muted-foreground">{{ pol.title }}</span>
                    </div>
                  </TableCell>
                  <TableCell class="font-mono text-[11px] tabular-nums">
                    {{ formatDateId(pol.issued_date) }} – {{ formatDateId(pol.effective_until) }}
                  </TableCell>
                  <TableCell>
                    <div class="flex flex-wrap gap-1">
                      <RouterLink
                        v-for="p in pol.flagship_programs ?? []"
                        :key="p.id"
                        :to="`/progul/${p.id}`"
                      >
                        <Badge variant="secondary" class="neu-surface-sm border-0 px-1.5 py-0 text-[10px] hover:underline">
                          {{ p.code }}
                        </Badge>
                      </RouterLink>
                      <span v-if="!pol.flagship_programs?.length" class="text-xs text-muted-foreground">—</span>
                    </div>
                  </TableCell>
                  <TableCell>
                    <Badge :variant="pol.is_expired ? 'destructive' : 'default'" class="px-1.5 py-0 text-[10px]">
                      {{ pol.is_expired ? `${pol.status} (Kedaluwarsa)` : pol.status }}
                    </Badge>
                  </TableCell>
                  <TableCell class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                      <Button v-if="pol.media_url" as-child size="xs" variant="ghost" class="neu-btn rounded-lg">
                        <a :href="pol.media_url" target="_blank" rel="noopener noreferrer">
                          <FileTextIcon data-icon="inline-start" />
                          <span>PDF</span>
                          <ExternalLinkIcon data-icon="inline-end" />
                        </a>
                      </Button>
                      <Button v-if="auth.can('policy.manage')" size="xs" variant="outline" class="rounded-lg" @click="openEdit(pol)">
                        <PencilIcon data-icon="inline-start" />
                        <span>Edit</span>
                      </Button>
                    </div>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>
        </CardContent>
      </Card>

      <!-- Card Grid View -->
      <div v-else class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        <div
          v-if="filtered.length === 0"
          class="neu-inset col-span-full rounded-xl py-10 text-center text-xs text-muted-foreground"
        >
          Tidak ada dokumen kebijakan yang sesuai dengan filter saat ini.
        </div>
        <div
          v-for="pol in filtered"
          :key="pol.id"
          class="neu-surface flex flex-col justify-between gap-2.5 rounded-xl p-3.5"
        >
          <div class="flex flex-col gap-1.5">
            <div class="flex items-center justify-between gap-2">
              <Badge variant="outline" class="neu-inset-sm border-0 px-1.5 py-0 font-mono text-[10px] uppercase">
                {{ pol.document_type }}
              </Badge>
              <Badge :variant="pol.is_expired ? 'destructive' : 'default'" class="px-1.5 py-0 text-[10px]">
                {{ pol.is_expired ? `${pol.status} (Kedaluwarsa)` : pol.status }}
              </Badge>
            </div>
            <div>
              <div class="font-mono text-[11px] text-muted-foreground">{{ pol.number }}</div>
              <h3 class="mt-0.5 text-xs font-semibold text-foreground">{{ pol.title }}</h3>
              <p v-if="pol.summary" class="mt-1 line-clamp-2 text-[11px] text-muted-foreground">{{ pol.summary }}</p>
            </div>
          </div>

          <div class="flex flex-col gap-2 pt-1">
            <div class="neu-inset-sm flex items-center justify-between rounded-lg px-2.5 py-1 text-[10px] text-muted-foreground">
              <span>Berlaku</span>
              <span class="font-mono">{{ formatDateId(pol.issued_date) }} – {{ formatDateId(pol.effective_until) }}</span>
            </div>

            <div class="flex items-center justify-between gap-2">
              <div class="flex flex-wrap gap-1">
                <RouterLink
                  v-for="p in pol.flagship_programs ?? []"
                  :key="p.id"
                  :to="`/progul/${p.id}`"
                >
                  <Badge variant="secondary" class="neu-surface-sm border-0 px-1.5 py-0 text-[10px] hover:underline">
                    {{ p.code }}
                  </Badge>
                </RouterLink>
              </div>
              <div class="flex items-center gap-1.5">
                <Button v-if="pol.media_url" as-child size="xs" variant="ghost" class="neu-btn rounded-lg">
                  <a :href="pol.media_url" target="_blank" rel="noopener noreferrer">
                    <FileTextIcon class="mr-1 size-3" />
                    <span>PDF</span>
                  </a>
                </Button>
                <Button v-if="auth.can('policy.manage')" size="xs" variant="outline" class="rounded-lg" @click="openEdit(pol)">
                  <PencilIcon class="mr-1 size-3" />
                  <span>Edit</span>
                </Button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <Dialog v-model:open="dialogOpen">
      <DialogContent class="sm:max-w-lg">
        <DialogHeader>
          <DialogTitle>{{ editingPolicy ? 'Edit Dokumen Kebijakan' : 'Tambah Dasar Hukum Baru' }}</DialogTitle>
          <DialogDescription>Tautkan regulasi ke Progul dan unggah salinan PDF via Spatie MediaLibrary.</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-4" @submit.prevent="submitPolicy">
          <FieldGroup>
            <div class="grid grid-cols-2 gap-3">
              <Field>
                <FieldLabel for="pol-type">Jenis Dokumen</FieldLabel>
                <Select v-model="form.document_type">
                  <SelectTrigger id="pol-type"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="perwako">Perwako</SelectItem>
                      <SelectItem value="sk">SK Wali Kota</SelectItem>
                      <SelectItem value="juknis">Juknis</SelectItem>
                      <SelectItem value="se">Surat Edaran</SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
              <Field>
                <FieldLabel for="pol-status">Status</FieldLabel>
                <Select v-model="form.status">
                  <SelectTrigger id="pol-status"><SelectValue /></SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="active">Aktif</SelectItem>
                      <SelectItem value="expired">Kedaluwarsa</SelectItem>
                      <SelectItem value="revoked">Dicabut</SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
            </div>
            <Field>
              <FieldLabel for="pol-num">Nomor Dokumen</FieldLabel>
              <Input id="pol-num" v-model="form.number" required />
            </Field>
            <Field>
              <FieldLabel for="pol-title">Judul Regulasi</FieldLabel>
              <Input id="pol-title" v-model="form.title" required />
            </Field>
            <div class="grid grid-cols-2 gap-3">
              <Field>
                <FieldLabel for="pol-iss">Tanggal Terbit</FieldLabel>
                <Input id="pol-iss" v-model="form.issued_date" type="date" required />
              </Field>
              <Field>
                <FieldLabel for="pol-exp">Berlaku Sampai</FieldLabel>
                <Input id="pol-exp" v-model="form.effective_until" type="date" />
              </Field>
            </div>
            <Field>
              <FieldLabel for="pol-prog">Tautkan ke Progul</FieldLabel>
              <Select v-model="form.linked_progul_id">
                <SelectTrigger id="pol-prog"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="none">Belum Ditautkan</SelectItem>
                    <SelectItem v-for="p in programs ?? []" :key="p.id" :value="p.id">
                      {{ p.code }} — {{ p.name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="pol-file">Lampiran PDF/Dokumen</FieldLabel>
              <Input id="pol-file" type="file" accept=".pdf,.doc,.docx" @change="handleFile" />
            </Field>
            <Field>
              <FieldLabel for="pol-sum">Ringkasan</FieldLabel>
              <Textarea id="pol-sum" v-model="form.summary" rows="2" />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit" :disabled="saving">Simpan Kebijakan</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </ExecutiveLayout>
</template>
