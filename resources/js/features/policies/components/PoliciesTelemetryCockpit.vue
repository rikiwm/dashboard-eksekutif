<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart, GaugeChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import {
  FileCheck2Icon,
  FileTextIcon,
  RadioIcon,
  ScaleIcon,
  ShieldCheckIcon,
} from '@lucide/vue';
import { useTheme } from '@/composables/useTheme';
import type { FlagshipProgram, PolicyDocument } from '@/types/domain';

interface ExtendedPolicy extends PolicyDocument {
  media_url?: string | null;
  is_expired?: boolean;
}

use([CanvasRenderer, BarChart, GaugeChart, GridComponent, TooltipComponent]);

const props = defineProps<{
  policies: ExtendedPolicy[];
  programs: FlagshipProgram[];
}>();

const { isDark } = useTheme();

const stats = computed(() => {
  const total = props.policies.length;
  const active = props.policies.filter((p) => p.status === 'active' && !p.is_expired).length;
  const expired = props.policies.filter((p) => p.is_expired || p.status === 'expired').length;
  const revoked = props.policies.filter((p) => p.status === 'revoked').length;
  const withPdf = props.policies.filter((p) => Boolean(p.media_url)).length;

  const perwako = props.policies.filter((p) => p.document_type === 'perwako').length;
  const sk = props.policies.filter((p) => p.document_type === 'sk').length;
  const juknis = props.policies.filter((p) => p.document_type === 'juknis').length;
  const se = props.policies.filter((p) => p.document_type === 'se').length;

  const linkedIds = new Set<string>();
  for (const pol of props.policies) {
    if (pol.status === 'active' && !pol.is_expired) {
      for (const prog of pol.flagship_programs ?? []) {
        linkedIds.add(prog.id);
      }
    }
  }
  const totalPrograms = props.programs.length;
  const coveredPrograms = props.programs.filter((p) => linkedIds.has(p.id)).length;
  const uncoveredPrograms = Math.max(0, totalPrograms - coveredPrograms);
  const coveragePct = totalPrograms > 0 ? Math.round((coveredPrograms / totalPrograms) * 100) : 0;

  return {
    total,
    active,
    expired,
    revoked,
    withPdf,
    perwako,
    sk,
    juknis,
    se,
    coveredPrograms,
    uncoveredPrograms,
    coveragePct,
  };
});

const typeChartOption = computed(() => {
  const dark = isDark.value;
  const s = stats.value;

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
      data: ['Perwako', 'SK Wali Kota', 'Juknis', 'Surat Edaran'],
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
        name: 'Dokumen',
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
              { offset: 0, color: '#38bdf8' },
              { offset: 1, color: '#0284c7' },
            ],
          },
        },
        data: [s.perwako, s.sk, s.juknis, s.se],
      },
    ],
  };
});

const statusChartOption = computed(() => {
  const dark = isDark.value;
  const s = stats.value;

  return {
    backgroundColor: 'transparent',
    tooltip: {
      trigger: 'axis',
      axisPointer: { type: 'shadow' },
      backgroundColor: dark ? 'rgba(29, 33, 40, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(16, 185, 129, 0.35)' : 'rgba(16, 185, 129, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
    },
    grid: { top: 18, left: 30, right: 10, bottom: 26 },
    xAxis: {
      type: 'category',
      data: ['Aktif', 'Kedaluwarsa', 'Dicabut', 'Ada PDF'],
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
        name: 'Jumlah',
        type: 'bar',
        barMaxWidth: 30,
        data: [
          { value: s.active, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#10b981' } },
          { value: s.expired, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#f43f5e' } },
          { value: s.revoked, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#64748b' } },
          { value: s.withPdf, itemStyle: { borderRadius: [5, 5, 0, 0], color: '#818cf8' } },
        ],
      },
    ],
  };
});

const coverageGaugeOption = computed(() => {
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
        data: [{ value: stats.value.coveragePct, name: 'PROGUL TERPAYUNGI' }],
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
        <div class="neu-inset-sm flex size-8 items-center justify-center rounded-xl text-cyan-600 dark:text-cyan-400">
          <ScaleIcon class="size-4" />
        </div>
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xs font-semibold tracking-wide text-foreground uppercase">
              Policy &amp; Legal Governance · Kota Padang
            </h2>
            <span class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 font-mono text-[10px] font-medium text-cyan-700 dark:text-cyan-300">
              R-POL-01 / R-POL-02
            </span>
          </div>
          <p class="text-[11px] text-muted-foreground">
            Kepatuhan payung hukum Program Unggulan, distribusi jenis regulasi, dan kelengkapan arsip Spatie MediaLibrary
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-1.5 font-mono text-[10px]">
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-cyan-700 dark:text-cyan-300">
          REGULASI: {{ stats.total }}
        </span>
        <span class="neu-inset-sm rounded-full px-2.5 py-0.5 text-emerald-700 dark:text-emerald-300">
          AKTIF: {{ stats.active }}
        </span>
        <span
          class="neu-inset-sm rounded-full px-2.5 py-0.5"
          :class="stats.expired > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-emerald-700 dark:text-emerald-300'"
        >
          KEDALUWARSA: {{ stats.expired }}
        </span>
      </div>
    </div>

    <!-- 3-Panel Charts -->
    <div class="grid gap-3 lg:grid-cols-12">
      <div class="neu-inset flex flex-col rounded-xl p-3 lg:col-span-5">
        <div class="mb-1.5 flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <FileTextIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
            <span>Komposisi Jenis Regulasi</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">{{ stats.total }} DOKUMEN</span>
        </div>
        <div class="h-36 w-full">
          <VChart :option="typeChartOption" autoresize class="size-full" />
        </div>
      </div>

      <div class="neu-inset flex flex-col rounded-xl p-3 lg:col-span-4">
        <div class="mb-1.5 flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <FileCheck2Icon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Status &amp; Kelengkapan PDF</span>
          </div>
          <span class="font-mono text-[10px] text-muted-foreground">MEDIA LIBRARY</span>
        </div>
        <div class="h-36 w-full">
          <VChart :option="statusChartOption" autoresize class="size-full" />
        </div>
      </div>

      <div class="neu-inset flex flex-col justify-between gap-1.5 rounded-xl p-3 lg:col-span-3">
        <div class="flex items-center justify-between">
          <div class="flex items-center gap-1.5 text-xs font-medium text-foreground">
            <ShieldCheckIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
            <span>Payung Hukum Progul</span>
          </div>
          <RadioIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
        </div>

        <div class="h-28 w-full">
          <VChart :option="coverageGaugeOption" autoresize class="size-full" />
        </div>

        <div class="grid grid-cols-2 gap-1.5 text-center text-[10px]">
          <div class="neu-surface-sm rounded-lg px-2 py-1">
            <div class="text-muted-foreground">Terpayungi</div>
            <div class="font-mono text-xs font-bold text-emerald-700 dark:text-emerald-300">
              {{ stats.coveredPrograms }} Progul
            </div>
          </div>
          <div class="neu-surface-sm rounded-lg px-2 py-1">
            <div class="text-muted-foreground">Belum Ada</div>
            <div
              class="font-mono text-xs font-bold"
              :class="stats.uncoveredPrograms > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-muted-foreground'"
            >
              {{ stats.uncoveredPrograms }} Progul
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
</template>
