<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  ChevronLeftIcon,
  ChevronRightIcon,
  EyeIcon,
  FolderTreeIcon,
  GitBranchIcon,
  LayersIcon,
  ListChecksIcon,
  ListTreeIcon,
  PowerIcon,
  RefreshCwIcon,
  RotateCcwIcon,
  SearchIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
  Empty,
  EmptyDescription,
  EmptyHeader,
  EmptyMedia,
  EmptyTitle,
} from '@/components/ui/empty';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { Label } from '@/components/ui/label';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { api } from '@/lib/api';

type NomenclatureLevel = 'urusan' | 'bidang' | 'program' | 'kegiatan' | 'sub_kegiatan';

interface SipdNomenclatureParent {
  id: string;
  code: string;
  name: string;
  level: NomenclatureLevel;
}

interface SipdNomenclatureItem {
  id: string;
  external_id: number | null;
  parent_id: string | null;
  fiscal_year: number;
  level: NomenclatureLevel;
  code: string;
  urusan_code: string | null;
  bidang_code: string | null;
  name: string;
  performance_desc: string | null;
  indicator_name: string | null;
  unit: string | null;
  is_reguler_kabkota: boolean;
  is_active: boolean;
  children_count: number;
  parent: SipdNomenclatureParent | null;
}

interface SipdNomenclatureMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  counts_by_level: Partial<Record<NomenclatureLevel, number>>;
  active_count?: number;
  inactive_count?: number;
}

interface SipdNomenclatureResponse {
  success: boolean;
  data: SipdNomenclatureItem[];
  meta: SipdNomenclatureMeta;
}

const LEVEL_META: Array<{
  key: NomenclatureLevel;
  label: string;
  shortLabel: string;
  icon: typeof LayersIcon;
  colorClass: string;
}> = [
  { key: 'urusan', label: 'Urusan', shortLabel: 'Urusan', icon: LayersIcon, colorClass: 'text-slate-600' },
  { key: 'bidang', label: 'Bidang Urusan', shortLabel: 'Bidang', icon: FolderTreeIcon, colorClass: 'text-indigo-600' },
  { key: 'program', label: 'Program', shortLabel: 'Program', icon: GitBranchIcon, colorClass: 'text-sky-600' },
  { key: 'kegiatan', label: 'Kegiatan', shortLabel: 'Kegiatan', icon: ListTreeIcon, colorClass: 'text-amber-600' },
  { key: 'sub_kegiatan', label: 'Sub Kegiatan', shortLabel: 'Sub Keg.', icon: ListChecksIcon, colorClass: 'text-emerald-600' },
];

const searchInput = shallowRef('');
const debouncedSearch = shallowRef('');
const selectedLevel = shallowRef<'all' | NomenclatureLevel>('all');
const statusFilter = shallowRef<'all' | 'active' | 'inactive'>('all');
const onlyKabkota = shallowRef(true);
const perPage = shallowRef('25');
const currentPage = shallowRef(1);
const parentFilter = shallowRef<SipdNomenclatureParent | null>(null);
const selectedItem = shallowRef<SipdNomenclatureItem | null>(null);
const togglingId = shallowRef<string | null>(null);

let searchTimer: ReturnType<typeof setTimeout> | null = null;
watch(searchInput, (val) => {
  if (searchTimer) clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    debouncedSearch.value = val.trim();
    currentPage.value = 1;
  }, 300);
});

watch([selectedLevel, statusFilter, onlyKabkota, perPage, parentFilter], () => {
  currentPage.value = 1;
});

const { data, isPending, isFetching, refetch } = useQuery({
  queryKey: computed(() => [
    'sipd-nomenclatures',
    currentPage.value,
    perPage.value,
    selectedLevel.value,
    statusFilter.value,
    onlyKabkota.value,
    debouncedSearch.value,
    parentFilter.value?.id ?? null,
  ]),
  queryFn: async () => {
    const res = await api.get<SipdNomenclatureResponse>('/sipd-nomenclatures', {
      params: {
        page: currentPage.value,
        per_page: Number(perPage.value),
        only_kabkota: onlyKabkota.value ? 1 : 0,
        status: statusFilter.value,
        level: selectedLevel.value !== 'all' ? selectedLevel.value : undefined,
        parent_id: parentFilter.value?.id ?? undefined,
        search: debouncedSearch.value || undefined,
      },
    });
    return res.data;
  },
  staleTime: 60_000,
});

const items = computed(() => data.value?.data ?? []);
const meta = computed<SipdNomenclatureMeta>(
  () =>
    data.value?.meta ?? {
      current_page: 1,
      last_page: 1,
      per_page: Number(perPage.value),
      total: 0,
      counts_by_level: {},
    },
);

const rangeStart = computed(() => {
  if (meta.value.total === 0) return 0;
  return (meta.value.current_page - 1) * meta.value.per_page + 1;
});

const rangeEnd = computed(() => Math.min(meta.value.total, meta.value.current_page * meta.value.per_page));

function toggleLevelCard(level: NomenclatureLevel): void {
  parentFilter.value = null;
  selectedLevel.value = selectedLevel.value === level ? 'all' : level;
}

function drillIntoChildren(item: SipdNomenclatureItem): void {
  parentFilter.value = {
    id: item.id,
    code: item.code,
    name: item.name,
    level: item.level,
  };
  selectedLevel.value = 'all';
}

function resetAllFilters(): void {
  searchInput.value = '';
  debouncedSearch.value = '';
  selectedLevel.value = 'all';
  statusFilter.value = 'all';
  parentFilter.value = null;
  onlyKabkota.value = true;
  currentPage.value = 1;
}

async function toggleNomenclatureStatus(item: SipdNomenclatureItem, nextActive: boolean, cascade = false): Promise<void> {
  togglingId.value = item.id;
  try {
    const res = await api.patch<{
      success: boolean;
      data: SipdNomenclatureItem;
      affected_count: number;
    }>(`/sipd-nomenclatures/${item.id}/status`, {
      is_active: nextActive,
      cascade,
    });

    if (selectedItem.value?.id === item.id) {
      selectedItem.value = res.data.data;
    }

    const label = nextActive ? 'diaktifkan' : 'dinonaktifkan';
    toast.success(
      cascade && res.data.affected_count > 1
        ? `${item.code} beserta ${res.data.affected_count - 1} turunan berhasil ${label}.`
        : `${item.code} berhasil ${label}.`,
    );
    await refetch();
  } catch {
    toast.error('Gagal memperbarui status nomenklatur.');
  } finally {
    togglingId.value = null;
  }
}

function formatLevelLabel(level: NomenclatureLevel): string {
  return LEVEL_META.find((m) => m.key === level)?.label ?? level;
}

function levelBadgeVariant(level: NomenclatureLevel): 'default' | 'secondary' | 'outline' {
  if (level === 'sub_kegiatan') return 'default';
  if (level === 'program' || level === 'kegiatan') return 'secondary';
  return 'outline';
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <!-- Page Header -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Master Nomenklatur SIPD</h1>
          <p class="text-xs text-muted-foreground">
            Referensi hierarki Urusan → Bidang → Program → Kegiatan → Sub Kegiatan Kepmendagri / SIPD RI
          </p>
        </div>

        <Button size="sm" variant="outline" :disabled="isFetching" @click="() => refetch()">
          <RefreshCwIcon data-icon="inline-start" :class="isFetching ? 'animate-spin' : ''" />
          <span>Muat Ulang</span>
        </Button>
      </div>

      <!-- 5-KPI Level Strip -->
      <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5">
        <Card
          v-for="lvl in LEVEL_META"
          :key="lvl.key"
          size="sm"
          class="cursor-pointer gap-1.5 py-2.5 transition-all"
          :class="selectedLevel === lvl.key ? 'ring-2 ring-primary/50' : 'hover:ring-1 hover:ring-primary/25'"
          @click="toggleLevelCard(lvl.key)"
        >
          <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
            <CardDescription class="text-xs font-medium">{{ lvl.label }}</CardDescription>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg" :class="lvl.colorClass">
              <component :is="lvl.icon" class="size-3.5" />
            </div>
          </CardHeader>
          <CardContent class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              {{ (meta.counts_by_level[lvl.key] ?? 0).toLocaleString('id-ID') }}
            </span>
            <Badge v-if="selectedLevel === lvl.key" variant="default" class="px-1.5 py-0 text-[10px]">
              Aktif
            </Badge>
          </CardContent>
        </Card>
      </div>

      <!-- Filter Toolbar -->
      <div class="neu-surface flex flex-wrap items-center justify-between gap-2.5 rounded-xl px-3.5 py-2.5">
        <div class="flex flex-1 flex-wrap items-center gap-2">
          <div class="w-full sm:w-64">
            <InputGroup>
              <InputGroupAddon align="inline-start">
                <SearchIcon class="size-3.5 text-muted-foreground" />
              </InputGroupAddon>
              <InputGroupInput
                v-model="searchInput"
                class="h-8 text-xs"
                placeholder="Cari kode, nama, atau indikator..."
              />
            </InputGroup>
          </div>

          <Select v-model="selectedLevel">
            <SelectTrigger class="h-8 w-full text-xs sm:w-40" aria-label="Filter Level">
              <SelectValue placeholder="Semua Level" />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="all">Semua Level</SelectItem>
                <SelectItem v-for="lvl in LEVEL_META" :key="lvl.key" :value="lvl.key">
                  {{ lvl.label }}
                </SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>

          <Select v-model="statusFilter">
            <SelectTrigger class="h-8 w-full text-xs sm:w-44" aria-label="Filter Status">
              <SelectValue placeholder="Semua Status" />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="all">Semua Status</SelectItem>
                <SelectItem value="active">Aktif ({{ (meta.active_count ?? 0).toLocaleString('id-ID') }})</SelectItem>
                <SelectItem value="inactive">Nonaktif ({{ (meta.inactive_count ?? 0).toLocaleString('id-ID') }})</SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>

          <Select v-model="perPage">
            <SelectTrigger class="h-8 w-24 text-xs" aria-label="Jumlah Baris">
              <SelectValue />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="25">25 / hal</SelectItem>
                <SelectItem value="50">50 / hal</SelectItem>
                <SelectItem value="100">100 / hal</SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>

          <label class="neu-inset-sm flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs">
            <Switch id="only-kabkota" v-model="onlyKabkota" size="sm" />
            <Label for="only-kabkota" class="cursor-pointer text-xs font-medium">Reguler Kab/Kota</Label>
          </label>
        </div>

        <div class="flex items-center gap-2">
          <div
            v-if="parentFilter"
            class="neu-inset-sm flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs"
          >
            <span class="text-muted-foreground">Induk:</span>
            <code class="font-mono font-semibold">{{ parentFilter.code }}</code>
            <Button size="xs" variant="ghost" class="h-5 px-1.5 text-[11px]" @click="parentFilter = null">
              ×
            </Button>
          </div>

          <Button
            v-if="debouncedSearch || selectedLevel !== 'all' || statusFilter !== 'all' || parentFilter || !onlyKabkota"
            size="xs"
            variant="ghost"
            @click="resetAllFilters"
          >
            <RotateCcwIcon data-icon="inline-start" class="size-3" />
            <span>Reset</span>
          </Button>
        </div>
      </div>

      <!-- Master Data Table Card -->
      <Card size="sm" class="gap-2.5 py-3">
        <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2 pb-1">
          <div>
            <CardTitle class="text-sm font-semibold">Daftar Nomenklatur SIPD</CardTitle>
            <CardDescription class="text-xs">
              Menampilkan {{ rangeStart.toLocaleString('id-ID') }}–{{ rangeEnd.toLocaleString('id-ID') }} dari
              {{ meta.total.toLocaleString('id-ID') }} nomenklatur
            </CardDescription>
          </div>
          <Badge variant="outline" class="font-mono text-[11px] tabular-nums">
            Hal {{ meta.current_page }} / {{ meta.last_page }}
          </Badge>
        </CardHeader>

        <CardContent class="flex flex-col gap-2.5">
          <div v-if="isPending" class="flex flex-col gap-2">
            <Skeleton v-for="i in 6" :key="i" class="h-10 w-full rounded-lg" />
          </div>

          <Empty v-else-if="items.length === 0" class="py-10">
            <EmptyHeader>
              <EmptyMedia variant="icon">
                <ListTreeIcon />
              </EmptyMedia>
              <EmptyTitle>Nomenklatur Tidak Ditemukan</EmptyTitle>
              <EmptyDescription>Ubah kata kunci pencarian, level hierarki, atau filter Kab/Kota.</EmptyDescription>
            </EmptyHeader>
          </Empty>

          <div v-else class="neu-inset overflow-x-auto rounded-xl p-1.5">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead class="w-40">Kode</TableHead>
                  <TableHead class="w-28">Level</TableHead>
                  <TableHead>Nama Nomenklatur &amp; Induk</TableHead>
                  <TableHead>Indikator &amp; Satuan</TableHead>
                  <TableHead class="w-32">Status</TableHead>
                  <TableHead class="text-right">Aksi</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow
                  v-for="item in items"
                  :key="item.id"
                  :class="!item.is_active ? 'opacity-60' : ''"
                >
                  <TableCell class="font-mono text-xs font-semibold">
                    <div>{{ item.code }}</div>
                    <div class="text-[10px] font-normal text-muted-foreground">TA {{ item.fiscal_year }}</div>
                  </TableCell>
                  <TableCell>
                    <Badge :variant="levelBadgeVariant(item.level)" class="px-1.5 py-0 text-[10px]">
                      {{ formatLevelLabel(item.level) }}
                    </Badge>
                  </TableCell>
                  <TableCell class="max-w-md whitespace-normal">
                    <div class="font-medium leading-snug">{{ item.name }}</div>
                    <div v-if="item.parent" class="mt-0.5 text-[11px] text-muted-foreground">
                      Induk: <code class="font-mono">{{ item.parent.code }}</code> — {{ item.parent.name }}
                    </div>
                  </TableCell>
                  <TableCell class="max-w-sm whitespace-normal text-xs">
                    <div v-if="item.indicator_name" class="leading-snug">{{ item.indicator_name }}</div>
                    <span v-else class="text-muted-foreground">—</span>
                    <div v-if="item.unit" class="mt-0.5 text-[11px] text-muted-foreground">
                      Satuan: <strong>{{ item.unit }}</strong>
                    </div>
                  </TableCell>
                  <TableCell>
                    <div class="flex items-center gap-2">
                      <Switch
                        size="sm"
                        :model-value="item.is_active"
                        :disabled="togglingId === item.id"
                        @update:model-value="(val: boolean) => toggleNomenclatureStatus(item, val, false)"
                      />
                      <Badge
                        :variant="item.is_active ? 'secondary' : 'outline'"
                        class="px-1.5 py-0 text-[10px]"
                      >
                        {{ item.is_active ? 'Aktif' : 'Nonaktif' }}
                      </Badge>
                    </div>
                  </TableCell>
                  <TableCell class="text-right">
                    <div class="flex items-center justify-end gap-1">
                      <Button
                        v-if="item.children_count > 0"
                        size="xs"
                        variant="outline"
                        @click="drillIntoChildren(item)"
                      >
                        <GitBranchIcon data-icon="inline-start" />
                        <span>Turunan ({{ item.children_count }})</span>
                      </Button>
                      <Button size="xs" variant="ghost" @click="selectedItem = item">
                        <EyeIcon data-icon="inline-start" />
                        <span>Detail</span>
                      </Button>
                    </div>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>

          <!-- Pagination Footer -->
          <div v-if="meta.last_page > 1" class="flex flex-wrap items-center justify-between gap-2 pt-1">
            <span class="text-xs text-muted-foreground tabular-nums">
              Halaman {{ meta.current_page }} dari {{ meta.last_page }}
            </span>
            <div class="flex items-center gap-1.5">
              <Button
                size="xs"
                variant="outline"
                :disabled="meta.current_page <= 1 || isFetching"
                @click="currentPage = Math.max(1, meta.current_page - 1)"
              >
                <ChevronLeftIcon data-icon="inline-start" />
                <span>Sebelumnya</span>
              </Button>
              <Button
                size="xs"
                variant="outline"
                :disabled="meta.current_page >= meta.last_page || isFetching"
                @click="currentPage = Math.min(meta.last_page, meta.current_page + 1)"
              >
                <span>Berikutnya</span>
                <ChevronRightIcon data-icon="inline-end" />
              </Button>
            </div>
          </div>
        </CardContent>
      </Card>
    </div>

    <!-- Detail Inspector Sheet -->
    <Sheet :open="selectedItem !== null" @update:open="(open) => { if (!open) selectedItem = null; }">
      <SheetContent class="sm:max-w-lg overflow-y-auto">
        <template v-if="selectedItem">
          <SheetHeader>
            <div class="flex items-center gap-2">
              <Badge :variant="levelBadgeVariant(selectedItem.level)">
                {{ formatLevelLabel(selectedItem.level) }}
              </Badge>
              <code class="font-mono text-xs font-semibold">{{ selectedItem.code }}</code>
            </div>
            <SheetTitle class="text-base leading-snug">{{ selectedItem.name }}</SheetTitle>
            <SheetDescription class="text-xs">
              TA {{ selectedItem.fiscal_year }} ·
              {{ selectedItem.is_reguler_kabkota ? 'Reguler Kab/Kota' : 'Non-Reguler / Provinsi' }}
            </SheetDescription>
          </SheetHeader>

          <div class="mt-4 flex flex-col gap-3 px-4 pb-6 text-xs">
            <div class="neu-inset-sm flex flex-wrap items-center justify-between gap-2 rounded-xl p-3">
              <div class="flex items-center gap-2">
                <PowerIcon class="size-3.5" :class="selectedItem.is_active ? 'text-emerald-600' : 'text-muted-foreground'" />
                <span class="font-medium">Status Penggunaan:</span>
                <Badge :variant="selectedItem.is_active ? 'default' : 'outline'" class="px-1.5 py-0 text-[10px]">
                  {{ selectedItem.is_active ? 'Aktif' : 'Nonaktif' }}
                </Badge>
              </div>
              <div class="flex flex-wrap items-center gap-1.5">
                <Button
                  size="xs"
                  :variant="selectedItem.is_active ? 'outline' : 'default'"
                  :disabled="togglingId === selectedItem.id"
                  @click="toggleNomenclatureStatus(selectedItem, !selectedItem.is_active, false)"
                >
                  {{ selectedItem.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                </Button>
                <Button
                  v-if="selectedItem.children_count > 0"
                  size="xs"
                  variant="secondary"
                  :disabled="togglingId === selectedItem.id"
                  @click="toggleNomenclatureStatus(selectedItem, !selectedItem.is_active, true)"
                >
                  {{ selectedItem.is_active ? 'Nonaktifkan + Turunan' : 'Aktifkan + Turunan' }}
                </Button>
              </div>
            </div>

            <div class="neu-inset grid grid-cols-2 gap-2.5 rounded-xl p-3">
              <div>
                <div class="text-[11px] text-muted-foreground">Kode Urusan</div>
                <div class="font-mono font-semibold">{{ selectedItem.urusan_code ?? '—' }}</div>
              </div>
              <div>
                <div class="text-[11px] text-muted-foreground">Kode Bidang</div>
                <div class="font-mono font-semibold">{{ selectedItem.bidang_code ?? '—' }}</div>
              </div>
              <div>
                <div class="text-[11px] text-muted-foreground">Satuan</div>
                <div class="font-semibold">{{ selectedItem.unit ?? '—' }}</div>
              </div>
              <div>
                <div class="text-[11px] text-muted-foreground">Jumlah Turunan</div>
                <div class="font-semibold">{{ selectedItem.children_count }} item</div>
              </div>
            </div>

            <div v-if="selectedItem.parent" class="neu-inset-sm flex flex-col gap-1 rounded-xl p-3">
              <span class="text-[11px] font-medium text-muted-foreground">Nomenklatur Induk</span>
              <div class="flex items-center gap-1.5">
                <code class="font-mono font-semibold">{{ selectedItem.parent.code }}</code>
                <span>— {{ selectedItem.parent.name }}</span>
              </div>
            </div>

            <div class="neu-inset-sm flex flex-col gap-1 rounded-xl p-3">
              <span class="text-[11px] font-medium text-muted-foreground">Indikator Kinerja</span>
              <p class="leading-relaxed">{{ selectedItem.indicator_name ?? 'Belum ada indikator tercantum.' }}</p>
            </div>

            <div class="neu-inset-sm flex flex-col gap-1 rounded-xl p-3">
              <span class="text-[11px] font-medium text-muted-foreground">Keterangan / Kinerja</span>
              <p class="leading-relaxed">{{ selectedItem.performance_desc ?? '—' }}</p>
            </div>
          </div>
        </template>
      </SheetContent>
    </Sheet>
  </ExecutiveLayout>
</template>
