<script setup lang="ts">
import { computed } from 'vue';
import {
  GlobeIcon,
  ShieldCheckIcon,
  TargetIcon,
  TrendingUpIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader } from '@/components/ui/card';
import { formatCurrencyIdr, formatPercent } from '@/lib/formatters';
import type { FlagshipProgram } from '@/types/domain';

const { programs } = defineProps<{
  programs: FlagshipProgram[];
}>();

const stats = computed(() => {
  const total = programs.length;
  const active = programs.filter((p) => p.status === 'active').length;
  const draft = programs.filter((p) => p.status === 'draft' || p.status === 'submitted').length;
  const totalBudget = programs.reduce((acc, p) => acc + p.budget_ceiling, 0);

  const avgReported = total > 0 ? programs.reduce((acc, p) => acc + p.reported_progress_pct, 0) / total : 0;
  const avgVerified = total > 0 ? programs.reduce((acc, p) => acc + p.verified_progress_pct, 0) / total : 0;
  const gap = Math.max(0, avgReported - avgVerified);

  const verifiedCount = programs.filter((p) =>
    ['verified_field', 'verified_doc'].includes(p.verification_status),
  ).length;
  const attentionCount = programs.filter((p) =>
    ['mismatch', 'needs_clarification'].includes(p.verification_status),
  ).length;

  const publicPublished = programs.filter((p) => p.is_public_published && p.status === 'active').length;

  return {
    total,
    active,
    draft,
    totalBudget,
    avgReported,
    avgVerified,
    gap,
    verifiedCount,
    attentionCount,
    publicPublished,
  };
});
</script>

<template>
  <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
    <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Total Progul &amp; Pagu</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-primary">
          <TargetIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="text-lg font-bold tabular-nums">{{ stats.total }} Program Unggulan</div>
        <div class="flex flex-wrap gap-1">
          <Badge variant="default" class="px-1.5 py-0 text-[10px]">Aktif: {{ stats.active }}</Badge>
          <Badge variant="outline" class="px-1.5 py-0 text-[10px]">Draft/Ajuan: {{ stats.draft }}</Badge>
        </div>
        <p class="text-[11px] leading-tight text-muted-foreground">Total Pagu: {{ formatCurrencyIdr(stats.totalBudget) }}</p>
      </CardContent>
    </Card>

    <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Rata-rata Klaim vs Fakta</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-sky-600">
          <TrendingUpIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="flex items-baseline justify-between gap-2">
          <span class="font-mono text-lg font-bold tabular-nums">{{ formatPercent(stats.avgVerified) }}</span>
          <Badge :variant="stats.gap > 15 ? 'destructive' : 'secondary'" class="px-1.5 py-0 text-[10px]">
            Gap {{ formatPercent(stats.gap) }}
          </Badge>
        </div>
        <div class="neu-inset-sm h-1.5 w-full overflow-hidden rounded-full">
          <div
            class="h-full rounded-full bg-gradient-to-r from-primary/80 to-primary transition-all duration-700 ease-out"
            :style="{ width: `${Math.min(100, stats.avgVerified)}%` }"
          />
        </div>
        <p class="text-[11px] leading-tight text-muted-foreground">Klaim OPD: {{ formatPercent(stats.avgReported) }}</p>
      </CardContent>
    </Card>

    <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Status Fakta Lapangan</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-emerald-600">
          <ShieldCheckIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="text-lg font-bold tabular-nums">{{ stats.verifiedCount }} Terverifikasi</div>
        <div class="flex flex-wrap gap-1">
          <Badge :variant="stats.attentionCount > 0 ? 'destructive' : 'secondary'" class="px-1.5 py-0 text-[10px]">
            Butuh Atensi: {{ stats.attentionCount }}
          </Badge>
        </div>
        <p class="text-[11px] leading-tight text-muted-foreground">Berdasarkan desk review &amp; kunjungan Tim Khusus</p>
      </CardContent>
    </Card>

    <Card size="sm" class="relative overflow-hidden gap-1.5 py-2.5 transition-colors duration-300">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Publikasi padang.go.id</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-violet-600">
          <GlobeIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="flex items-center gap-2">
          <span class="text-lg font-bold tabular-nums">{{ stats.publicPublished }} Terekspos</span>
          <span class="inline-flex size-2 animate-pulse rounded-full bg-emerald-500" />
        </div>
        <p class="text-[11px] leading-tight text-muted-foreground">
          Read-Only Public API (<code class="font-mono text-[10px]">/api/public/v1/progul</code>)
        </p>
      </CardContent>
    </Card>
  </div>
</template>
