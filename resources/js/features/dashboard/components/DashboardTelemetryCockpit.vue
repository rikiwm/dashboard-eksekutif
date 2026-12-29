<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart, GaugeChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import {
  ActivityIcon,
  ArrowRightIcon,
  CpuIcon,
  MessageSquareWarningIcon,
  RadioIcon,
  ShieldCheckIcon,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { useTheme } from '@/composables/useTheme';
import type { DashboardSummary } from '@/types/domain';

use([CanvasRenderer, BarChart, GaugeChart, GridComponent, TooltipComponent, LegendComponent]);

const { summary } = defineProps<{
  summary: DashboardSummary;
}>();

const { isDark } = useTheme();

const claimVsFactOption = computed(() => {
  const dark = isDark.value;
  const list = Array.isArray(summary.progul_comparison) ? summary.progul_comparison.slice(0, 8) : [];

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
    grid: { top: 32, left: 38, right: 10, bottom: 26 },
    xAxis: {
      type: 'category',
      data: list.map((p) => p.code.replace('PROGUL-', 'P-')),
      axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(100, 116, 139, 0.25)' } },
      axisLabel: { fontSize: 11, color: dark ? '#cbd5e1' : '#334155', fontFamily: 'monospace' },
    },
    yAxis: {
      type: 'value',
      max: 100,
      splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)', type: 'dashed' } },
      axisLabel: { formatter: '{value}%', color: dark ? '#94a3b8' : '#64748b', fontSize: 10 },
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
        data: list.map((p) => Number(p.reported_progress_pct.toFixed(1))),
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
        data: list.map((p) => Number(p.verified_progress_pct.toFixed(1))),
      },
    ],
  };
});

const issueChannelOption = computed(() => {
  const dark = isDark.value;
  const s = summary.public_issues_summary.by_source;

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: dark ? 'rgba(15, 23, 42, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(99, 102, 241, 0.35)' : 'rgba(99, 102, 241, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
    },
    grid: { top: 24, left: 32, right: 10, bottom: 26 },
    xAxis: {
      type: 'category',
      data: ['SP4N-LAPOR', 'Medsos', 'Kanal OPD'],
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
        name: 'Aduan Publik',
        type: 'bar',
        barMaxWidth: 32,
        itemStyle: {
          borderRadius: [5, 5, 0, 0],
          color: {
            type: 'linear',
            x: 0,
            y: 0,
            x2: 0,
            y2: 1,
            colorStops: [
              { offset: 0, color: '#818cf8' },
              { offset: 1, color: '#4f46e5' },
            ],
          },
        },
        data: [s?.sp4n_lapor ?? 0, s?.social_media ?? 0, s?.opd_channel ?? 0],
      },
    ],
  };
});

const cityConfidenceOption = computed(() => {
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
                { offset: 0.55, color: '#10b981' },
                { offset: 1, color: '#34d399' },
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
          fontSize: 26,
          fontWeight: 700,
          fontFamily: 'ui-monospace, SFMono-Regular, monospace',
          color: dark ? '#f8fafc' : '#0f172a',
          formatter: '{value}',
        },
        data: [{ value: Number(summary.city_kpis.city_confidence_score.toFixed(1)), name: 'KEPERCAYAAN KOTA' }],
      },
    ],
  };
});
</script>

<template>
  <section class="neu-surface rounded-2xl p-4 text-foreground">
    <!-- Cockpit Header -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 pb-1">
      <div class="flex items-center gap-2.5">
        <div class="neu-inset-sm flex size-8 items-center justify-center rounded-xl text-cyan-600 dark:text-cyan-400">
          <CpuIcon class="size-4" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xs font-semibold tracking-wide text-foreground uppercase">
              Executive Command Telemetry · Kota Padang
            </h2>
            <span class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-mono text-[10px] font-medium text-emerald-700 dark:text-emerald-300">
              <span class="size-1.5 animate-pulse rounded-full bg-emerald-500 dark:bg-emerald-400" />
              LIVE FACT SYNC
            </span>
          </div>
          <p class="text-[11px] text-muted-foreground">
            Validasi silang klaim OPD, sinyal suara publik 3 kanal, serta hasil uji petik Tim Khusus Wali Kota
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-1.5 font-mono text-[10px]">
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-cyan-700 dark:text-cyan-300">
          PROGUL AKTIF: {{ summary.city_kpis.active_progul }}/{{ summary.city_kpis.total_progul }}
        </span>
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-emerald-700 dark:text-emerald-300">
          KUNJUNGAN TIM: {{ summary.field_visit_stats.completed }}/{{ summary.field_visit_stats.total }}
        </span>
        <span
          class="neu-inset-sm rounded-full px-2.5 py-0.5"
          :class="
            summary.city_kpis.open_findings_total > 0
              ? 'text-rose-700 dark:text-rose-300'
              : 'text-emerald-700 dark:text-emerald-300'
          "
        >
          TEMUAN AKTIF: {{ summary.city_kpis.open_findings_total }}
        </span>
      </div>
    </div>

    <!-- 3-Panel Telemetry Charts -->
    <div class="grid gap-3 lg:grid-cols-12">
      <!-- Panel 1: Klaim vs Fakta Progul -->
      <div class="neu-inset flex flex-col rounded-xl p-3 lg:col-span-5">
        <div class="mb-1.5 flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ActivityIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
            <span>Klaim vs Fakta Terverifikasi per Progul</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">0–100%</span>
        </div>
        <div class="h-44 w-full">
          <VChart :option="claimVsFactOption" autoresize class="size-full" />
        </div>
      </div>

      <!-- Panel 2: Tren Isu Publik 3 Kanal -->
      <div class="neu-inset flex flex-col justify-between rounded-xl p-3 lg:col-span-4">
        <div class="mb-1.5 flex items-center justify-between gap-2">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <MessageSquareWarningIcon class="size-3.5 text-indigo-600 dark:text-indigo-400" />
            <span>Tren Isu Publik (3 Kanal)</span>
          </div>
          <Button as-child size="sm" variant="ghost" class="neu-btn h-6 rounded-lg px-2 text-[11px]">
            <RouterLink to="/isu">
              <span>Kelola</span>
              <ArrowRightIcon class="ml-1 size-3" />
            </RouterLink>
          </Button>
        </div>
        <div class="h-36 w-full">
          <VChart :option="issueChannelOption" autoresize class="size-full" />
        </div>
        <div class="grid grid-cols-3 gap-1.5 pt-1.5 text-center font-mono text-[10px]">
          <div class="neu-surface-sm rounded-lg py-1 text-rose-700 dark:text-rose-300">
            Open: {{ summary.public_issues_summary.by_status.open }}
          </div>
          <div class="neu-surface-sm rounded-lg py-1 text-amber-700 dark:text-amber-300">
            Proses: {{ summary.public_issues_summary.by_status.in_progress }}
          </div>
          <div class="neu-surface-sm rounded-lg py-1 text-cyan-700 dark:text-cyan-300">
            Reopen: {{ summary.public_issues_summary.by_status.reopened }}
          </div>
        </div>
      </div>

      <!-- Panel 3: City Confidence Gauge + Field Visit Breakdown -->
      <div class="neu-inset flex flex-col justify-between gap-1.5 rounded-xl p-3 lg:col-span-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ShieldCheckIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Indeks Kepercayaan</span>
          </div>
          <RadioIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
        </div>

        <div class="h-28 w-full">
          <VChart :option="cityConfidenceOption" autoresize class="size-full" />
        </div>

        <div class="grid grid-cols-3 gap-1.5 text-center text-[10px]">
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Sesuai</div>
            <div class="font-mono text-xs font-bold text-emerald-700 dark:text-emerald-300">
              {{ summary.field_visit_stats.sesuai }}
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Sebagian</div>
            <div class="font-mono text-xs font-bold text-amber-700 dark:text-amber-300">
              {{ summary.field_visit_stats.sebagian }}
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">T. Sesuai</div>
            <div class="font-mono text-xs font-bold text-rose-700 dark:text-rose-300">
              {{ summary.field_visit_stats.tidak_sesuai }}
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
