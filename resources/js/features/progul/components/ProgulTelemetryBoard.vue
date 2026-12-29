<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart, GaugeChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import { ActivityIcon, CpuIcon, RadioIcon, ShieldCheckIcon } from '@lucide/vue';
import { useTheme } from '@/composables/useTheme';
import { formatPercent } from '@/lib/formatters';
import type { FlagshipProgram } from '@/types/domain';

use([CanvasRenderer, BarChart, GaugeChart, GridComponent, TooltipComponent, LegendComponent]);

const { programs } = defineProps<{
  programs: FlagshipProgram[];
}>();

const { isDark } = useTheme();

const telemetryStats = computed(() => {
  const total = programs.length;
  const avgConfidence =
    total > 0 ? Number((programs.reduce((s, p) => s + p.confidence_score, 0) / total).toFixed(1)) : 0;
  const verifiedField = programs.filter((p) => p.verification_status === 'verified_field').length;
  const verifiedDoc = programs.filter((p) => p.verification_status === 'verified_doc').length;
  const attention = programs.filter((p) => ['mismatch', 'needs_clarification'].includes(p.verification_status)).length;
  const pending = Math.max(0, total - verifiedField - verifiedDoc - attention);

  const ragGreen = programs.filter((p) => p.rag_status === 'green' || !p.rag_status).length;
  const ragAmber = programs.filter((p) => p.rag_status === 'amber').length;
  const ragRed = programs.filter((p) => p.rag_status === 'red').length;

  return {
    total,
    avgConfidence,
    verifiedField,
    verifiedDoc,
    attention,
    pending,
    ragGreen,
    ragAmber,
    ragRed,
  };
});

const comparisonChartOption = computed(() => {
  const dark = isDark.value;
  const topPrograms = programs.slice(0, 8);
  const labels = topPrograms.map((p) => p.code.replace('PROGUL-', 'P-'));

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: dark ? 'rgba(15, 23, 42, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(56, 189, 248, 0.35)' : 'rgba(14, 165, 233, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
    },
    legend: {
      top: 0,
      right: 0,
      textStyle: { color: dark ? '#94a3b8' : '#475569', fontSize: 11 },
      itemWidth: 10,
      itemHeight: 10,
    },
    grid: { top: 34, right: 12, bottom: 26, left: 38 },
    xAxis: {
      type: 'category',
      data: labels,
      axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(100, 116, 139, 0.25)' } },
      axisLabel: { color: dark ? '#cbd5e1' : '#334155', fontSize: 11, fontFamily: 'monospace' },
    },
    yAxis: {
      type: 'value',
      max: 100,
      splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)', type: 'dashed' } },
      axisLabel: { color: dark ? '#94a3b8' : '#64748b', fontSize: 11, formatter: '{value}%' },
    },
    series: [
      {
        name: 'Klaim OPD',
        type: 'bar',
        barMaxWidth: 14,
        itemStyle: {
          borderRadius: [4, 4, 0, 0],
          color: {
            type: 'linear',
            x: 0,
            y: 0,
            x2: 0,
            y2: 1,
            colorStops: [
              { offset: 0, color: '#38bdf8' },
              { offset: 1, color: '#0284c7' },
            ],
          },
        },
        data: topPrograms.map((p) => Number(p.reported_progress_pct.toFixed(1))),
      },
      {
        name: 'Fakta Terverifikasi',
        type: 'bar',
        barMaxWidth: 14,
        itemStyle: {
          borderRadius: [4, 4, 0, 0],
          color: {
            type: 'linear',
            x: 0,
            y: 0,
            x2: 0,
            y2: 1,
            colorStops: [
              { offset: 0, color: '#34d399' },
              { offset: 1, color: '#059669' },
            ],
          },
        },
        data: topPrograms.map((p) => Number(p.verified_progress_pct.toFixed(1))),
      },
      {
        name: 'Serapan SIPD',
        type: 'bar',
        barMaxWidth: 14,
        itemStyle: {
          borderRadius: [4, 4, 0, 0],
          color: {
            type: 'linear',
            x: 0,
            y: 0,
            x2: 0,
            y2: 1,
            colorStops: [
              { offset: 0, color: '#a78bfa' },
              { offset: 1, color: '#6d28d9' },
            ],
          },
        },
        data: topPrograms.map((p) => Number((p.sipd_budget?.absorption_pct ?? 0).toFixed(1))),
      },
    ],
  };
});

const confidenceGaugeOption = computed(() => {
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
        radius: '92%',
        center: ['50%', '58%'],
        progress: {
          show: true,
          width: 12,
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
                { offset: 0.6, color: '#10b981' },
                { offset: 1, color: '#34d399' },
              ],
            },
          },
        },
        pointer: { show: false },
        axisLine: {
          roundCap: true,
          lineStyle: {
            width: 12,
            color: [[1, dark ? 'rgba(148, 163, 184, 0.16)' : 'rgba(148, 163, 184, 0.24)']],
          },
        },
        axisTick: { show: false },
        splitLine: { show: false },
        axisLabel: { show: false },
        title: {
          offsetCenter: [0, '26%'],
          fontSize: 11,
          color: dark ? '#94a3b8' : '#64748b',
        },
        detail: {
          valueAnimation: true,
          offsetCenter: [0, '-4%'],
          fontSize: 28,
          fontWeight: 700,
          fontFamily: 'ui-monospace, SFMono-Regular, monospace',
          color: dark ? '#f8fafc' : '#0f172a',
          formatter: '{value}',
        },
        data: [{ value: telemetryStats.value.avgConfidence, name: 'INDEKS KEPERCAYAAN' }],
      },
    ],
  };
});
</script>

<template>
  <section class="neu-surface rounded-3xl p-5 text-foreground">
    <!-- HUD Top Header Strip -->
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 pb-1">
      <div class="flex items-center gap-3">
        <div class="neu-inset-sm flex size-10 items-center justify-center rounded-xl text-cyan-600 dark:text-cyan-400">
          <CpuIcon class="size-4" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-sm font-semibold tracking-wide text-foreground uppercase">
              Command Telemetry Matrix · Program Unggulan
            </h2>
            <span class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 font-mono text-[10px] font-medium text-emerald-700 dark:text-emerald-300">
              <span class="size-1.5 animate-pulse rounded-full bg-emerald-500 dark:bg-emerald-400" />
              LIVE FACT SYNC
            </span>
          </div>
          <p class="text-xs text-muted-foreground">
            Komparasi waktu-nyata antara klaim capaian OPD, fakta terverifikasi lapangan, dan serapan SIPD per Progul
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2 font-mono text-[11px]">
        <span class="neu-inset-sm rounded-full px-3 py-1 text-emerald-700 dark:text-emerald-300">
          RAG HIJAU: {{ telemetryStats.ragGreen }}
        </span>
        <span class="neu-inset-sm rounded-full px-3 py-1 text-amber-700 dark:text-amber-300">
          ATENSI: {{ telemetryStats.ragAmber }}
        </span>
        <span class="neu-inset-sm rounded-full px-3 py-1 text-rose-700 dark:text-rose-300">
          KRITIS: {{ telemetryStats.ragRed }}
        </span>
      </div>
    </div>

    <!-- Main 12-Col Viz Grid -->
    <div class="grid gap-5 lg:grid-cols-12">
      <!-- Left: Multi-Series Gradient Bar Chart -->
      <div class="neu-inset flex flex-col rounded-2xl p-4 lg:col-span-8">
        <div class="mb-2 flex items-center justify-between">
          <div class="flex items-center gap-2 text-xs font-medium text-foreground">
            <ActivityIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
            <span>Sinyal Progres &amp; Serapan Anggaran per Progul</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">SKALA 0–100%</span>
        </div>
        <div class="h-64 w-full">
          <VChart :option="comparisonChartOption" autoresize class="size-full" />
        </div>
      </div>

      <!-- Right: Confidence Ring + Fact Breakdown HUD -->
      <div class="neu-inset flex flex-col justify-between gap-3 rounded-2xl p-4 lg:col-span-4">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-2 text-xs font-medium text-foreground">
            <ShieldCheckIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Kepercayaan Data Kota</span>
          </div>
          <RadioIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
        </div>

        <div class="h-44 w-full">
          <VChart :option="confidenceGaugeOption" autoresize class="size-full" />
        </div>

        <div class="grid grid-cols-2 gap-2 text-[11px]">
          <div class="neu-surface-sm rounded-xl px-2.5 py-1.5">
            <div class="text-muted-foreground">Verif. Lapangan</div>
            <div class="font-mono text-sm font-bold text-emerald-700 dark:text-emerald-300">
              {{ telemetryStats.verifiedField }} <span class="text-[10px] font-normal">Progul</span>
            </div>
          </div>
          <div class="neu-surface-sm rounded-xl px-2.5 py-1.5">
            <div class="text-muted-foreground">Verif. Dokumen</div>
            <div class="font-mono text-sm font-bold text-cyan-700 dark:text-cyan-300">
              {{ telemetryStats.verifiedDoc }} <span class="text-[10px] font-normal">Progul</span>
            </div>
          </div>
          <div class="neu-surface-sm rounded-xl px-2.5 py-1.5">
            <div class="text-muted-foreground">Klarifikasi / Atensi</div>
            <div class="font-mono text-sm font-bold text-amber-700 dark:text-amber-300">
              {{ telemetryStats.attention }} <span class="text-[10px] font-normal">Progul</span>
            </div>
          </div>
          <div class="neu-surface-sm rounded-xl px-2.5 py-1.5">
            <div class="text-muted-foreground">Proses / Draft</div>
            <div class="font-mono text-sm font-bold text-foreground">
              {{ telemetryStats.pending }}
              <span class="text-[10px] font-normal text-muted-foreground">
                ({{ formatPercent(telemetryStats.total > 0 ? (telemetryStats.pending / telemetryStats.total) * 100 : 0) }})
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
