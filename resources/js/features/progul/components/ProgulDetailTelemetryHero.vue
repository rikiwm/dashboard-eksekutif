<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { RadarChart } from 'echarts/charts';
import { TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import { Building2Icon, PlayCircleIcon, ShieldCheckIcon } from '@lucide/vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { useTheme } from '@/composables/useTheme';
import { formatCurrencyIdr, formatPercent } from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { FlagshipProgram } from '@/types/domain';

use([CanvasRenderer, RadarChart, TooltipComponent]);

const props = defineProps<{
  program: FlagshipProgram;
}>();

const emit = defineEmits<{
  'open-agencies': [];
  'open-activation': [];
  'toggle-public': [checked: boolean];
}>();

const auth = useAuthStore();
const { isDark } = useTheme();

const ringCircumference = 2 * Math.PI * 36;
const confidenceDashOffset = computed(() => {
  const score = Math.max(0, Math.min(100, props.program.confidence_score));
  return ringCircumference - (score / 100) * ringCircumference;
});

const confidenceStrokeColor = computed(() => {
  const s = props.program.confidence_score;
  if (s >= 80) return '#10b981';
  if (s >= 60) return '#f59e0b';
  return '#f43f5e';
});

const radarOption = computed(() => {
  const dark = isDark.value;
  const reported = Number(props.program.reported_progress_pct ?? 0);
  const verified = Number(props.program.verified_progress_pct ?? 0);
  const sipd = Number(props.program.sipd_budget?.absorption_pct ?? 0);
  const outPct = Number(props.program.level_performance?.output.reported_pct ?? 0);
  const ocmPct = Number(props.program.level_performance?.outcome.reported_pct ?? 0);
  const ikmPct = Number(props.program.level_performance?.impact.reported_pct ?? 0);

  return {
    backgroundColor: 'transparent',
    tooltip: {
      backgroundColor: dark ? 'rgba(15, 23, 42, 0.96)' : 'rgba(255, 255, 255, 0.96)',
      borderColor: dark ? 'rgba(56, 189, 248, 0.35)' : 'rgba(14, 165, 233, 0.3)',
      textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 11 },
    },
    radar: {
      radius: '64%',
      center: ['50%', '52%'],
      indicator: [
        { name: 'Renaksi Fakta', max: 100 },
        { name: 'Output', max: 120 },
        { name: 'Outcome', max: 120 },
        { name: 'Dampak IKM', max: 120 },
        { name: 'Serapan SIPD', max: 100 },
      ],
      axisName: { color: dark ? '#cbd5e1' : '#334155', fontSize: 10 },
      splitArea: {
        areaStyle: {
          color: dark
            ? ['rgba(30, 41, 59, 0.35)', 'rgba(15, 23, 42, 0.55)']
            : ['rgba(241, 245, 249, 0.5)', 'rgba(226, 232, 240, 0.25)'],
        },
      },
      splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.2)' : 'rgba(148, 163, 184, 0.35)' } },
      axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(148, 163, 184, 0.35)' } },
    },
    series: [
      {
        type: 'radar',
        data: [
          {
            value: [reported, outPct, ocmPct, ikmPct, sipd],
            name: 'Klaim / Target',
            symbol: 'circle',
            symbolSize: 4,
            lineStyle: { color: '#0284c7', width: 1.5, type: 'dashed' },
            itemStyle: { color: '#0284c7' },
            areaStyle: { color: 'rgba(14, 165, 233, 0.14)' },
          },
          {
            value: [verified, outPct, ocmPct, ikmPct, sipd],
            name: 'Fakta Terverifikasi',
            symbol: 'circle',
            symbolSize: 5,
            lineStyle: { color: '#10b981', width: 2 },
            itemStyle: { color: '#10b981' },
            areaStyle: { color: 'rgba(16, 185, 129, 0.28)' },
          },
        ],
      },
    ],
  };
});
</script>

<template>
  <section class="neu-surface rounded-3xl p-6 text-foreground">
    <!-- Top Header & Controls -->
    <div class="flex flex-wrap items-start justify-between gap-4 pb-4">
      <div class="flex min-w-0 flex-1 flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2">
          <Badge variant="outline" class="neu-inset-sm border-0 font-mono text-cyan-700 dark:text-cyan-300">
            {{ program.code }}
          </Badge>
          <StatusBadge :status="program.status" kind="program" />
          <StatusBadge :status="program.verification_status" />
          <Badge variant="secondary" class="neu-inset-sm border-0">{{ program.lead_agency?.short_name }} (Lead)</Badge>
          <Badge
            v-for="ag in (program.agencies ?? []).filter((a) => a.id !== program.lead_agency_id)"
            :key="ag.id"
            variant="outline"
            class="neu-surface-sm border-0"
          >
            +{{ ag.short_name }}
          </Badge>
          <Button
            v-if="auth.can('progul.update')"
            size="sm"
            variant="ghost"
            class="neu-btn h-6 rounded-lg px-2 text-xs text-cyan-700 hover:text-cyan-800 dark:text-cyan-300 dark:hover:text-cyan-200"
            @click="emit('open-agencies')"
          >
            <Building2Icon class="mr-1 size-3.5" />
            <span>Kelola OPD</span>
          </Button>
        </div>

        <h2 class="text-xl font-bold tracking-tight text-foreground sm:text-2xl">{{ program.name }}</h2>
        <p class="max-w-3xl text-sm text-muted-foreground">{{ program.description }}</p>
      </div>

      <div class="flex shrink-0 flex-col items-end gap-2.5">
        <div class="text-right">
          <div class="font-mono text-[11px] uppercase tracking-wider text-muted-foreground">
            Pagu Anggaran TA {{ program.fiscal_year }}
          </div>
          <div class="text-xl font-bold tracking-tight text-foreground tabular-nums sm:text-2xl">
            {{ formatCurrencyIdr(program.budget_ceiling) }}
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
          <label class="neu-inset-sm flex cursor-pointer items-center gap-2 rounded-xl px-3 py-1.5 text-xs text-muted-foreground">
            <span>API padang.go.id</span>
            <Switch
              size="sm"
              :model-value="program.is_public_published"
              @update:model-value="(val: boolean) => emit('toggle-public', val)"
            />
          </label>

          <Button
            v-if="auth.can('progul.activate') && program.status !== 'completed'"
            size="sm"
            variant="secondary"
            @click="emit('open-activation')"
          >
            <PlayCircleIcon data-icon="inline-start" />
            <span>Kelola Aktivasi</span>
          </Button>
        </div>
      </div>
    </div>

    <!-- Bottom Telemetry Grid: Radar + Circular Confidence Ring + 4 Metric Tiles -->
    <div class="mt-2 grid gap-5 lg:grid-cols-12">
      <!-- 4 Metric Telemetry Cards -->
      <div class="grid gap-3 sm:grid-cols-2 lg:col-span-7">
        <div class="neu-inset flex flex-col justify-between gap-2 rounded-2xl p-4">
          <div class="flex items-center justify-between text-xs">
            <span class="text-muted-foreground">Progres Dilaporkan (Klaim OPD)</span>
            <span class="font-mono text-sm font-bold text-sky-700 tabular-nums dark:text-cyan-300">
              {{ formatPercent(program.reported_progress_pct) }}
            </span>
          </div>
          <div class="neu-inset-sm h-2.5 w-full overflow-hidden rounded-full p-[2px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-cyan-500 to-sky-400 transition-all duration-500"
              :style="{ width: `${Math.min(100, program.reported_progress_pct)}%` }"
            />
          </div>
          <span class="text-[11px] text-muted-foreground">Akumulasi bobot progres Renaksi dari OPD pelaksana</span>
        </div>

        <div class="neu-inset flex flex-col justify-between gap-2 rounded-2xl p-4">
          <div class="flex items-center justify-between text-xs">
            <span class="text-muted-foreground">Terverifikasi Fakta (Gap {{ formatPercent(program.verification_gap ?? 0) }})</span>
            <span class="font-mono text-sm font-bold text-emerald-700 tabular-nums dark:text-emerald-300">
              {{ formatPercent(program.verified_progress_pct) }}
            </span>
          </div>
          <div class="neu-inset-sm h-2.5 w-full overflow-hidden rounded-full p-[2px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-teal-400 transition-all duration-500"
              :style="{ width: `${Math.min(100, program.verified_progress_pct)}%` }"
            />
          </div>
          <span class="text-[11px] text-muted-foreground">Validasi desk review &amp; uji petik Tim Khusus</span>
        </div>

        <div class="neu-inset flex flex-col justify-between gap-2 rounded-2xl p-4">
          <div class="flex items-center justify-between text-xs">
            <span class="text-muted-foreground">Serapan Anggaran SIPD</span>
            <span class="font-mono text-sm font-bold text-violet-700 tabular-nums dark:text-violet-300">
              {{ program.sipd_budget?.absorption_pct ?? 0 }}%
            </span>
          </div>
          <div class="neu-inset-sm h-2.5 w-full overflow-hidden rounded-full p-[2px]">
            <div
              class="h-full rounded-full bg-gradient-to-r from-violet-500 to-fuchsia-400 transition-all duration-500"
              :style="{ width: `${Math.min(100, program.sipd_budget?.absorption_pct ?? 0)}%` }"
            />
          </div>
          <div class="flex flex-wrap items-center justify-between gap-1 text-[11px] text-muted-foreground">
            <span>{{ program.sipd_budget?.linked_count ?? 0 }} sub keg · {{ formatCurrencyIdr(program.sipd_budget?.realized ?? 0) }}</span>
          </div>
          <div v-if="program.sipd_budget?.by_funding_source?.length" class="flex flex-wrap gap-1 pt-0.5">
            <Badge
              v-for="fs in program.sipd_budget.by_funding_source"
              :key="fs.funding_source"
              variant="outline"
              class="neu-surface-sm border-0 text-[10px]"
            >
              {{ fs.funding_source }} ({{ fs.count }})
            </Badge>
          </div>
        </div>

        <div class="neu-inset flex flex-col justify-between gap-2 rounded-2xl p-4">
          <div class="flex items-center justify-between text-xs">
            <span class="text-muted-foreground">Triad Kinerja Indikator</span>
            <ShieldCheckIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
          </div>
          <div class="grid grid-cols-3 gap-2 pt-1 text-center">
            <div class="neu-surface-sm rounded-xl px-2 py-1.5">
              <div class="text-[10px] text-muted-foreground">OUTPUT</div>
              <div class="font-mono text-sm font-bold text-sky-700 tabular-nums dark:text-cyan-300">
                {{
                  program.level_performance?.output.reported_pct !== null &&
                  program.level_performance?.output.reported_pct !== undefined
                    ? `${program.level_performance.output.reported_pct}%`
                    : '—'
                }}
              </div>
            </div>
            <div class="neu-surface-sm rounded-xl px-2 py-1.5">
              <div class="text-[10px] text-muted-foreground">OUTCOME</div>
              <div class="font-mono text-sm font-bold text-emerald-700 tabular-nums dark:text-emerald-300">
                {{
                  program.level_performance?.outcome.reported_pct !== null &&
                  program.level_performance?.outcome.reported_pct !== undefined
                    ? `${program.level_performance.outcome.reported_pct}%`
                    : '—'
                }}
              </div>
            </div>
            <div class="neu-surface-sm rounded-xl px-2 py-1.5">
              <div class="text-[10px] text-muted-foreground">IKM</div>
              <div class="font-mono text-sm font-bold text-amber-700 tabular-nums dark:text-amber-300">
                {{
                  program.level_performance?.impact.reported_pct !== null &&
                  program.level_performance?.impact.reported_pct !== undefined
                    ? `${program.level_performance.impact.reported_pct}%`
                    : '—'
                }}
              </div>
            </div>
          </div>
          <span class="text-[11px] text-muted-foreground">Persentase rata-rata capaian indikator tiap level</span>
        </div>
      </div>

      <!-- Right: Circular Confidence Gauge + 5-Axis Radar Chart -->
      <div class="neu-inset grid gap-3 rounded-2xl p-4 sm:grid-cols-12 lg:col-span-5">
        <div class="flex flex-col items-center justify-center border-b border-border/50 pb-3 sm:col-span-5 sm:border-r sm:border-b-0 sm:pr-3 sm:pb-0">
          <div class="relative flex size-24 items-center justify-center">
            <svg class="-rotate-90 size-24" viewBox="0 0 88 88" aria-label="Skor Kepercayaan">
              <circle
                cx="44"
                cy="44"
                r="36"
                fill="none"
                stroke="currentColor"
                class="text-muted/80"
                stroke-width="7"
              />
              <circle
                cx="44"
                cy="44"
                r="36"
                fill="none"
                :stroke="confidenceStrokeColor"
                stroke-width="7"
                stroke-linecap="round"
                :stroke-dasharray="ringCircumference"
                :stroke-dashoffset="confidenceDashOffset"
                class="transition-all duration-700"
              />
            </svg>
            <div class="absolute inset-0 flex flex-col items-center justify-center">
              <span class="font-mono text-lg font-bold text-foreground tabular-nums">
                {{ program.confidence_score.toFixed(1) }}
              </span>
              <span class="text-[9px] tracking-wider text-muted-foreground uppercase">/ 100</span>
            </div>
          </div>
          <div class="mt-2 text-center text-[11px] font-medium text-foreground">Skor Kepercayaan</div>
          <div class="text-center text-[10px] text-muted-foreground">Bobot W1–W4 &amp; Temuan</div>
        </div>

        <div class="h-44 sm:col-span-7">
          <VChart :option="radarOption" autoresize class="size-full" />
        </div>
      </div>
    </div>
  </section>
</template>
