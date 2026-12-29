<script setup lang="ts">
import { computed, reactive, shallowRef, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  AlertTriangleIcon,
  CheckCircle2Icon,
  CpuIcon,
  MessageSquarePlusIcon,
  RefreshCwIcon,
  SaveIcon,
  SearchIcon,
  ShieldCheckIcon,
  SlidersHorizontalIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import MotionNumber from '@/components/MotionNumber.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import RuleEngineTelemetryCockpit from '@/features/rules/components/RuleEngineTelemetryCockpit.vue';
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
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope, FindingItem, RuleDefinition } from '@/types/domain';

interface ConfidenceWeights {
  w1_completeness: number;
  w2_validity: number;
  w3_consistency: number;
  w4_freshness: number;
  penalty_high_finding: number;
  penalty_critical_finding: number;
}

const auth = useAuthStore();
const running = shallowRef(false);
const includeShadow = shallowRef(false);
const savingWeights = shallowRef(false);
const findingSearch = shallowRef('');
const severityFilter = shallowRef<'all' | 'critical' | 'high' | 'medium'>('all');
const ruleSearch = shallowRef('');
const ruleModuleFilter = shallowRef('all');

const respondOpen = shallowRef(false);
const activeFinding = shallowRef<FindingItem | null>(null);
const respondForm = reactive({
  action_type: 'clarification',
  message: '',
});

const weightsForm = reactive<ConfidenceWeights>({
  w1_completeness: 0.30,
  w2_validity: 0.30,
  w3_consistency: 0.25,
  w4_freshness: 0.15,
  penalty_high_finding: 8.0,
  penalty_critical_finding: 15.0,
});

const { data: findings, refetch: refetchFindings } = useQuery({
  queryKey: ['rule-findings', includeShadow],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<FindingItem[]>>('/findings', {
      params: { include_shadow: includeShadow.value ? 1 : 0 },
    });
    return res.data.data;
  },
});

const { data: rules, refetch: refetchRules } = useQuery({
  queryKey: ['rule-definitions'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<RuleDefinition[]>>('/rules');
    return res.data.data;
  },
});

const { data: weightsData } = useQuery({
  queryKey: ['confidence-weights'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<ConfidenceWeights>>('/settings/confidence-weights');
    return res.data.data;
  },
});

watch(
  weightsData,
  (val) => {
    if (!val) return;
    Object.assign(weightsForm, val);
  },
  { immediate: true },
);

const weightsSum = computed(
  () =>
    Number(weightsForm.w1_completeness) +
    Number(weightsForm.w2_validity) +
    Number(weightsForm.w3_consistency) +
    Number(weightsForm.w4_freshness),
);

const weightsValid = computed(() => Math.abs(weightsSum.value - 1) <= 0.001);

const kpiStats = computed(() => {
  const fList = findings.value ?? [];
  const rList = rules.value ?? [];
  const totalFindings = fList.length;
  const criticalCount = fList.filter((f) => f.severity === 'critical').length;
  const highCount = fList.filter((f) => f.severity === 'high').length;
  const clarifiedOrClosed = fList.filter((f) => f.status === 'clarified' || f.status === 'closed').length;
  const followUpPct = totalFindings > 0 ? (clarifiedOrClosed / totalFindings) * 100 : 100;

  const totalRules = rList.length;
  const activeRules = rList.filter((r) => r.is_active).length;
  const shadowRules = rList.filter((r) => r.is_shadow_mode).length;
  const activePct = totalRules > 0 ? (activeRules / totalRules) * 100 : 0;

  return {
    totalFindings,
    criticalCount,
    highCount,
    clarifiedOrClosed,
    followUpPct,
    totalRules,
    activeRules,
    shadowRules,
    activePct,
  };
});

const availableModules = computed(() => {
  const mods = new Set<string>();
  for (const r of rules.value ?? []) {
    mods.add(r.module);
  }
  return Array.from(mods).sort();
});

const filteredFindings = computed(() => {
  const q = findingSearch.value.trim().toLowerCase();
  return (findings.value ?? []).filter((f) => {
    if (severityFilter.value !== 'all' && f.severity !== severityFilter.value) return false;
    if (!q) return true;
    const code = (f.rule_definition?.code ?? '').toLowerCase();
    const agency = (f.agency?.short_name ?? '').toLowerCase();
    return (
      code.includes(q) ||
      f.title.toLowerCase().includes(q) ||
      f.recommendation.toLowerCase().includes(q) ||
      agency.includes(q)
    );
  });
});

const filteredRules = computed(() => {
  const q = ruleSearch.value.trim().toLowerCase();
  return (rules.value ?? []).filter((r) => {
    if (ruleModuleFilter.value !== 'all' && r.module !== ruleModuleFilter.value) return false;
    if (!q) return true;
    return (
      r.code.toLowerCase().includes(q) ||
      r.name.toLowerCase().includes(q) ||
      r.description.toLowerCase().includes(q)
    );
  });
});

async function runEvaluation(): Promise<void> {
  running.value = true;
  try {
    const { data } = await api.post<ApiEnvelope<{ evaluated_rules: number; findings_created: number; findings_closed: number }>>('/rules/evaluate');
    toast.success(`Evaluasi selesai: ${data.data.evaluated_rules} aturan aktif dicek (+${data.data.findings_created} baru, ${data.data.findings_closed} ditutup).`);
    await Promise.all([refetchFindings(), refetchRules()]);
  } catch {
    toast.error('Gagal menjalankan Rule Engine.');
  } finally {
    running.value = false;
  }
}

async function toggleRule(rule: RuleDefinition, field: 'is_active' | 'is_shadow_mode', checked: boolean): Promise<void> {
  try {
    await api.patch(`/rules/${rule.id}`, { [field]: checked });
    toast.success(`Aturan ${rule.code} diperbarui.`);
    await Promise.all([refetchRules(), refetchFindings()]);
  } catch {
    toast.error('Gagal mengubah konfigurasi aturan.');
  }
}

function openRespond(finding: FindingItem): void {
  activeFinding.value = finding;
  respondForm.action_type = auth.can('finding.direct') ? 'executive_directive' : 'clarification';
  respondForm.message = '';
  respondOpen.value = true;
}

async function submitResponse(): Promise<void> {
  if (!activeFinding.value) return;
  try {
    await api.post(`/findings/${activeFinding.value.id}/responses`, respondForm);
    toast.success('Tindak lanjut temuan berhasil disimpan.');
    respondOpen.value = false;
    await refetchFindings();
  } catch {
    toast.error('Gagal menyimpan tindak lanjut.');
  }
}

async function saveConfidenceWeights(): Promise<void> {
  if (!weightsValid.value) {
    toast.error('Total w1 + w2 + w3 + w4 harus sama dengan 1.00.');
    return;
  }
  savingWeights.value = true;
  try {
    await api.patch('/settings/confidence-weights', weightsForm);
    toast.success('Bobot Skor Kepercayaan Data berhasil dikalibrasi.');
  } catch {
    toast.error('Gagal menyimpan bobot. Pastikan w1+w2+w3+w4 = 1.00.');
  } finally {
    savingWeights.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <!-- Header -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Analisis &amp; Rekomendasi (Rule-Based)</h1>
          <p class="text-xs text-muted-foreground">
            Mesin aturan deterministik (33/33 aturan aktif) dengan Shadow Mode &amp; kalibrasi Skor Kepercayaan Bappeda
          </p>
        </div>
        <Button size="sm" class="rounded-xl shadow-md" :disabled="running" @click="runEvaluation">
          <RefreshCwIcon data-icon="inline-start" :class="{ 'animate-spin': running }" />
          <span>Jalankan 33 Aturan</span>
        </Button>
      </div>

      <!-- 4 Compact Neumorphic KPI Cards -->
      <div class="grid gap-2.5 md:grid-cols-2 lg:grid-cols-4">
        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Temuan Aktif</span>
            <div
              class="neu-inset-sm flex size-7 items-center justify-center rounded-lg"
              :class="kpiStats.totalFindings > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-foreground'"
            >
              <AlertTriangleIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="kpiStats.totalFindings" />
            </span>
            <div class="flex flex-wrap gap-1">
              <Badge variant="destructive" class="px-1.5 py-0 text-[10px]">
                Kritis: {{ kpiStats.criticalCount }}
              </Badge>
              <Badge variant="secondary" class="neu-inset-sm border-0 px-1.5 py-0 text-[10px]">
                Tinggi: {{ kpiStats.highCount }}
              </Badge>
            </div>
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            Diurutkan berdasarkan skor dampak tertinggi
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Aturan Aktif &amp; Shadow</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-indigo-600 dark:text-indigo-400">
              <CpuIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline gap-1.5 font-mono text-lg font-bold tabular-nums">
            <MotionNumber :value="kpiStats.activeRules" />
            <span class="text-xs font-normal text-muted-foreground">/ {{ kpiStats.totalRules }} aturan</span>
          </div>
          <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-emerald-500 transition-all duration-700 ease-out"
              :style="{ width: `${Math.min(100, kpiStats.activePct)}%` }"
            />
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            {{ kpiStats.shadowRules }} aturan berjalan di Shadow Mode
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Tindak Lanjut Temuan</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-emerald-600 dark:text-emerald-400">
              <CheckCircle2Icon class="size-3.5" />
            </div>
          </div>
          <div class="font-mono text-lg font-bold tabular-nums">
            <MotionNumber :value="kpiStats.followUpPct" :decimals="1" suffix="%" />
          </div>
          <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-emerald-500 transition-all duration-700 ease-out"
              :style="{ width: `${Math.min(100, kpiStats.followUpPct)}%` }"
            />
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            {{ kpiStats.clarifiedOrClosed }} dari {{ kpiStats.totalFindings }} temuan telah ditanggapi
          </p>
        </div>

        <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-medium text-muted-foreground">Kalibrasi Bobot (W1–W4)</span>
            <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-foreground">
              <ShieldCheckIcon class="size-3.5" />
            </div>
          </div>
          <div class="flex items-baseline justify-between gap-2">
            <span class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="weightsSum" :decimals="2" />
              <span class="text-xs font-normal text-muted-foreground">/ 1.00</span>
            </span>
            <Badge
              :variant="weightsValid ? 'secondary' : 'destructive'"
              class="px-1.5 py-0 text-[10px]"
              :class="weightsValid ? 'neu-inset-sm border-0 text-emerald-700 dark:text-emerald-300' : ''"
            >
              {{ weightsValid ? 'Seimbang' : 'Harus = 1.00' }}
            </Badge>
          </div>
          <p class="text-[11px] leading-tight text-muted-foreground">
            Penalti High -{{ weightsForm.penalty_high_finding }} · Critical -{{ weightsForm.penalty_critical_finding }}
          </p>
        </div>
      </div>

      <!-- Telemetry Cockpit -->
      <RuleEngineTelemetryCockpit :findings="findings ?? []" :rules="rules ?? []" />

      <Tabs default-value="findings" class="flex min-w-0 flex-col gap-3">
        <TabsList class="w-fit">
          <TabsTrigger value="findings">Temuan &amp; Rekomendasi ({{ findings?.length ?? 0 }})</TabsTrigger>
          <TabsTrigger value="catalog">Katalog 33 Aturan ({{ rules?.length ?? 0 }})</TabsTrigger>
          <TabsTrigger value="weights">Kalibrasi Skor Kepercayaan</TabsTrigger>
        </TabsList>

        <TabsContent value="findings" class="min-w-0">
          <Card size="sm" class="gap-3 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle class="text-base">Daftar Temuan Otomatis &amp; Rekomendasi Tindakan</CardTitle>
                <CardDescription class="text-xs">Diurutkan berdasarkan skor dampak tertinggi; temuan otomatis ditutup bila kondisi pulih</CardDescription>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-48">
                  <SearchIcon class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                  <Input
                    v-model="findingSearch"
                    placeholder="Cari kode, OPD, temuan..."
                    class="h-7 pl-8 text-xs"
                  />
                </div>
                <div class="neu-inset-sm flex items-center gap-1 rounded-xl p-0.5">
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="severityFilter === 'all' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
                    @click="severityFilter = 'all'"
                  >
                    Semua
                  </button>
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="severityFilter === 'critical' ? 'neu-surface-sm text-rose-600 dark:text-rose-400' : 'text-muted-foreground hover:text-foreground'"
                    @click="severityFilter = 'critical'"
                  >
                    Kritis
                  </button>
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="severityFilter === 'high' ? 'neu-surface-sm text-amber-600 dark:text-amber-400' : 'text-muted-foreground hover:text-foreground'"
                    @click="severityFilter = 'high'"
                  >
                    Tinggi
                  </button>
                  <button
                    type="button"
                    class="rounded-lg px-2 py-0.5 text-[11px] font-medium transition-all"
                    :class="severityFilter === 'medium' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
                    @click="severityFilter = 'medium'"
                  >
                    Sedang
                  </button>
                </div>
                <label class="neu-inset-sm flex cursor-pointer items-center gap-1.5 rounded-xl px-2.5 py-1 text-[11px]">
                  <span>Shadow</span>
                  <Switch v-model="includeShadow" size="sm" />
                </label>
              </div>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow class="border-border/40 hover:bg-transparent">
                      <TableHead class="w-24">Aturan</TableHead>
                      <TableHead>Temuan &amp; Rekomendasi</TableHead>
                      <TableHead class="w-28">OPD</TableHead>
                      <TableHead class="w-24">Severity</TableHead>
                      <TableHead class="w-24">Status</TableHead>
                      <TableHead class="w-32 text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-if="filteredFindings.length === 0">
                      <TableCell colspan="6" class="py-8 text-center text-xs text-muted-foreground">
                        Tidak ada temuan yang sesuai dengan filter pencarian saat ini.
                      </TableCell>
                    </TableRow>
                    <TableRow
                      v-for="f in filteredFindings"
                      :key="f.id"
                      class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                    >
                      <TableCell class="py-2 align-top">
                        <Badge variant="outline" class="neu-surface-sm border-0 font-mono text-[11px]">
                          {{ f.rule_definition?.code }}
                        </Badge>
                      </TableCell>
                      <TableCell class="whitespace-normal py-2">
                        <div class="flex flex-col gap-0.5">
                          <span class="text-xs font-medium leading-snug">{{ f.title }}</span>
                          <span class="text-[11px] leading-snug text-muted-foreground">Rekomendasi: {{ f.recommendation }}</span>
                        </div>
                      </TableCell>
                      <TableCell class="py-2 align-top">
                        <Badge variant="outline" class="neu-inset-sm border-0 text-[11px]">
                          {{ f.agency?.short_name ?? 'Lintas OPD' }}
                        </Badge>
                      </TableCell>
                      <TableCell class="py-2 align-top"><StatusBadge :status="f.severity" kind="severity" /></TableCell>
                      <TableCell class="py-2 align-top">
                        <Badge :variant="f.status === 'shadow' ? 'outline' : 'secondary'" class="text-[11px]">{{ f.status }}</Badge>
                      </TableCell>
                      <TableCell class="py-2 text-right align-top">
                        <Button size="xs" variant="outline" class="rounded-lg" @click="openRespond(f)">
                          <MessageSquarePlusIcon data-icon="inline-start" />
                          <span>Tindak Lanjut</span>
                        </Button>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="catalog" class="min-w-0">
          <Card size="sm" class="gap-3 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle class="text-base">Konfigurasi Katalog 33 Aturan</CardTitle>
                <CardDescription class="text-xs">Aktifkan Shadow Mode untuk menguji aturan selama 1 triwulan tanpa memengaruhi skor eksekutif</CardDescription>
              </div>
              <div class="flex flex-wrap items-center gap-2">
                <div class="relative w-48">
                  <SearchIcon class="pointer-events-none absolute top-1/2 left-2.5 size-3.5 -translate-y-1/2 text-muted-foreground" />
                  <Input
                    v-model="ruleSearch"
                    placeholder="Cari kode atau aturan..."
                    class="h-7 pl-8 text-xs"
                  />
                </div>
                <Select v-model="ruleModuleFilter">
                  <SelectTrigger class="h-7 w-36 text-xs">
                    <SelectValue placeholder="Semua Modul" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="all">Semua Modul</SelectItem>
                      <SelectItem v-for="mod in availableModules" :key="mod" :value="mod">
                        {{ mod.toUpperCase() }}
                      </SelectItem>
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
                      <TableHead class="w-24">Kode</TableHead>
                      <TableHead class="w-28">Modul</TableHead>
                      <TableHead>Aturan &amp; Deskripsi</TableHead>
                      <TableHead class="w-24">Severity</TableHead>
                      <TableHead class="w-20 text-right">Temuan</TableHead>
                      <TableHead class="w-20 text-center">Shadow</TableHead>
                      <TableHead class="w-20 text-right">Aktif</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-if="filteredRules.length === 0">
                      <TableCell colspan="7" class="py-8 text-center text-xs text-muted-foreground">
                        Tidak ada aturan yang sesuai dengan filter.
                      </TableCell>
                    </TableRow>
                    <TableRow
                      v-for="rule in filteredRules"
                      :key="rule.id"
                      class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                    >
                      <TableCell class="py-2 font-mono text-xs font-semibold">{{ rule.code }}</TableCell>
                      <TableCell class="py-2">
                        <Badge variant="outline" class="neu-surface-sm border-0 text-[10px] uppercase">{{ rule.module }}</Badge>
                      </TableCell>
                      <TableCell class="whitespace-normal py-2">
                        <div class="flex flex-col gap-0.5">
                          <span class="text-xs font-medium">{{ rule.name }}</span>
                          <span class="text-[11px] text-muted-foreground">{{ rule.description }}</span>
                        </div>
                      </TableCell>
                      <TableCell class="py-2"><StatusBadge :status="rule.severity" kind="severity" /></TableCell>
                      <TableCell class="py-2 text-right font-mono text-xs font-semibold tabular-nums">{{ rule.findings_count ?? 0 }}</TableCell>
                      <TableCell class="py-2 text-center">
                        <Switch
                          size="sm"
                          :model-value="rule.is_shadow_mode"
                          :disabled="!auth.can('rule.configure')"
                          @update:model-value="(val: boolean) => toggleRule(rule, 'is_shadow_mode', val)"
                        />
                      </TableCell>
                      <TableCell class="py-2 text-right">
                        <Switch
                          size="sm"
                          :model-value="rule.is_active"
                          :disabled="!auth.can('rule.configure')"
                          @update:model-value="(val: boolean) => toggleRule(rule, 'is_active', val)"
                        />
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="weights" class="min-w-0">
          <Card size="sm" class="gap-3 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2">
              <div>
                <CardTitle class="flex items-center gap-2 text-base">
                  <SlidersHorizontalIcon class="size-4" />
                  <span>Kalibrasi Bobot Skor Kepercayaan Data (0–100)</span>
                </CardTitle>
                <CardDescription class="text-xs">
                  Total w1 + w2 + w3 + w4 harus sama dengan 1.00 (Saat ini: {{ weightsSum.toFixed(2) }})
                </CardDescription>
              </div>
              <Badge
                :variant="weightsValid ? 'secondary' : 'destructive'"
                class="font-mono text-xs"
              >
                {{ weightsValid ? 'Valid · 1.00' : `Selisih ${(weightsSum - 1).toFixed(2)}` }}
              </Badge>
            </CardHeader>
            <CardContent class="flex flex-col gap-3">
              <!-- Visual 4-Segment Weight Distribution Bar -->
              <div class="neu-inset flex max-w-2xl flex-col gap-1.5 rounded-xl p-3">
                <div class="flex items-center justify-between text-xs text-muted-foreground">
                  <span>Proporsi Komponen Skor Kepercayaan</span>
                  <span class="font-mono">{{ (weightsSum * 100).toFixed(0) }}%</span>
                </div>
                <div class="neu-inset-sm flex h-2.5 w-full overflow-hidden rounded-full p-[2px]">
                  <div
                    class="h-full bg-cyan-500 transition-all duration-300"
                    :style="{ width: `${Math.max(0, weightsForm.w1_completeness * 100)}%` }"
                    title="w1 Kelengkapan Bukti"
                  />
                  <div
                    class="h-full bg-emerald-500 transition-all duration-300"
                    :style="{ width: `${Math.max(0, weightsForm.w2_validity * 100)}%` }"
                    title="w2 Validitas"
                  />
                  <div
                    class="h-full bg-indigo-500 transition-all duration-300"
                    :style="{ width: `${Math.max(0, weightsForm.w3_consistency * 100)}%` }"
                    title="w3 Konsistensi"
                  />
                  <div
                    class="h-full bg-amber-500 transition-all duration-300"
                    :style="{ width: `${Math.max(0, weightsForm.w4_freshness * 100)}%` }"
                    title="w4 Kesegaran Data"
                  />
                </div>
                <div class="flex flex-wrap gap-3 text-[11px] text-muted-foreground">
                  <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-cyan-500" /> w1 Kelengkapan</span>
                  <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-emerald-500" /> w2 Validitas</span>
                  <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-indigo-500" /> w3 Konsistensi</span>
                  <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-amber-500" /> w4 Kesegaran</span>
                </div>
              </div>

              <form class="flex max-w-2xl flex-col gap-3" @submit.prevent="saveConfidenceWeights">
                <FieldGroup>
                  <div class="grid gap-3 sm:grid-cols-2">
                    <Field>
                      <FieldLabel for="w1">w1 Kelengkapan Bukti</FieldLabel>
                      <Input id="w1" v-model.number="weightsForm.w1_completeness" type="number" step="0.05" min="0" max="1" />
                    </Field>
                    <Field>
                      <FieldLabel for="w2">w2 Validitas &amp; Status Akhir</FieldLabel>
                      <Input id="w2" v-model.number="weightsForm.w2_validity" type="number" step="0.05" min="0" max="1" />
                    </Field>
                    <Field>
                      <FieldLabel for="w3">w3 Konsistensi Klaim vs Fakta</FieldLabel>
                      <Input id="w3" v-model.number="weightsForm.w3_consistency" type="number" step="0.05" min="0" max="1" />
                    </Field>
                    <Field>
                      <FieldLabel for="w4">w4 Kesegaran Data</FieldLabel>
                      <Input id="w4" v-model.number="weightsForm.w4_freshness" type="number" step="0.05" min="0" max="1" />
                    </Field>
                    <Field>
                      <FieldLabel for="ph">Penalti Temuan High</FieldLabel>
                      <Input id="ph" v-model.number="weightsForm.penalty_high_finding" type="number" step="0.5" min="0" max="50" />
                    </Field>
                    <Field>
                      <FieldLabel for="pc">Penalti Temuan Critical</FieldLabel>
                      <Input id="pc" v-model.number="weightsForm.penalty_critical_finding" type="number" step="0.5" min="0" max="50" />
                    </Field>
                  </div>
                </FieldGroup>
                <div>
                  <Button type="submit" size="sm" :disabled="savingWeights || !weightsValid || !auth.can('rule.configure')">
                    <SaveIcon data-icon="inline-start" />
                    <span>Simpan Kalibrasi Bobot</span>
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>

    <Dialog v-model:open="respondOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Tindak Lanjut Temuan Rule Engine</DialogTitle>
          <DialogDescription>{{ activeFinding?.title }}</DialogDescription>
        </DialogHeader>
        <div v-if="activeFinding" class="neu-inset flex flex-col gap-1.5 rounded-xl p-3 text-xs">
          <div class="flex items-center justify-between gap-2">
            <span class="font-mono font-semibold text-foreground">
              {{ activeFinding.rule_definition?.code }} · {{ activeFinding.agency?.short_name ?? 'Lintas OPD' }}
            </span>
            <StatusBadge :status="activeFinding.severity" kind="severity" />
          </div>
          <span class="text-muted-foreground">Rekomendasi: {{ activeFinding.recommendation }}</span>
        </div>
        <form class="flex flex-col gap-4" @submit.prevent="submitResponse">
          <FieldGroup>
            <Field>
              <FieldLabel for="resp-type">Jenis Tindak Lanjut</FieldLabel>
              <Select v-model="respondForm.action_type">
                <SelectTrigger id="resp-type"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="clarification">Klarifikasi OPD</SelectItem>
                    <SelectItem value="validation_approve">Validasi &amp; Tutup Temuan</SelectItem>
                    <SelectItem value="validation_reject">Tolak &amp; Eskalasi</SelectItem>
                    <SelectItem value="executive_directive">Arahan Pimpinan (Wali Kota/Sekda)</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="resp-msg">Pesan / Catatan</FieldLabel>
              <Textarea id="resp-msg" v-model="respondForm.message" rows="3" required />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit">Kirim Tindak Lanjut</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </ExecutiveLayout>
</template>
