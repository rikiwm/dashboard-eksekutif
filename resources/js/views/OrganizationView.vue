<script setup lang="ts">
import { computed, reactive, ref, shallowRef, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  BriefcaseIcon,
  Building2Icon,
  HashIcon,
  MapPinIcon,
  PlusIcon,
  SearchIcon,
  ShieldAlertIcon,
  TargetIcon,
  UserPlusIcon,
  UsersIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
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
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { ScrollArea } from '@/components/ui/scroll-area';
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
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { api } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope } from '@/types/domain';

interface OrgUnit {
  id: string;
  code: string;
  name: string;
  type: string;
  address: string | null;
  is_blud: boolean;
}

interface OrgPosition {
  id: string;
  code: string;
  title: string;
  echelon: string | null;
  is_vacant: boolean;
  is_acting_plt: boolean;
  active_official?: { id: string; name: string; nip: string | null } | null;
}

interface OrgAgency {
  id: string;
  code: string;
  name: string;
  short_name: string;
  type: string;
  address?: string | null;
  is_blud?: boolean;
  flagship_programs_count: number;
  positions_count: number;
  units_count: number;
  positions: OrgPosition[];
  units: OrgUnit[];
}

const auth = useAuthStore();
const searchQuery = shallowRef('');
const typeFilter = shallowRef('all');
const bludOnly = shallowRef(false);
const selectedAgency = ref<OrgAgency | null>(null);
const sheetTab = shallowRef('units');
const unitSearch = shallowRef('');

watch(selectedAgency, (ag) => {
  unitSearch.value = '';
  if (!ag) return;
  sheetTab.value = (ag.units?.length ?? 0) === 0 && (ag.positions?.length ?? 0) > 0 ? 'positions' : 'units';
});

const filteredSheetUnits = computed(() => {
  const units = selectedAgency.value?.units ?? [];
  const q = unitSearch.value.trim().toLowerCase();
  if (!q) return units;
  return units.filter(
    (u) =>
      u.name.toLowerCase().includes(q)
      || u.code.toLowerCase().includes(q)
      || (u.address?.toLowerCase().includes(q) ?? false)
      || u.type.toLowerCase().includes(q),
  );
});

const selectedAgencyPltOrVacantCount = computed(() =>
  (selectedAgency.value?.positions ?? []).filter((p) => p.is_vacant || p.is_acting_plt).length,
);

function getInitials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join('')
    .toUpperCase();
}

const posDialogOpen = shallowRef(false);
const assignDialogOpen = shallowRef(false);
const activePosition = ref<OrgPosition | null>(null);

const posForm = reactive({
  code: '',
  title: '',
  echelon: 'III.a',
  is_vacant: true,
});

const officialForm = reactive({
  name: '',
  nip: '',
  email: '',
  is_acting_plt: false,
});

const { data: agencies, refetch } = useQuery({
  queryKey: ['organization-full'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<OrgAgency[]>>('/organization');
    return res.data.data;
  },
});

const stats = computed(() => {
  const list = agencies.value ?? [];
  const totalUnits = list.reduce((s, a) => s + (a.units_count ?? 0), 0);
  const kelurahanCount = list.reduce(
    (s, a) => s + (a.units ?? []).filter((u) => u.type === 'kelurahan').length,
    0,
  );
  const healthCount = list.reduce(
    (s, a) => s + (a.units ?? []).filter((u) => u.type === 'puskesmas' || u.type === 'rsud').length,
    0,
  );
  const pltOrVacant = list.reduce(
    (s, a) => s + (a.positions ?? []).filter((p) => p.is_vacant || p.is_acting_plt).length,
    0,
  );
  return { totalOpd: list.length, totalUnits, kelurahanCount, healthCount, pltOrVacant };
});

const filteredAgencies = computed(() => {
  const list = agencies.value ?? [];
  const q = searchQuery.value.trim().toLowerCase();
  return list.filter((ag) => {
    if (typeFilter.value !== 'all' && ag.type !== typeFilter.value) return false;
    if (bludOnly.value && !ag.is_blud) return false;
    if (!q) return true;
    return (
      ag.name.toLowerCase().includes(q) ||
      ag.short_name.toLowerCase().includes(q) ||
      ag.code.toLowerCase().includes(q) ||
      (ag.units ?? []).some((u) => u.name.toLowerCase().includes(q))
    );
  });
});

async function createPosition(): Promise<void> {
  if (!selectedAgency.value) return;
  try {
    await api.post('/organization/positions', {
      agency_id: selectedAgency.value.id,
      ...posForm,
    });
    toast.success('Jabatan baru ditambahkan.');
    posDialogOpen.value = false;
    posForm.code = '';
    posForm.title = '';
    const { data } = await refetch();
    selectedAgency.value = data?.find((a) => a.id === selectedAgency.value?.id) ?? null;
  } catch {
    toast.error('Gagal menambahkan jabatan.');
  }
}

function openAssign(pos: OrgPosition): void {
  activePosition.value = pos;
  officialForm.name = '';
  officialForm.nip = '';
  officialForm.email = '';
  officialForm.is_acting_plt = false;
  assignDialogOpen.value = true;
}

async function submitAssign(): Promise<void> {
  if (!activePosition.value) return;
  try {
    await api.post(`/organization/positions/${activePosition.value.id}/assign-official`, officialForm);
    toast.success('Pejabat berhasil ditetapkan / dimutasi.');
    assignDialogOpen.value = false;
    const { data } = await refetch();
    selectedAgency.value = data?.find((a) => a.id === selectedAgency.value?.id) ?? null;
  } catch {
    toast.error('Gagal menetapkan pejabat.');
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex flex-col gap-0.5">
      <h1 class="text-xl font-bold tracking-tight">Organisasi, Unit Kerja &amp; Pemetaan Jabatan</h1>
      <p class="text-xs text-muted-foreground">
        Master resmi 44 OPD &amp; 158 Unit Kerja Pemko Padang; akuntabilitas PIC Progul ditautkan pada jabatan (deteksi Plt/Kosong R-ORG-01)
      </p>
    </div>

    <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
      <Card size="sm" class="gap-1.5 py-2.5">
        <CardHeader class="flex flex-row items-center justify-between pb-0">
          <CardDescription class="text-xs font-medium">Total OPD Resmi</CardDescription>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-muted-foreground">
            <Building2Icon class="size-3.5" />
          </div>
        </CardHeader>
        <CardContent>
          <div class="font-mono text-lg font-bold tabular-nums">{{ stats.totalOpd }} OPD</div>
          <p class="text-[11px] text-muted-foreground">Sinkron via API Organisasi Kota Padang</p>
        </CardContent>
      </Card>
      <Card size="sm" class="gap-1.5 py-2.5">
        <CardHeader class="flex flex-row items-center justify-between pb-0">
          <CardDescription class="text-xs font-medium">Unit Kerja Terdaftar</CardDescription>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-muted-foreground">
            <MapPinIcon class="size-3.5" />
          </div>
        </CardHeader>
        <CardContent>
          <div class="font-mono text-lg font-bold tabular-nums">{{ stats.totalUnits }} Unit</div>
          <p class="text-[11px] text-muted-foreground">{{ stats.kelurahanCount }} Kelurahan · {{ stats.healthCount }} Faskes</p>
        </CardContent>
      </Card>
      <Card size="sm" class="gap-1.5 py-2.5">
        <CardHeader class="flex flex-row items-center justify-between pb-0">
          <CardDescription class="text-xs font-medium">Jabatan Kosong / Plt</CardDescription>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-destructive">
            <UsersIcon class="size-3.5" />
          </div>
        </CardHeader>
        <CardContent>
          <div class="font-mono text-lg font-bold tabular-nums">{{ stats.pltOrVacant }}</div>
          <p class="text-[11px] text-muted-foreground">Dipantau aturan R-ORG-01 (&gt; 90 hari)</p>
        </CardContent>
      </Card>
      <Card size="sm" class="gap-1.5 py-2.5">
        <CardHeader class="flex flex-row items-center justify-between pb-0">
          <CardDescription class="text-xs font-medium">Filter Aktif</CardDescription>
        </CardHeader>
        <CardContent>
          <div class="font-mono text-lg font-bold tabular-nums">{{ filteredAgencies.length }}</div>
          <p class="text-[11px] text-muted-foreground">OPD sesuai kriteria pencarian</p>
        </CardContent>
      </Card>
    </div>

    <div class="flex flex-wrap items-center gap-2.5">
      <div class="w-full sm:w-64">
        <InputGroup>
          <InputGroupAddon><SearchIcon class="size-3.5" /></InputGroupAddon>
          <InputGroupInput v-model="searchQuery" placeholder="Cari OPD, kecamatan, atau unit kerja..." class="h-8 text-xs" />
        </InputGroup>
      </div>
      <Select v-model="typeFilter">
        <SelectTrigger class="h-8 w-40 text-xs">
          <SelectValue placeholder="Jenis OPD" />
        </SelectTrigger>
        <SelectContent>
          <SelectGroup>
            <SelectItem value="all">Semua Jenis</SelectItem>
            <SelectItem value="dinas">Dinas</SelectItem>
            <SelectItem value="badan">Badan</SelectItem>
            <SelectItem value="kecamatan">Kecamatan</SelectItem>
            <SelectItem value="sekretariat">Sekretariat</SelectItem>
            <SelectItem value="inspektorat">Inspektorat</SelectItem>
            <SelectItem value="satpol_pp">Satpol PP</SelectItem>
          </SelectGroup>
        </SelectContent>
      </Select>
      <label class="neu-inset-sm flex cursor-pointer items-center gap-2 rounded-xl px-2.5 py-1 text-xs">
        <Switch v-model="bludOnly" size="sm" />
        <span>Hanya BLUD</span>
      </label>
    </div>

    <div class="grid gap-2.5 md:grid-cols-2 lg:grid-cols-3">
      <Card
        v-for="ag in filteredAgencies"
        :key="ag.id"
        size="sm"
        class="cursor-pointer gap-2 py-2.5 transition-all hover:-translate-y-0.5"
        @click="selectedAgency = ag"
      >
        <CardHeader class="pb-0">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <CardTitle class="text-sm font-semibold">{{ ag.short_name }}</CardTitle>
              <CardDescription class="line-clamp-1 text-[11px]">{{ ag.name }}</CardDescription>
            </div>
            <div class="flex shrink-0 flex-col items-end gap-1">
              <Badge variant="outline" class="neu-inset-sm border-0 px-1.5 py-0 text-[10px] uppercase">{{ ag.type }}</Badge>
              <Badge v-if="ag.is_blud" variant="secondary" class="px-1.5 py-0 text-[10px]">BLUD</Badge>
            </div>
          </div>
        </CardHeader>
        <CardContent class="flex flex-wrap items-center justify-between gap-2 font-mono text-[11px] text-muted-foreground">
          <span>{{ ag.units_count }} Unit</span>
          <span>{{ ag.positions_count }} Jabatan</span>
          <span>{{ ag.flagship_programs_count }} Progul</span>
        </CardContent>
      </Card>
    </div>

    <Sheet :open="selectedAgency !== null" @update:open="(open) => !open && (selectedAgency = null)">
      <SheetContent class="flex w-full flex-col gap-0 p-0 sm:max-w-2xl data-[side=right]:sm:max-w-2xl">
        <SheetHeader class="border-b bg-muted/20 px-6 py-5 pr-12">
          <div class="flex flex-wrap items-center gap-2">
            <Badge variant="default" class="font-semibold">{{ selectedAgency?.short_name }}</Badge>
            <Badge variant="outline" class="uppercase">{{ selectedAgency?.type }}</Badge>
            <Badge v-if="selectedAgency?.is_blud" variant="secondary">BLUD</Badge>
            <Badge
              v-if="selectedAgencyPltOrVacantCount > 0"
              variant="destructive"
              class="gap-1"
            >
              <ShieldAlertIcon class="size-3" />
              <span>{{ selectedAgencyPltOrVacantCount }} Plt / Kosong</span>
            </Badge>
          </div>
          <SheetTitle class="pt-1 text-xl leading-snug">
            {{ selectedAgency?.name }}
          </SheetTitle>
          <SheetDescription class="flex flex-col gap-1.5 pt-1 text-xs">
            <div class="flex items-center gap-1.5 text-muted-foreground">
              <HashIcon class="size-3.5 shrink-0" />
              <span class="font-mono">{{ selectedAgency?.code }}</span>
            </div>
            <div class="flex items-start gap-1.5 text-muted-foreground">
              <MapPinIcon class="mt-0.5 size-3.5 shrink-0" />
              <span class="leading-relaxed">{{ selectedAgency?.address || 'Alamat belum tercatat' }}</span>
            </div>
          </SheetDescription>

          <div class="grid grid-cols-3 gap-2.5 pt-3">
            <div class="flex items-center gap-2.5 rounded-lg border bg-background px-3 py-2">
              <div class="flex size-7 shrink-0 items-center justify-center rounded-md bg-blue-500/10 text-blue-600">
                <Building2Icon class="size-3.5" />
              </div>
              <div class="flex flex-col">
                <span class="text-sm font-bold tabular-nums leading-none">
                  {{ selectedAgency?.units?.length ?? 0 }}
                </span>
                <span class="mt-1 text-[11px] text-muted-foreground leading-none">Unit Kerja</span>
              </div>
            </div>

            <div class="flex items-center gap-2.5 rounded-lg border bg-background px-3 py-2">
              <div class="flex size-7 shrink-0 items-center justify-center rounded-md bg-amber-500/10 text-amber-600">
                <BriefcaseIcon class="size-3.5" />
              </div>
              <div class="flex flex-col">
                <span class="text-sm font-bold tabular-nums leading-none">
                  {{ selectedAgency?.positions?.length ?? 0 }}
                </span>
                <span class="mt-1 text-[11px] text-muted-foreground leading-none">Jabatan</span>
              </div>
            </div>

            <div class="flex items-center gap-2.5 rounded-lg border bg-background px-3 py-2">
              <div class="flex size-7 shrink-0 items-center justify-center rounded-md bg-emerald-500/10 text-emerald-600">
                <TargetIcon class="size-3.5" />
              </div>
              <div class="flex flex-col">
                <span class="text-sm font-bold tabular-nums leading-none">
                  {{ selectedAgency?.flagship_programs_count ?? 0 }}
                </span>
                <span class="mt-1 text-[11px] text-muted-foreground leading-none">Progul</span>
              </div>
            </div>
          </div>
        </SheetHeader>

        <Tabs v-model="sheetTab" class="flex min-h-0 flex-1 flex-col overflow-hidden">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b bg-background px-6 py-3">
            <TabsList>
              <TabsTrigger value="units">Unit Kerja ({{ selectedAgency?.units?.length ?? 0 }})</TabsTrigger>
              <TabsTrigger value="positions">Jabatan &amp; Pejabat ({{ selectedAgency?.positions?.length ?? 0 }})</TabsTrigger>
            </TabsList>

            <Button
              v-if="sheetTab === 'positions' && auth.can('organization.manage')"
              size="sm"
              @click="posDialogOpen = true"
            >
              <PlusIcon data-icon="inline-start" />
              <span>Tambah Jabatan</span>
            </Button>
          </div>

          <ScrollArea class="min-h-0 flex-1 px-6 py-4">
            <TabsContent value="units" class="mt-0 flex flex-col gap-3">
              <InputGroup v-if="(selectedAgency?.units?.length ?? 0) > 4">
                <InputGroupAddon>
                  <SearchIcon class="size-4 text-muted-foreground" />
                </InputGroupAddon>
                <InputGroupInput v-model="unitSearch" placeholder="Cari unit kerja, kode SIPD, atau alamat..." />
              </InputGroup>

              <Empty v-if="filteredSheetUnits.length === 0" class="rounded-xl border border-dashed py-10">
                <EmptyHeader>
                  <EmptyMedia variant="icon">
                    <Building2Icon />
                  </EmptyMedia>
                  <EmptyTitle>
                    {{ selectedAgency?.units?.length ? 'Unit Kerja Tidak Ditemukan' : 'Belum Ada Sub-Unit Kerja' }}
                  </EmptyTitle>
                  <EmptyDescription>
                    {{
                      selectedAgency?.units?.length
                        ? 'Ubah kata kunci pencarian untuk melihat unit kerja lainnya.'
                        : 'OPD ini belum memiliki sub-unit kerja (UPTD / Puskesmas / Kelurahan) terdaftar.'
                    }}
                  </EmptyDescription>
                </EmptyHeader>
              </Empty>

              <div v-else class="flex flex-col gap-2.5">
                <div
                  v-for="u in filteredSheetUnits"
                  :key="u.id"
                  class="flex items-start justify-between gap-4 rounded-xl border bg-card p-3.5 transition-colors hover:bg-muted/30"
                >
                  <div class="flex min-w-0 flex-1 items-start gap-3">
                    <div class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                      <Building2Icon class="size-4" />
                    </div>
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                      <span class="text-sm font-semibold leading-snug">{{ u.name }}</span>
                      <code class="w-fit rounded bg-muted px-1.5 py-0.5 font-mono text-[11px] text-muted-foreground">
                        {{ u.code }}
                      </code>
                      <div v-if="u.address" class="flex items-start gap-1.5 pt-0.5 text-xs text-muted-foreground">
                        <MapPinIcon class="mt-0.5 size-3.5 shrink-0" />
                        <span class="leading-relaxed">{{ u.address }}</span>
                      </div>
                    </div>
                  </div>
                  <div class="flex shrink-0 items-center gap-1.5">
                    <Badge variant="outline" class="uppercase">{{ u.type }}</Badge>
                    <Badge v-if="u.is_blud" variant="secondary">BLUD</Badge>
                  </div>
                </div>
              </div>
            </TabsContent>

            <TabsContent value="positions" class="mt-0 flex flex-col gap-3">
              <Empty v-if="!selectedAgency?.positions?.length" class="rounded-xl border border-dashed py-10">
                <EmptyHeader>
                  <EmptyMedia variant="icon">
                    <BriefcaseIcon />
                  </EmptyMedia>
                  <EmptyTitle>Belum Ada Jabatan Struktural</EmptyTitle>
                  <EmptyDescription>
                    Tambahkan jabatan struktural (Kadis/Kabid/Kaban) untuk menautkan akuntabilitas PIC Progul.
                  </EmptyDescription>
                </EmptyHeader>
              </Empty>

              <div v-else class="flex flex-col gap-2.5">
                <div
                  v-for="pos in selectedAgency.positions"
                  :key="pos.id"
                  class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-card p-3.5 transition-colors hover:bg-muted/30"
                >
                  <div class="flex min-w-0 flex-1 items-start gap-3">
                    <Avatar class="size-9 shrink-0 rounded-lg">
                      <AvatarFallback
                        class="rounded-lg text-xs font-semibold"
                        :class="pos.is_vacant ? 'bg-destructive/10 text-destructive' : 'bg-primary/10 text-primary'"
                      >
                        {{ pos.active_official ? getInitials(pos.active_official.name) : '?' }}
                      </AvatarFallback>
                    </Avatar>
                    <div class="flex min-w-0 flex-1 flex-col gap-1">
                      <div class="flex flex-wrap items-center gap-1.5">
                        <span class="text-sm font-semibold leading-snug">{{ pos.title }}</span>
                        <Badge v-if="pos.echelon" variant="outline" class="text-[10px]">
                          Eselon {{ pos.echelon }}
                        </Badge>
                      </div>
                      <span class="text-xs font-medium text-foreground/90">
                        {{ pos.active_official?.name ?? 'Jabatan Belum Terisi (Kosong)' }}
                      </span>
                      <div class="flex flex-wrap items-center gap-2 text-[11px] text-muted-foreground">
                        <code class="rounded bg-muted px-1 py-0.5 font-mono">{{ pos.code }}</code>
                        <span v-if="pos.active_official?.nip" class="font-mono">
                          NIP {{ pos.active_official.nip }}
                        </span>
                      </div>
                    </div>
                  </div>

                  <div class="flex shrink-0 items-center gap-2">
                    <Badge v-if="pos.is_vacant" variant="destructive">Kosong</Badge>
                    <Badge
                      v-else-if="pos.is_acting_plt"
                      variant="outline"
                      class="border-amber-500/50 bg-amber-500/10 text-amber-700"
                    >
                      Plt
                    </Badge>
                    <Badge v-else class="bg-emerald-600 text-white hover:bg-emerald-600">Definitif</Badge>

                    <Button
                      v-if="auth.can('organization.manage')"
                      size="sm"
                      variant="outline"
                      @click="openAssign(pos)"
                    >
                      <UserPlusIcon data-icon="inline-start" />
                      <span>Mutasi / Isi</span>
                    </Button>
                  </div>
                </div>
              </div>
            </TabsContent>
          </ScrollArea>
        </Tabs>
      </SheetContent>
    </Sheet>

    <Dialog v-model:open="posDialogOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Tambah Jabatan Struktural</DialogTitle>
          <DialogDescription>{{ selectedAgency?.name }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-4" @submit.prevent="createPosition">
          <FieldGroup>
            <Field>
              <FieldLabel for="pos-code">Kode Jabatan</FieldLabel>
              <Input id="pos-code" v-model="posForm.code" placeholder="KABID-01" required />
            </Field>
            <Field>
              <FieldLabel for="pos-title">Nama Jabatan</FieldLabel>
              <Input id="pos-title" v-model="posForm.title" required />
            </Field>
            <Field>
              <FieldLabel for="pos-ech">Eselon</FieldLabel>
              <Input id="pos-ech" v-model="posForm.echelon" placeholder="II.b / III.a" />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit">Simpan Jabatan</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <Dialog v-model:open="assignDialogOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Penunjukan / Mutasi Pejabat</DialogTitle>
          <DialogDescription>{{ activePosition?.title }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-4" @submit.prevent="submitAssign">
          <FieldGroup>
            <Field>
              <FieldLabel for="off-name">Nama Pejabat</FieldLabel>
              <Input id="off-name" v-model="officialForm.name" required />
            </Field>
            <Field>
              <FieldLabel for="off-nip">NIP</FieldLabel>
              <Input id="off-nip" v-model="officialForm.nip" placeholder="1978..." />
            </Field>
            <Field orientation="horizontal">
              <FieldLabel for="off-plt">Status Pelaksana Tugas (Plt)</FieldLabel>
              <Switch id="off-plt" v-model="officialForm.is_acting_plt" />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit">Tetapkan Pejabat</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </ExecutiveLayout>
</template>
