<script setup lang="ts">
import { shallowRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  AlertTriangleIcon,
  ArrowRightIcon,
  CheckCircle2Icon,
  DatabaseIcon,
  MapIcon,
  RefreshCwIcon,
  ShieldAlertIcon,
  ShieldCheckIcon,
  TrendingUpIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import MotionNumber from '@/components/MotionNumber.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import DashboardMiniMap from '@/features/dashboard/components/DashboardMiniMap.vue';
import DashboardTelemetryCockpit from '@/features/dashboard/components/DashboardTelemetryCockpit.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { api } from '@/lib/api';
import { formatCurrencyIdr, formatDateId, formatPercent } from '@/lib/formatters';
import type { ApiEnvelope, DashboardSummary } from '@/types/domain';

const evaluating = shallowRef(false);
const refreshing = shallowRef(false);

const { data: summary, isPending, refetch } = useQuery({
  queryKey: ['dashboard-summary', 2026],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<DashboardSummary>>('/dashboard/summary', {
      params: { fiscal_year: 2026 },
    });
    return data.data;
  },
});

async function refreshDashboard(): Promise<void> {
  refreshing.value = true;
  try {
    await api.get<ApiEnvelope<DashboardSummary>>('/dashboard/summary', {
      params: { fiscal_year: 2026, refresh: 1 },
    });
    await refetch();
    toast.success('Ringkasan dashboard diperbarui dari data terkini.');
  } catch {
    toast.error('Gagal menyegarkan cache dashboard.');
  } finally {
    refreshing.value = false;
  }
}

async function runRuleEvaluation(): Promise<void> {
  evaluating.value = true;
  try {
    const { data } = await api.post<ApiEnvelope<{ evaluated_rules: number; findings_created: number; findings_closed: number }>>('/rules/evaluate');
    toast.success(`Evaluasi ${data.data.evaluated_rules} aturan selesai (+${data.data.findings_created} temuan baru, ${data.data.findings_closed} ditutup).`);
    await refetch();
  } catch {
    toast.error('Gagal menjalankan evaluasi aturan.');
  } finally {
    evaluating.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Dashboard Eksekutif Wali Kota</h1>
          <p class="text-xs text-muted-foreground">
            Perbandingan Klaim Laporan OPD vs Fakta Terverifikasi Tim Khusus — Tahun Anggaran 2026
            <span v-if="summary?.generated_at" class="ml-1 font-mono text-[11px]">
              (Diperbarui {{ formatDateId(summary.generated_at) }})
            </span>
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <Button size="sm" variant="ghost" class="neu-btn rounded-xl text-foreground" :disabled="refreshing" @click="refreshDashboard">
            <RefreshCwIcon data-icon="inline-start" :class="{ 'animate-spin': refreshing }" />
            <span>Segarkan</span>
          </Button>
          <Button size="sm" variant="outline" class="neu-btn rounded-xl text-foreground" :disabled="evaluating" @click="runRuleEvaluation">
            <RefreshCwIcon data-icon="inline-start" :class="{ 'animate-spin': evaluating }" />
            <span>Evaluasi 33 Aturan</span>
          </Button>
          <Button size="sm" as-child class="rounded-xl shadow-md">
            <RouterLink to="/progul">
              <span>Detail Progul</span>
              <ArrowRightIcon data-icon="inline-end" />
            </RouterLink>
          </Button>
        </div>
      </div>

      <div v-if="isPending" class="flex flex-col gap-3">
        <div class="grid gap-2.5 md:grid-cols-2 lg:grid-cols-4">
          <Skeleton v-for="n in 4" :key="n" class="neu-surface h-24 w-full rounded-xl" />
        </div>
        <Skeleton class="neu-surface h-64 w-full rounded-2xl" />
      </div>

      <template v-else-if="summary">
        <!-- City KPI Cards (Neumorphic Compact) -->
        <div class="grid gap-2.5 md:grid-cols-2 lg:grid-cols-4">
          <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-medium text-muted-foreground">Klaim vs Fakta Progul</span>
              <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-foreground">
                <ShieldCheckIcon class="size-3.5" />
              </div>
            </div>
            <div class="flex items-baseline gap-2">
              <span class="font-mono text-lg font-bold tabular-nums">
                <MotionNumber :value="summary.city_kpis.avg_verified_progress_pct" :decimals="1" suffix="%" />
              </span>
              <span class="text-[11px] text-muted-foreground">
                vs klaim {{ formatPercent(summary.city_kpis.avg_reported_progress_pct) }}
              </span>
            </div>
            <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
              <div
                class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-emerald-500 transition-all duration-700 ease-out"
                :style="{ width: `${Math.min(100, summary.city_kpis.avg_verified_progress_pct)}%` }"
              />
            </div>
            <p class="text-[11px] leading-tight text-muted-foreground">
              Gap Verifikasi: <strong class="font-mono text-foreground">{{ formatPercent(summary.city_kpis.verification_gap_pct) }}</strong>
            </p>
          </div>

          <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-medium text-muted-foreground">Skor Kepercayaan Data</span>
              <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-foreground">
                <CheckCircle2Icon class="size-3.5" />
              </div>
            </div>
            <div class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="summary.city_kpis.city_confidence_score" :decimals="1" />
              <span class="text-xs font-normal text-muted-foreground">/ 100</span>
            </div>
            <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
              <div
                class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-400 transition-all duration-700 ease-out"
                :style="{ width: `${Math.min(100, summary.city_kpis.city_confidence_score)}%` }"
              />
            </div>
            <p class="text-[11px] leading-tight text-muted-foreground">
              {{ summary.city_kpis.active_progul }} dari {{ summary.city_kpis.total_progul }} Progul aktif
            </p>
          </div>

          <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-medium text-muted-foreground">Serapan APBD (Sub Kegiatan)</span>
              <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-foreground">
                <TrendingUpIcon class="size-3.5" />
              </div>
            </div>
            <div class="font-mono text-lg font-bold tabular-nums">
              <MotionNumber :value="summary.city_kpis.apbd_absorption_pct" :decimals="1" suffix="%" />
            </div>
            <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full p-[1px]">
              <div
                class="h-full rounded-full bg-gradient-to-r from-indigo-500 to-violet-500 transition-all duration-700 ease-out"
                :style="{ width: `${Math.min(100, summary.city_kpis.apbd_absorption_pct)}%` }"
              />
            </div>
            <p class="text-[11px] leading-tight text-muted-foreground tabular-nums">
              {{ formatCurrencyIdr(summary.city_kpis.apbd_budget_realized) }} / {{ formatCurrencyIdr(summary.city_kpis.apbd_budget_ceiling) }}
            </p>
          </div>

          <div class="neu-surface flex flex-col gap-1.5 rounded-xl p-3">
            <div class="flex items-center justify-between gap-2">
              <span class="text-xs font-medium text-muted-foreground">Temuan Rule Engine Aktif</span>
              <div
                class="neu-inset-sm flex size-7 items-center justify-center rounded-lg"
                :class="summary.city_kpis.open_findings_total > 0 ? 'text-destructive' : 'text-foreground'"
              >
                <AlertTriangleIcon class="size-3.5" />
              </div>
            </div>
            <div class="flex items-baseline justify-between gap-2">
              <span class="font-mono text-lg font-bold tabular-nums">
                <MotionNumber :value="summary.city_kpis.open_findings_total" />
              </span>
              <div class="flex flex-wrap gap-1">
                <Badge variant="destructive" class="px-1.5 py-0 text-[10px]">
                  Kritis: {{ summary.city_kpis.open_findings_critical }}
                </Badge>
                <Badge variant="secondary" class="neu-inset-sm px-1.5 py-0 text-[10px]">
                  Tinggi: {{ summary.city_kpis.open_findings_high }}
                </Badge>
              </div>
            </div>
            <p class="text-[11px] leading-tight text-muted-foreground">
              Kunjungan Tim Khusus: {{ summary.field_visit_stats.completed }}/{{ summary.field_visit_stats.total }} selesai
            </p>
          </div>
        </div>

        <!-- Futuristic Telemetry Cockpit (Neumorphic) -->
        <DashboardTelemetryCockpit :summary="summary" />

        <!-- Mini Map & Priority Findings -->
        <div class="grid gap-4 lg:grid-cols-12">
          <div class="neu-surface flex flex-col gap-3 rounded-2xl p-4 lg:col-span-7">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 class="flex items-center gap-2 text-sm font-semibold">
                  <MapIcon class="size-4 text-cyan-600 dark:text-cyan-400" />
                  <span>Peta Strategis Ringkas Kota Padang</span>
                </h3>
                <p class="text-xs text-muted-foreground">Filter layer spasial, klik marker, atau pilih titik cepat untuk zoom ke lokasi</p>
              </div>
              <Button as-child size="xs" variant="outline" class="neu-btn rounded-lg text-foreground">
                <RouterLink to="/gis">
                  <span>Buka GIS</span>
                  <ArrowRightIcon data-icon="inline-end" />
                </RouterLink>
              </Button>
            </div>
            <div class="neu-inset overflow-hidden rounded-xl p-1.5">
              <DashboardMiniMap :points="Array.isArray(summary.map_points) ? summary.map_points : []" />
            </div>
          </div>

          <div class="neu-surface flex flex-col gap-3 rounded-2xl p-4 lg:col-span-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h3 class="flex items-center gap-2 text-sm font-semibold">
                  <ShieldAlertIcon class="size-4 text-rose-600 dark:text-rose-400" />
                  <span>Butuh Perhatian Pimpinan</span>
                </h3>
                <p class="text-xs text-muted-foreground">Temuan prioritas diurutkan berdasarkan skor dampak</p>
              </div>
              <Button as-child size="xs" variant="outline" class="neu-btn rounded-lg text-foreground">
                <RouterLink to="/analisis">
                  <span>Semua Temuan</span>
                  <ArrowRightIcon data-icon="inline-end" />
                </RouterLink>
              </Button>
            </div>
            <div class="flex flex-col gap-2">
              <div
                v-if="!summary.attention_findings?.length"
                class="neu-inset rounded-xl py-6 text-center text-xs text-muted-foreground"
              >
                Tidak ada temuan terbuka berprioritas tinggi saat ini.
              </div>
              <div
                v-for="finding in (Array.isArray(summary.attention_findings) ? summary.attention_findings : []).slice(0, 4)"
                :key="finding.id"
                class="neu-inset-sm flex flex-col gap-1 rounded-xl border-l-3 px-3 py-2"
                :class="
                  finding.severity === 'critical' || finding.severity === 'high'
                    ? 'border-l-rose-500'
                    : 'border-l-amber-500'
                "
              >
                <div class="flex items-center justify-between gap-2 text-xs">
                  <span class="truncate font-mono text-[11px] font-semibold">{{ finding.rule_code }} · {{ finding.agency ?? 'Lintas OPD' }}</span>
                  <StatusBadge :status="finding.severity" kind="severity" />
                </div>
                <span class="text-xs font-medium leading-snug text-foreground">{{ finding.title }}</span>
                <span class="text-[11px] leading-snug text-muted-foreground">Rekomendasi: {{ finding.recommendation }}</span>
              </div>
            </div>
          </div>
        </div>

        <!-- Progul Comparison Table -->
        <div class="neu-surface flex flex-col gap-3 rounded-2xl p-4">
          <div>
            <h3 class="text-sm font-semibold">Ringkasan Status Verifikasi Program Unggulan</h3>
            <p class="text-xs text-muted-foreground">Klik nama Progul untuk drill-down hingga Renaksi, Indikator IKM, dan Bukti Spatie MediaLibrary</p>
          </div>
          <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
            <Table>
              <TableHeader>
                <TableRow class="border-border/40 hover:bg-transparent">
                  <TableHead>Program Unggulan</TableHead>
                  <TableHead>OPD Pengampu</TableHead>
                  <TableHead class="text-right">Dilaporkan</TableHead>
                  <TableHead class="w-40 text-right">Terverifikasi</TableHead>
                  <TableHead class="text-right">Gap</TableHead>
                  <TableHead class="text-right">Kepercayaan</TableHead>
                  <TableHead>Status Fakta</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow
                  v-for="prog in Array.isArray(summary.progul_comparison) ? summary.progul_comparison : []"
                  :key="prog.id"
                  class="border-border/30 transition-colors hover:bg-foreground/[0.03]"
                >
                  <TableCell class="whitespace-normal font-medium">
                    <RouterLink :to="`/progul/${prog.id}`" class="hover:underline">
                      <div class="flex flex-col">
                        <span class="text-xs font-semibold">{{ prog.name }}</span>
                        <span class="font-mono text-[11px] text-muted-foreground">
                          {{ prog.code }} · {{ formatCurrencyIdr(prog.budget_ceiling) }}
                        </span>
                      </div>
                    </RouterLink>
                  </TableCell>
                  <TableCell>
                    <Badge variant="outline" class="neu-surface-sm border-0 px-1.5 py-0 text-[10px]">{{ prog.agency ?? '—' }}</Badge>
                  </TableCell>
                  <TableCell class="text-right font-mono text-xs tabular-nums">{{ formatPercent(prog.reported_progress_pct) }}</TableCell>
                  <TableCell class="text-right">
                    <div class="flex flex-col items-end gap-1">
                      <span class="font-mono text-xs font-semibold text-emerald-600 tabular-nums dark:text-emerald-400">
                        {{ formatPercent(prog.verified_progress_pct) }}
                      </span>
                      <div class="neu-inset-sm h-1.5 w-24 overflow-hidden rounded-full p-[1px]">
                        <div
                          class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-emerald-500"
                          :style="{ width: `${Math.min(100, prog.verified_progress_pct)}%` }"
                        />
                      </div>
                    </div>
                  </TableCell>
                  <TableCell class="text-right">
                    <Badge :variant="prog.verification_gap_pct > 15 ? 'destructive' : 'secondary'" class="px-1.5 py-0 font-mono text-[10px]">
                      {{ formatPercent(prog.verification_gap_pct) }}
                    </Badge>
                  </TableCell>
                  <TableCell class="text-right font-mono text-xs tabular-nums">{{ prog.confidence_score.toFixed(1) }}</TableCell>
                  <TableCell>
                    <StatusBadge :status="prog.verification_status" />
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>
        </div>

        <!-- Data Freshness Strip -->
        <div v-if="Array.isArray(summary.data_freshness) && summary.data_freshness.length > 0" class="neu-surface flex flex-col gap-3 rounded-2xl p-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h3 class="flex items-center gap-2 text-sm font-semibold">
                <DatabaseIcon class="size-4 text-muted-foreground" />
                <span>Kesegaran Sumber Data (Hybrid Ingest)</span>
              </h3>
              <p class="text-xs text-muted-foreground">Status sinkronisasi kanal manual, import CSV/Excel, dan API eksternal</p>
            </div>
            <Button as-child size="xs" variant="outline" class="neu-btn rounded-lg text-foreground">
              <RouterLink to="/integrasi">
                <span>Kelola Integrasi</span>
                <ArrowRightIcon data-icon="inline-end" />
              </RouterLink>
            </Button>
          </div>
          <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
            <div
              v-for="src in summary.data_freshness"
              :key="src.id"
              class="neu-surface-sm flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs"
            >
              <div class="flex min-w-0 flex-col">
                <span class="truncate font-semibold">{{ src.name }}</span>
                <span class="font-mono text-[10px] text-muted-foreground">
                  {{ src.active_channel.toUpperCase() }} · SLA {{ src.freshness_sla_hours }}j
                </span>
              </div>
              <Badge :variant="src.is_stale ? 'destructive' : 'secondary'" class="shrink-0 px-1.5 py-0 text-[10px]">
                {{ src.is_stale ? 'Perlu Sinkron' : 'Segar' }}
              </Badge>
            </div>
          </div>
        </div>
      </template>
    </div>
  </ExecutiveLayout>
</template>
