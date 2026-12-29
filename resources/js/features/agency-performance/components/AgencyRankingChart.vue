<script setup lang="ts">
import { computed, shallowRef } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart, GaugeChart, LineChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import {
    ActivityIcon,
    AlertTriangle,
    AwardIcon,
    BarChart3Icon,
    CheckCircle2,
    CpuIcon,
    MousePointerClick,
    TrendingUpIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Switch } from '@/components/ui/switch';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTheme } from '@/composables/useTheme';
import type { AgencyScorecard, SCurvePoint } from '../types';

use([CanvasRenderer, BarChart, LineChart, GaugeChart, GridComponent, TooltipComponent, LegendComponent]);

const props = defineProps<{
    scorecards: AgencyScorecard[];
    sCurve: SCurvePoint[];
    selectedAgencyId: string;
}>();

const emit = defineEmits<{
    selectAgency: [agencyId: string];
}>();

const { isDark } = useTheme();
const onlyActiveOpd = shallowRef(true);

const activeScorecards = computed(() => {
    const active = props.scorecards.filter((s) => s.has_activity);
    return active.length > 0 ? active : props.scorecards;
});

const displayedScorecards = computed(() => {
    if (!onlyActiveOpd.value) return props.scorecards;
    return activeScorecards.value;
});

const telemetrySummary = computed(() => {
    const list = activeScorecards.value;
    const avgComposite =
        list.length > 0
            ? Number((list.reduce((s, r) => s + r.composite_score, 0) / list.length).toFixed(1))
            : 0;
    const avgConfidence =
        list.length > 0
            ? Number((list.reduce((s, r) => s + r.confidence_score, 0) / list.length).toFixed(1))
            : 0;
    const totalAnomalies = list.reduce((s, r) => s + r.fin_phys_anomaly_count + r.r_opd_03_count, 0);
    const totalSlaBreach = list.reduce((s, r) => s + r.sla_breached_count, 0);
    return {
        activeCount: list.length,
        avgComposite,
        avgConfidence,
        totalAnomalies,
        totalSlaBreach,
        topLeaders: list.slice(0, 3),
    };
});

function formatCompactIdr(amount: number): string {
    if (amount >= 1_000_000_000) {
        return `Rp ${(amount / 1_000_000_000).toFixed(1)} M`;
    }
    if (amount >= 1_000_000) {
        return `Rp ${(amount / 1_000_000).toFixed(0)} Jt`;
    }
    return `Rp ${amount.toLocaleString('id-ID')}`;
}

const barChartOption = computed(() => {
    const dark = isDark.value;
    const chartRows = activeScorecards.value.slice(0, 10);

    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'shadow' },
            backgroundColor: dark ? 'rgba(15, 23, 42, 0.96)' : 'rgba(255, 255, 255, 0.96)',
            borderColor: dark ? 'rgba(56, 189, 248, 0.35)' : 'rgba(99, 102, 241, 0.3)',
            textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
        },
        legend: {
            top: 0,
            right: 0,
            textStyle: { color: dark ? '#94a3b8' : '#475569', fontSize: 11 },
            itemWidth: 10,
            itemHeight: 10,
            data: ['Keuangan (%)', 'Fisik Klaim (%)', 'Fisik Fakta (%)'],
        },
        grid: { top: 34, left: 40, right: 12, bottom: 26 },
        xAxis: {
            type: 'category',
            data: chartRows.map((s) => s.short_name),
            axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(100, 116, 139, 0.25)' } },
            axisLabel: { interval: 0, fontSize: 10, color: dark ? '#cbd5e1' : '#334155', fontFamily: 'monospace' },
        },
        yAxis: {
            type: 'value',
            max: 100,
            splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)', type: 'dashed' } },
            axisLabel: { formatter: '{value}%', color: dark ? '#94a3b8' : '#64748b', fontSize: 10 },
        },
        series: [
            {
                name: 'Keuangan (%)',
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
                            { offset: 0, color: '#818cf8' },
                            { offset: 1, color: '#4f46e5' },
                        ],
                    },
                },
                data: chartRows.map((s) => s.financial_pct),
            },
            {
                name: 'Fisik Klaim (%)',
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
                data: chartRows.map((s) => s.avg_physical_pct),
            },
            {
                name: 'Fisik Fakta (%)',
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
                data: chartRows.map((s) => s.avg_verified_physical_pct ?? 0),
            },
        ],
    };
});

const sCurveOption = computed(() => {
    const dark = isDark.value;
    return {
        backgroundColor: 'transparent',
        tooltip: {
            trigger: 'axis',
            backgroundColor: dark ? 'rgba(15, 23, 42, 0.96)' : 'rgba(255, 255, 255, 0.96)',
            borderColor: dark ? 'rgba(52, 211, 153, 0.35)' : 'rgba(16, 185, 129, 0.3)',
            textStyle: { color: dark ? '#f8fafc' : '#0f172a', fontSize: 12 },
        },
        legend: {
            top: 0,
            right: 0,
            textStyle: { color: dark ? '#94a3b8' : '#475569', fontSize: 10 },
            itemWidth: 12,
            itemHeight: 8,
            data: ['Rencana', 'Keuangan', 'Fisik Klaim', 'Fisik Fakta'],
        },
        grid: { top: 34, left: 40, right: 14, bottom: 26 },
        xAxis: {
            type: 'category',
            boundaryGap: false,
            data: props.sCurve.map((p) => p.period),
            axisLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.25)' : 'rgba(100, 116, 139, 0.25)' } },
            axisLabel: { color: dark ? '#cbd5e1' : '#334155', fontSize: 11, fontFamily: 'monospace' },
        },
        yAxis: {
            type: 'value',
            max: 100,
            splitLine: { lineStyle: { color: dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.22)', type: 'dashed' } },
            axisLabel: { formatter: '{value}%', color: dark ? '#94a3b8' : '#64748b', fontSize: 10 },
        },
        series: [
            {
                name: 'Rencana',
                type: 'line',
                smooth: true,
                symbol: 'none',
                lineStyle: { type: 'dashed', width: 2, color: dark ? '#94a3b8' : '#64748b' },
                itemStyle: { color: dark ? '#94a3b8' : '#64748b' },
                data: props.sCurve.map((p) => p.planned_pct),
            },
            {
                name: 'Keuangan',
                type: 'line',
                smooth: true,
                symbolSize: 6,
                lineStyle: { width: 2.5, color: '#6366f1' },
                itemStyle: { color: '#6366f1' },
                areaStyle: {
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: 'rgba(99, 102, 241, 0.22)' },
                            { offset: 1, color: 'rgba(99, 102, 241, 0.01)' },
                        ],
                    },
                },
                data: props.sCurve.map((p) => p.financial_pct),
            },
            {
                name: 'Fisik Klaim',
                type: 'line',
                smooth: true,
                symbolSize: 6,
                lineStyle: { width: 2.5, color: '#0ea5e9' },
                itemStyle: { color: '#0ea5e9' },
                data: props.sCurve.map((p) => p.physical_pct),
            },
            {
                name: 'Fisik Fakta',
                type: 'line',
                smooth: true,
                symbolSize: 7,
                lineStyle: { width: 3, color: '#10b981' },
                itemStyle: { color: '#10b981' },
                areaStyle: {
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 0,
                        y2: 1,
                        colorStops: [
                            { offset: 0, color: 'rgba(16, 185, 129, 0.30)' },
                            { offset: 1, color: 'rgba(16, 185, 129, 0.02)' },
                        ],
                    },
                },
                data: props.sCurve.map((p) => p.verified_physical_pct),
            },
        ],
    };
});

const compositeGaugeOption = computed(() => {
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
                                { offset: 0.5, color: '#0ea5e9' },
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
                    offsetCenter: [0, '28%'],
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
                data: [{ value: telemetrySummary.value.avgComposite, name: 'SKOR KOMPOSIT OPD' }],
            },
        ],
    };
});
</script>

<template>
    <div class="flex flex-col gap-5">
        <!-- Theme-Adaptive Neumorphic Agency Telemetry Cockpit -->
        <section class="neu-surface rounded-3xl p-5 text-foreground">
            <!-- Telemetry Top Bar -->
            <div class="mb-5 flex flex-wrap items-center justify-between gap-3 pb-1">
                <div class="flex items-center gap-3">
                    <div class="neu-inset-sm flex size-10 items-center justify-center rounded-xl text-indigo-600 dark:text-indigo-400">
                        <CpuIcon class="size-4" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-sm font-semibold tracking-wide text-foreground uppercase">
                                Telemetry Kinerja OPD &amp; Kurva-S Kota Padang
                            </h2>
                            <span class="neu-inset-sm inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 font-mono text-[10px] font-medium text-emerald-700 dark:text-emerald-300">
                                <span class="size-1.5 animate-pulse rounded-full bg-emerald-500 dark:bg-emerald-400" />
                                {{ telemetrySummary.activeCount }} OPD AKTIF
                            </span>
                        </div>
                        <p class="text-xs text-muted-foreground">
                            Deteksi real-time selisih keuangan–fisik (R-OPD-02), trajektori Kurva-S Q1–Q4, dan indeks komposit OPD
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 font-mono text-[11px]">
                    <span class="neu-inset-sm rounded-full px-3 py-1 text-cyan-700 dark:text-cyan-300">
                        KEPERCAYAAN: {{ telemetrySummary.avgConfidence }}/100
                    </span>
                    <span
                        class="neu-inset-sm rounded-full px-3 py-1"
                        :class="
                            telemetrySummary.totalAnomalies > 0
                                ? 'text-rose-700 dark:text-rose-300'
                                : 'text-emerald-700 dark:text-emerald-300'
                        "
                    >
                        ANOMALI RULE: {{ telemetrySummary.totalAnomalies }}
                    </span>
                    <span
                        class="neu-inset-sm rounded-full px-3 py-1"
                        :class="
                            telemetrySummary.totalSlaBreach > 0
                                ? 'text-amber-700 dark:text-amber-300'
                                : 'text-emerald-700 dark:text-emerald-300'
                        "
                    >
                        SLA BREACH: {{ telemetrySummary.totalSlaBreach }}
                    </span>
                </div>
            </div>

            <!-- 3-Chart Telemetry Grid -->
            <div class="grid gap-4 lg:grid-cols-12">
                <!-- Chart 1: Bar Comparison -->
                <div class="neu-inset flex flex-col rounded-2xl p-4 lg:col-span-5">
                    <div class="mb-2 flex items-center justify-between">
                        <div class="flex items-center gap-2 text-xs font-medium text-foreground">
                            <BarChart3Icon class="size-3.5 text-indigo-600 dark:text-indigo-400" />
                            <span>Keuangan vs Fisik Klaim vs Fisik Fakta</span>
                        </div>
                        <span class="font-mono text-[10px] text-muted-foreground">PER OPD</span>
                    </div>
                    <div class="h-64 w-full">
                        <VChart :option="barChartOption" autoresize class="size-full" />
                    </div>
                </div>

                <!-- Chart 2: Area S-Curve -->
                <div class="neu-inset flex flex-col rounded-2xl p-4 lg:col-span-4">
                    <div class="mb-2 flex items-center justify-between">
                        <div class="flex items-center gap-2 text-xs font-medium text-foreground">
                            <TrendingUpIcon class="size-3.5 text-emerald-600 dark:text-emerald-400" />
                            <span>Kurva-S (S-Curve) Triwulanan</span>
                        </div>
                        <span class="font-mono text-[10px] text-muted-foreground">Q1–Q4</span>
                    </div>
                    <div class="h-64 w-full">
                        <VChart :option="sCurveOption" autoresize class="size-full" />
                    </div>
                </div>

                <!-- Chart 3: Composite Score Gauge + Top 3 OPD Leaderboard -->
                <div class="neu-inset flex flex-col justify-between gap-2 rounded-2xl p-4 lg:col-span-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2 text-xs font-medium text-foreground">
                            <ActivityIcon class="size-3.5 text-cyan-600 dark:text-cyan-400" />
                            <span>Komposit &amp; Top OPD</span>
                        </div>
                        <AwardIcon class="size-3.5 text-amber-600 dark:text-amber-400" />
                    </div>

                    <div class="h-36 w-full">
                        <VChart :option="compositeGaugeOption" autoresize class="size-full" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <button
                            v-for="leader in telemetrySummary.topLeaders"
                            :key="leader.agency_id"
                            type="button"
                            class="neu-btn flex items-center justify-between rounded-xl px-2.5 py-1.5 text-left text-xs"
                            :class="selectedAgencyId === leader.agency_id ? 'ring-2 ring-cyan-500/60' : ''"
                            @click="emit('selectAgency', leader.agency_id)"
                        >
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-[11px] font-bold text-cyan-700 dark:text-cyan-300">#{{ leader.rank }}</span>
                                <span class="font-medium text-foreground">{{ leader.short_name }}</span>
                            </div>
                            <span class="font-mono text-[11px] font-bold text-emerald-700 tabular-nums dark:text-emerald-300">
                                {{ leader.composite_score.toFixed(1) }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- Agency Ranking & Scorecard Table (Compact) -->
        <Card size="sm" class="gap-2.5 py-3">
            <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2">
                <div>
                    <CardTitle class="text-sm font-semibold">Ranking &amp; Scorecard Kinerja OPD</CardTitle>
                    <CardDescription class="flex items-center gap-1.5 text-xs">
                        <MousePointerClick class="size-3.5" />
                        Klik baris OPD untuk memfilter Sub Kegiatan, e-Kinerja, dan Layanan Publik OPD tersebut.
                    </CardDescription>
                </div>
                <div class="flex items-center gap-2">
                    <label class="neu-inset-sm flex cursor-pointer items-center gap-2 rounded-xl px-2.5 py-1 text-[11px]">
                        <span>Hanya OPD aktif</span>
                        <Switch v-model="onlyActiveOpd" size="sm" />
                    </label>
                    <Badge variant="outline" class="neu-inset-sm border-0 px-2 py-0.5 text-[10px]">
                        {{ displayedScorecards.length }} OPD
                    </Badge>
                </div>
            </CardHeader>
            <CardContent>
                <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                    <Table>
                        <TableHeader>
                            <TableRow class="border-border/40 hover:bg-transparent">
                                <TableHead class="w-12 text-xs">Rank</TableHead>
                                <TableHead class="text-xs">OPD</TableHead>
                                <TableHead class="text-right text-xs">Keuangan</TableHead>
                                <TableHead class="text-right text-xs">Fisik (Klaim / Fakta)</TableHead>
                                <TableHead class="text-right text-xs">e-Kinerja</TableHead>
                                <TableHead class="text-center text-xs">SLA</TableHead>
                                <TableHead class="text-center text-xs">Kepercayaan</TableHead>
                                <TableHead class="text-center text-xs">Uji Petik</TableHead>
                                <TableHead class="text-center text-xs">Temuan</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-if="displayedScorecards.length === 0">
                                <TableCell colspan="9" class="py-6 text-center text-xs text-muted-foreground">
                                    Belum ada data scorecard OPD.
                                </TableCell>
                            </TableRow>
                            <TableRow
                                v-for="row in displayedScorecards"
                                :key="row.agency_id"
                                class="cursor-pointer border-border/30 transition-colors hover:bg-foreground/[0.03]"
                                :class="selectedAgencyId === row.agency_id ? 'bg-primary/8' : ''"
                                @click="emit('selectAgency', row.agency_id)"
                            >
                                <TableCell class="py-1.5">
                                    <Badge
                                        :variant="row.rank <= 3 ? 'default' : 'outline'"
                                        class="px-1.5 py-0 font-mono text-[10px] tabular-nums"
                                    >
                                        #{{ row.rank }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="py-1.5">
                                    <div class="text-xs font-semibold">{{ row.short_name }}</div>
                                    <div class="text-[11px] text-muted-foreground">
                                        {{ formatCompactIdr(row.total_budget_realized) }} / {{ formatCompactIdr(row.total_budget_ceiling) }}
                                    </div>
                                </TableCell>
                                <TableCell class="py-1.5 text-right font-mono text-xs font-semibold tabular-nums">
                                    {{ row.financial_pct.toFixed(1) }}%
                                </TableCell>
                                <TableCell class="py-1.5 text-right tabular-nums">
                                    <div class="font-mono text-xs">{{ row.avg_physical_pct.toFixed(1) }}%</div>
                                    <div class="text-[11px]">
                                        <span v-if="row.avg_verified_physical_pct !== null" class="font-mono font-medium text-emerald-600 dark:text-emerald-400">
                                            Fakta {{ row.avg_verified_physical_pct.toFixed(1) }}%
                                        </span>
                                        <span v-else class="text-muted-foreground">Belum diuji</span>
                                    </div>
                                </TableCell>
                                <TableCell class="py-1.5 text-right font-mono text-xs tabular-nums">
                                    <div class="flex flex-col items-end gap-0.5">
                                        <span>{{ row.ekinerja_avg_pct !== null ? `${row.ekinerja_avg_pct.toFixed(1)}%` : '—' }}</span>
                                        <Badge v-if="row.r_opd_03_count > 0" variant="destructive" class="px-1.5 py-0 text-[9px]">
                                            R-OPD-03
                                        </Badge>
                                    </div>
                                </TableCell>
                                <TableCell class="py-1.5 text-center">
                                    <Badge
                                        v-if="row.services_count > 0"
                                        :variant="row.sla_breached_count > 0 ? 'destructive' : 'secondary'"
                                        class="px-1.5 py-0 text-[10px]"
                                    >
                                        <CheckCircle2 v-if="row.sla_breached_count === 0" class="size-2.5" />
                                        {{ row.sla_compliant_count }}/{{ row.services_count }}
                                    </Badge>
                                    <span v-else class="text-xs text-muted-foreground">—</span>
                                </TableCell>
                                <TableCell class="py-1.5 text-center tabular-nums">
                                    <Badge :variant="row.confidence_score < 60 ? 'destructive' : 'secondary'" class="px-1.5 py-0 font-mono text-[10px]">
                                        {{ row.has_activity ? `${row.confidence_score.toFixed(0)}/100` : '—' }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="py-1.5 text-center text-xs">
                                    <span v-if="row.field_visit_summary.total === 0" class="text-muted-foreground">—</span>
                                    <div v-else class="flex items-center justify-center gap-1">
                                        <Badge v-if="row.field_visit_summary.tidak_sesuai > 0" variant="destructive" class="px-1.5 py-0 text-[10px]">
                                            <AlertTriangle class="size-2.5" />
                                            {{ row.field_visit_summary.tidak_sesuai }} TS
                                        </Badge>
                                        <Badge v-else variant="outline" class="px-1.5 py-0 text-[10px]">
                                            {{ row.field_visit_summary.sesuai }}/{{ row.field_visit_summary.total }}
                                        </Badge>
                                    </div>
                                </TableCell>
                                <TableCell class="py-1.5 text-center">
                                    <Badge :variant="row.open_findings_count > 0 ? 'destructive' : 'outline'" class="px-1.5 py-0 text-[10px]">
                                        {{ row.open_findings_count }}
                                    </Badge>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
