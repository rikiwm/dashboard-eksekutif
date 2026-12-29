<script setup lang="ts">
import { computed } from 'vue';
import { Activity, AlertTriangle, CheckCircle2, ClipboardCheck, Wallet } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { AgencyPerformanceSummary } from '../types';

const props = defineProps<{
    summary: AgencyPerformanceSummary;
}>();

function formatCompactIdr(amount: number): string {
    if (amount >= 1_000_000_000_000) {
        return `Rp ${(amount / 1_000_000_000_000).toFixed(2)} T`;
    }
    if (amount >= 1_000_000_000) {
        return `Rp ${(amount / 1_000_000_000).toFixed(1)} M`;
    }
    if (amount >= 1_000_000) {
        return `Rp ${(amount / 1_000_000).toFixed(0)} Jt`;
    }
    return `Rp ${amount.toLocaleString('id-ID')}`;
}

const slaCompliancePct = computed(() => {
    if (props.summary.total_services === 0) return 0;
    return Math.round((props.summary.sla_compliant_count / props.summary.total_services) * 100);
});

const verificationCoveragePct = computed(() => {
    if (props.summary.total_sampleable_count === 0) return 0;
    return Math.round(
        (props.summary.verified_samples_count / props.summary.total_sampleable_count) * 100,
    );
});
</script>

<template>
    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
        <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
                <CardTitle class="text-xs font-medium text-muted-foreground">Serapan APBD OPD</CardTitle>
                <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-foreground">
                    <Wallet class="size-3.5" />
                </div>
            </CardHeader>
            <CardContent class="flex flex-col gap-1.5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-mono text-lg font-bold tabular-nums">
                        {{ summary.overall_financial_pct.toFixed(1) }}%
                    </span>
                    <span class="text-[11px] text-muted-foreground tabular-nums">
                        {{ summary.total_sub_activities }} sub kegiatan
                    </span>
                </div>
                <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-primary/80 to-primary transition-all duration-700 ease-out"
                        :style="{ width: `${Math.min(100, summary.overall_financial_pct)}%` }"
                    />
                </div>
                <p class="text-[11px] leading-tight text-muted-foreground tabular-nums">
                    {{ formatCompactIdr(summary.total_budget_realized) }} dari
                    {{ formatCompactIdr(summary.total_budget_ceiling) }}
                </p>
            </CardContent>
        </Card>

        <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
                <CardTitle class="text-xs font-medium text-muted-foreground">Fisik Klaim vs Fakta</CardTitle>
                <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-foreground">
                    <Activity class="size-3.5" />
                </div>
            </CardHeader>
            <CardContent class="flex flex-col gap-1.5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-mono text-lg font-bold tabular-nums">
                        {{ summary.avg_physical_pct.toFixed(1) }}%
                    </span>
                    <span class="text-xs font-medium text-muted-foreground tabular-nums">
                        Fakta:
                        <strong class="font-mono text-emerald-600 dark:text-emerald-400">
                            {{
                                summary.avg_verified_physical_pct !== null
                                    ? `${summary.avg_verified_physical_pct.toFixed(1)}%`
                                    : 'Belum diuji'
                            }}
                        </strong>
                    </span>
                </div>
                <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-primary/80 to-primary transition-all duration-700 ease-out"
                        :style="{ width: `${Math.min(100, summary.avg_verified_physical_pct ?? summary.avg_physical_pct)}%` }"
                    />
                </div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] leading-tight text-muted-foreground">Kurva-S: {{ summary.avg_planned_pct.toFixed(1) }}%</span>
                    <Badge
                        v-if="summary.fin_phys_anomaly_count > 0"
                        variant="destructive"
                        class="px-1.5 py-0 text-[10px]"
                    >
                        <AlertTriangle class="size-2.5" />
                        {{ summary.fin_phys_anomaly_count }} Gap R-OPD-02
                    </Badge>
                    <Badge v-else variant="secondary" class="px-1.5 py-0 text-[10px]">
                        <CheckCircle2 class="size-2.5" />
                        Selaras
                    </Badge>
                </div>
            </CardContent>
        </Card>

        <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
                <CardTitle class="text-xs font-medium text-muted-foreground">Kepatuhan SLA Layanan</CardTitle>
                <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-foreground">
                    <CheckCircle2 class="size-3.5" />
                </div>
            </CardHeader>
            <CardContent class="flex flex-col gap-1.5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-mono text-lg font-bold tabular-nums">
                        {{ summary.sla_compliant_count }} / {{ summary.total_services }}
                    </span>
                    <span class="text-[11px] font-medium text-muted-foreground tabular-nums">
                        {{ slaCompliancePct }}% patuh
                    </span>
                </div>
                <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-primary/80 to-primary transition-all duration-700 ease-out"
                        :style="{ width: `${Math.min(100, slaCompliancePct)}%` }"
                    />
                </div>
                <div class="flex items-center justify-between gap-2 text-[11px] leading-tight">
                    <span class="text-muted-foreground tabular-nums">
                        IKM Rata-rata:
                        <strong class="font-mono text-foreground">
                            {{ summary.avg_satisfaction_score !== null ? summary.avg_satisfaction_score.toFixed(1) : '—' }}
                        </strong>
                    </span>
                    <Badge
                        v-if="summary.sla_breached_count > 0"
                        variant="destructive"
                        class="px-1.5 py-0 text-[10px]"
                    >
                        {{ summary.sla_breached_count }} Melanggar SLA
                    </Badge>
                </div>
            </CardContent>
        </Card>

        <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
            <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
                <CardTitle class="text-xs font-medium text-muted-foreground">Uji Petik Tim Khusus</CardTitle>
                <div
                    class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg"
                    :class="summary.open_findings_count > 0 ? 'text-destructive' : 'text-foreground'"
                >
                    <ClipboardCheck class="size-3.5" />
                </div>
            </CardHeader>
            <CardContent class="flex flex-col gap-1.5">
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-mono text-lg font-bold tabular-nums">
                        {{ summary.verified_samples_count }} / {{ summary.total_sampleable_count }}
                    </span>
                    <span class="text-[11px] text-muted-foreground tabular-nums">
                        {{ verificationCoveragePct }}% tersampel
                    </span>
                </div>
                <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
                    <div
                        class="h-full rounded-full bg-gradient-to-r from-primary/80 to-primary transition-all duration-700 ease-out"
                        :style="{ width: `${Math.min(100, verificationCoveragePct)}%` }"
                    />
                </div>
                <div class="flex items-center justify-between gap-2 text-[11px] leading-tight">
                    <span class="text-muted-foreground">Temuan Rule Engine aktif</span>
                    <Badge :variant="summary.open_findings_count > 0 ? 'destructive' : 'secondary'" class="px-1.5 py-0 text-[10px]">
                        {{ summary.open_findings_count }} Temuan
                    </Badge>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
