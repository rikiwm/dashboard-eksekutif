<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart, GaugeChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import {
  ActivityIcon,
  CalendarClockIcon,
  ClipboardCheckIcon,
  RadioIcon,
  ShieldCheckIcon,
  ShuffleIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTheme } from '@/composables/useTheme';
import { formatDateId } from '@/lib/formatters';
import type { EvidenceItem, FieldVisit, VerificationCycle } from '@/types/domain';

use([CanvasRenderer, BarChart, GaugeChart, GridComponent, TooltipComponent]);

const props = defineProps<{
  cycles: VerificationCycle[];
  visits: FieldVisit[];
  evidences: EvidenceItem[];
  canSample: boolean;
}>();

const emit = defineEmits<{
  (e: 'generate-sampling', cycle: VerificationCycle): void;
}>();

const { isDark } = useTheme();

const visitStats = computed(() => {
  const total = props.visits.length;
  const sesuai = props.visits.filter((v) => v.result === 'sesuai').length;
  const sebagian = props.visits.filter((v) => v.result === 'sebagian').length;
  const tidakSesuai = props.visits.filter((v) => v.result === 'tidak_sesuai').length;
  const pending = props.visits.filter((v) => v.result === 'pending').length;
  const completed = total - pending;
  const quarterly = props.visits.filter((v) => v.visit_mode !== 'dynamic').length;
  const dynamic = props.visits.filter((v) => v.visit_mode === 'dynamic').length;
  const completionPct = total > 0 ? Math.round((completed / total) * 100) : 0;

  return {
    total,
    sesuai,
    sebagian,
    tidakSesuai,
    pending,
    completed,
    quarterly,
    dynamic,
    completionPct,
  };
});

const evidenceStats = computed(() => {
  const valid = props.evidences.filter((e) => e.verification_status === 'valid').length;
  const pending = props.evidences.filter((e) => e.verification_status === 'pending').length;
  const attention = props.evidences.filter(
    (e) => e.verification_status === 'needs_clarification' || e.verification_status === 'rejected',
  ).length;
  return { valid, pending, attention };
});

const resultDistributionOption = computed(() => {
  const dark = isDark.value;
  const s = visitStats.value;

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: dark ? 'rgba(29, 33, 40, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(56, 189, 248, 0.35)' : 'rgba(14, 165, 233, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
    },
    grid: { top: 18, left: 30, right: 10, bottom: 26 },
    xAxis: {
      type: 'category',
      data: ['Sesuai', 'Sebagian', 'T. Sesuai', 'Pending'],
      axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(100, 116, 139, 0.25)' } },
      axisLabel: { color: dark ? '#cbd5e1' : '#334155', fontSize: 11 },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)', type: 'dashed' } },
      axisLabel: { color: dark ? '#94a3b8' : '#64748b', fontSize: 10 },
    },
    series: [
      {
        name: 'Jumlah Uji Petik',
        type: 'bar',
        barMaxWidth: 32,
        data: [
          {
            value: s.sesuai,
            itemStyle: { borderRadius: [5, 5, 0, 0], color: '#10b981' },
          },
          {
            value: s.sebagian,
            itemStyle: { borderRadius: [5, 5, 0, 0], color: '#f59e0b' },
          },
          {
            value: s.tidakSesuai,
            itemStyle: { borderRadius: [5, 5, 0, 0], color: '#f43f5e' },
          },
          {
            value: s.pending,
            itemStyle: { borderRadius: [5, 5, 0, 0], color: '#64748b' },
          },
        ],
      },
    ],
  };
});

const completionGaugeOption = computed(() => {
  const dark = isDark.value;
  return {
    backgroundColor: 'transparent',
    series: [
      {
        type: 'gauge',
        startAngle: 210,
        endAngle: -30,
        min: 0,
        max: 100,
        radius: '94%',
        center: ['50%', '58%'],
        progress: {
          show: true,
          width: 11,
          roundCap: true,
          itemStyle: {
            color: {
              type: 'linear',
              x: 0,
              y: 0,
              x2: 1,
              y2: 0,
              colorStops: [
                { offset: 0, color: '#06b6d4' },
                { offset: 1, color: '#10b981' },
              ],
            },
          },
        },
        pointer: { show: false },
        axisLine: {
          roundCap: true,
          lineStyle: {
            width: 11,
            color: [[1, dark ? 'rgba(148, 163, 184, 0.16)' : 'rgba(148, 163, 184, 0.24)']],
          },
        },
        axisTick: { show: false },
        splitLine: { show: false },
        axisLabel: { show: false },
        title: {
          offsetCenter: [0, '26%'],
          fontSize: 10,
          color: dark ? '#94a3b8' : '#64748b',
        },
        detail: {
          valueAnimation: true,
          offsetCenter: [0, '-4%'],
          fontSize: 24,
          fontWeight: 700,
          fontFamily: 'ui-monospace, SFMono-Regular, monospace',
          color: dark ? '#f8fafc' : '#0f172a',
          formatter: '{value}%',
        },
        data: [{ value: visitStats.value.completionPct, name: 'SELESAI UJI PETIK' }],
      },
    ],
  };
});
</script>

<template>
  <section class="neu-surface rounded-2xl p-4 text-foreground">
    <!-- Telemetry Header -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 pb-1">
      <div class="flex items-center gap-2.5">
        <div class="neu-inset-sm flex size-8 items-center justify-center rounded-xl text-cyan-600 dark:text-cyan-400">
          <ClipboardCheckIcon class="size-4" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xs font-semibold tracking-wide text-foreground uppercase">
              Field Verification Telemetry · Tim Khusus
            </h2>
            <span class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-mono text-[10px] font-medium text-emerald-700 dark:text-emerald-300">
              <span class="size-1.5 animate-pulse rounded-full bg-emerald-500 dark:bg-emerald-400" />
              LIVE FACT SYNC
            </span>
          </div>
          <p class="text-[11px] text-muted-foreground">
            Orkestrasi siklus sampling (70% risiko tinggi + 30% acak), distribusi hasil uji petik, dan antrean desk review eviden
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-1.5 font-mono text-[10px]">
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-cyan-700 dark:text-cyan-300">
          SAMPEL: {{ visitStats.total }}
        </span>
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-emerald-700 dark:text-emerald-300">
          SELESAI: {{ visitStats.completed }}/{{ visitStats.total }}
        </span>
        <span
          class="neu-inset-sm rounded-full px-2.5 py-0.5"
          :class="
            evidenceStats.pending + evidenceStats.attention > 0
              ? 'text-amber-700 dark:text-amber-300'
              : 'text-emerald-700 dark:text-emerald-300'
          "
        >
          EVIDEN PENDING: {{ evidenceStats.pending }}
        </span>
      </div>
    </div>

    <!-- 3-Panel Grid -->
    <div class="grid gap-3 lg:grid-cols-12">
      <!-- Panel 1: Siklus & Kuota Sampling -->
      <div class="neu-inset flex flex-col justify-between gap-2.5 rounded-xl p-3 lg:col-span-5">
        <div class="flex items-center justify-between gap-2">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <CalendarClockIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
            <span>Siklus Verifikasi &amp; Kuota Sampling</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">{{ cycles.length }} SIKLUS</span>
        </div>

        <div v-if="cycles.length === 0" class="py-6 text-center text-xs text-muted-foreground">
          Belum ada siklus verifikasi aktif untuk tahun anggaran ini.
        </div>

        <div v-else class="flex flex-col gap-2">
          <div
            v-for="cycle in cycles"
            :key="cycle.id"
            class="neu-surface-sm flex flex-col gap-2 rounded-xl p-3"
          >
            <div class="flex flex-wrap items-start justify-between gap-2">
              <div>
                <div class="text-xs font-semibold text-foreground">
                  Siklus {{ cycle.fiscal_year }} — {{ cycle.period }}
                </div>
                <div class="text-[11px] text-muted-foreground">
                  Input H+10: {{ formatDateId(cycle.input_deadline) }} · Lapangan s.d. {{ formatDateId(cycle.field_visit_deadline) }}
                </div>
              </div>
              <Badge variant="outline" class="neu-inset-sm border-0 px-2 py-0 font-mono text-[10px]">
                {{ cycle.status }}
              </Badge>
            </div>

            <div class="grid grid-cols-3 gap-1.5 text-center text-xs">
              <div class="neu-inset-sm rounded-lg px-2 py-1.5">
                <div class="text-[10px] text-muted-foreground">Kuota Progul</div>
                <div class="font-mono text-sm font-bold text-foreground">{{ cycle.quota_progul }}</div>
              </div>
              <div class="neu-inset-sm rounded-lg px-2 py-1.5">
                <div class="text-[10px] text-muted-foreground">Kuota OPD</div>
                <div class="font-mono text-sm font-bold text-foreground">{{ cycle.quota_opd_activity }}</div>
              </div>
              <div class="neu-inset-sm rounded-lg px-2 py-1.5">
                <div class="text-[10px] text-muted-foreground">Kuota Layanan</div>
                <div class="font-mono text-sm font-bold text-foreground">{{ cycle.quota_public_service }}</div>
              </div>
            </div>

            <Button
              v-if="canSample"
              size="xs"
              variant="secondary"
              class="w-full rounded-lg"
              @click="emit('generate-sampling', cycle)"
            >
              <ShuffleIcon data-icon="inline-start" />
              <span>Generate Sampel Risiko ({{ cycle.risk_ratio_pct }}% / {{ 100 - cycle.risk_ratio_pct }}% Acak)</span>
            </Button>
          </div>
        </div>
      </div>

      <!-- Panel 2: Distribusi Hasil Uji Petik -->
      <div class="neu-inset flex flex-col justify-between rounded-xl p-3 lg:col-span-4">
        <div class="mb-1.5 flex items-center justify-between gap-2">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ActivityIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Distribusi Hasil Uji Petik</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">{{ visitStats.total }} SAMPEL</span>
        </div>

        <div class="h-32 w-full">
          <VChart :option="resultDistributionOption" autoresize class="size-full" />
        </div>

        <div class="grid grid-cols-2 gap-1.5 pt-1.5 text-center font-mono text-[10px]">
          <div class="neu-surface-sm rounded-lg py-1 text-cyan-700 dark:text-cyan-300">
            Triwulan: {{ visitStats.quarterly }}
          </div>
          <div class="neu-surface-sm rounded-lg py-1 text-rose-700 dark:text-rose-300">
            Dinamis: {{ visitStats.dynamic }}
          </div>
        </div>
      </div>

      <!-- Panel 3: Rasio Penyelesaian & Status Eviden -->
      <div class="neu-inset flex flex-col justify-between gap-1.5 rounded-xl p-3 lg:col-span-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ShieldCheckIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Penyelesaian &amp; Eviden</span>
          </div>
          <RadioIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
        </div>

        <div class="h-28 w-full">
          <VChart :option="completionGaugeOption" autoresize class="size-full" />
        </div>

        <div class="grid grid-cols-3 gap-1.5 text-center text-[10px]">
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Valid</div>
            <div class="font-mono text-xs font-bold text-emerald-700 dark:text-emerald-300">
              {{ evidenceStats.valid }}
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Pending</div>
            <div class="font-mono text-xs font-bold text-amber-700 dark:text-amber-300">
              {{ evidenceStats.pending }}
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Atensi</div>
            <div class="font-mono text-xs font-bold text-rose-700 dark:text-rose-300">
              {{ evidenceStats.attention }}
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
