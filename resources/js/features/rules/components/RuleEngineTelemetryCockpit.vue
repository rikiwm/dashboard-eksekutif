<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart, GaugeChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import {
  ActivityIcon,
  CpuIcon,
  RadioIcon,
  ShieldAlertIcon,
  ShieldCheckIcon,
} from '@lucide/vue';
import { useTheme } from '@/composables/useTheme';
import type { FindingItem, RuleDefinition } from '@/types/domain';

use([CanvasRenderer, BarChart, GaugeChart, GridComponent, TooltipComponent]);

const props = defineProps<{
  findings: FindingItem[];
  rules: RuleDefinition[];
}>();

const { isDark } = useTheme();

const stats = computed(() => {
  const totalRules = props.rules.length;
  const activeRules = props.rules.filter((r) => r.is_active).length;
  const shadowRules = props.rules.filter((r) => r.is_shadow_mode).length;
  const inactiveRules = Math.max(0, totalRules - activeRules);
  const activePct = totalRules > 0 ? Math.round((activeRules / totalRules) * 100) : 0;

  const openFindings = props.findings.filter((f) => f.status === 'open').length;
  const clarifiedFindings = props.findings.filter((f) => f.status === 'clarified').length;
  const shadowFindings = props.findings.filter((f) => f.status === 'shadow').length;

  const critical = props.findings.filter((f) => f.severity === 'critical').length;
  const high = props.findings.filter((f) => f.severity === 'high').length;
  const medium = props.findings.filter((f) => f.severity === 'medium').length;
  const low = props.findings.filter((f) => f.severity === 'low').length;

  return {
    totalRules,
    activeRules,
    shadowRules,
    inactiveRules,
    activePct,
    openFindings,
    clarifiedFindings,
    shadowFindings,
    critical,
    high,
    medium,
    low,
  };
});

const MODULE_SHORT_LABELS: Record<string, string> = {
  agency_performance: 'OPD',
  verification: 'VERIF',
  public_issue: 'ISU',
  organization: 'ORG',
  policy: 'POLICY',
  progul: 'PROGUL',
  gis: 'GIS',
  ingest: 'INGEST',
};

const moduleFindingsOption = computed(() => {
  const dark = isDark.value;
  const counts = new Map<string, number>();

  for (const r of props.rules) {
    if (!counts.has(r.module)) counts.set(r.module, 0);
  }
  for (const f of props.findings) {
    const mod = f.rule_definition?.module ?? 'lainnya';
    counts.set(mod, (counts.get(mod) ?? 0) + 1);
  }

  const entries = Array.from(counts.entries())
    .sort((a, b) => b[1] - a[1])
    .slice(0, 8);

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: dark ? 'rgba(29, 33, 40, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(56, 189, 248, 0.35)' : 'rgba(14, 165, 233, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
    },
    grid: { top: 18, left: 32, right: 10, bottom: 26 },
    xAxis: {
      type: 'category',
      data: entries.map(([mod]) => MODULE_SHORT_LABELS[mod] ?? mod.toUpperCase()),
      axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(100, 116, 139, 0.25)' } },
      axisLabel: { color: dark ? '#cbd5e1' : '#334155', fontSize: 10, fontFamily: 'monospace' },
    },
    yAxis: {
      type: 'value',
      minInterval: 1,
      splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)', type: 'dashed' } },
      axisLabel: { color: dark ? '#94a3b8' : '#64748b', fontSize: 10 },
    },
    series: [
      {
        name: 'Temuan',
        type: 'bar',
        barMaxWidth: 26,
        itemStyle: {
          borderRadius: [5, 5, 0, 0],
          color: {
            type: 'linear',
            x: 0,
            y: 0,
            x2: 0,
            y2: 1,
            colorStops: [
              { offset: 0, color: '#38bdf8' },
              { offset: 1, color: '#4f46e5' },
            ],
          },
        },
        data: entries.map(([, val]) => val),
      },
    ],
  };
});

const severityChartOption = computed(() => {
  const dark = isDark.value;
  const s = stats.value;

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: dark ? 'rgba(29, 33, 40, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(244, 63, 94, 0.35)' : 'rgba(244, 63, 94, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
    },
    grid: { top: 18, left: 30, right: 10, bottom: 26 },
    xAxis: {
      type: 'category',
      data: ['Kritis', 'Tinggi', 'Sedang', 'Rendah'],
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
        name: 'Jumlah Temuan',
        type: 'bar',
        barMaxWidth: 30,
        data: [
          { value: s.critical, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#f43f5e' } },
          { value: s.high, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#f97316' } },
          { value: s.medium, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#eab308' } },
          { value: s.low, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#06b6d4' } },
        ],
      },
    ],
  };
});

const activeGaugeOption = computed(() => {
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
                { offset: 0, color: '#6366f1' },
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
        data: [{ value: stats.value.activePct, name: 'ATURAN AKTIF' }],
      },
    ],
  };
});
</script>

<template>
  <section class="neu-surface rounded-2xl p-4 text-foreground">
    <!-- Header -->
    <div class="mb-3 flex flex-wrap items-center justify-between gap-2 pb-1">
      <div class="flex items-center gap-2.5">
        <div class="neu-inset-sm flex size-8 items-center justify-center rounded-xl text-indigo-600 dark:text-indigo-400">
          <CpuIcon class="size-4" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xs font-semibold tracking-wide text-foreground uppercase">
              Rule Engine Telemetry · {{ stats.totalRules }} Aturan Deterministik
            </h2>
            <span class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-mono text-[10px] font-medium text-emerald-700 dark:text-emerald-300">
              <span class="size-1.5 animate-pulse rounded-full bg-emerald-500 dark:bg-emerald-400" />
              LIVE AUDIT SYNC
            </span>
          </div>
          <p class="text-[11px] text-muted-foreground">
            Deteksi anomali lintas modul, sebaran tingkat keparahan, dan status aktivasi Shadow Mode
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-1.5 font-mono text-[10px]">
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-emerald-700 dark:text-emerald-300">
          AKTIF: {{ stats.activeRules }}/{{ stats.totalRules }}
        </span>
        <span
          class="neu-inset-sm rounded-full px-2.5 py-0.5"
          :class="stats.openFindings > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'"
        >
          TERBUKA: {{ stats.openFindings }}
        </span>
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-amber-700 dark:text-amber-300">
          SHADOW: {{ stats.shadowRules }}
        </span>
      </div>
    </div>

    <!-- 3-Panel Charts -->
    <div class="grid gap-3 lg:grid-cols-12">
      <div class="neu-inset flex flex-col rounded-xl p-3 lg:col-span-5">
        <div class="mb-1.5 flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ActivityIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
            <span>Sebaran Temuan per Modul</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">TOP MODUL</span>
        </div>
        <div class="h-40 w-full">
          <VChart :option="moduleFindingsOption" autoresize class="size-full" />
        </div>
      </div>

      <div class="neu-inset flex flex-col justify-between rounded-xl p-3 lg:col-span-4">
        <div class="mb-1.5 flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ShieldAlertIcon class="size-3.5 text-rose-600 dark:text-rose-400" />
            <span>Distribusi Keparahan (Severity)</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">{{ findings.length }} TEMUAN</span>
        </div>
        <div class="h-32 w-full">
          <VChart :option="severityChartOption" autoresize class="size-full" />
        </div>
        <div class="grid grid-cols-3 gap-1.5 pt-1.5 text-center font-mono text-[10px]">
          <div class="neu-surface-sm rounded-lg py-1 text-rose-700 dark:text-rose-300">
            Open: {{ stats.openFindings }}
          </div>
          <div class="neu-surface-sm rounded-lg py-1 text-cyan-700 dark:text-cyan-300">
            Klarif: {{ stats.clarifiedFindings }}
          </div>
          <div class="neu-surface-sm rounded-lg py-1 text-amber-700 dark:text-amber-300">
            Shadow: {{ stats.shadowFindings }}
          </div>
        </div>
      </div>

      <div class="neu-inset flex flex-col justify-between gap-1.5 rounded-xl p-3 lg:col-span-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ShieldCheckIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Kesiapan Aturan</span>
          </div>
          <RadioIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
        </div>

        <div class="h-28 w-full">
          <VChart :option="activeGaugeOption" autoresize class="size-full" />
        </div>

        <div class="grid grid-cols-3 gap-1.5 text-center text-[10px]">
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Aktif</div>
            <div class="font-mono text-xs font-bold text-emerald-700 dark:text-emerald-300">
              {{ stats.activeRules }}
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Shadow</div>
            <div class="font-mono text-xs font-bold text-amber-700 dark:text-amber-300">
              {{ stats.shadowRules }}
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-1.5 py-1">
            <div class="text-muted-foreground">Nonaktif</div>
            <div class="font-mono text-xs font-bold text-muted-foreground">
              {{ stats.inactiveRules }}
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
