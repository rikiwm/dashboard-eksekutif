<script setup lang="ts">
import { computed } from 'vue';
import {
  CoinsIcon,
  LayersIcon,
  MessageSquareWarningIcon,
  ShieldCheckIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader } from '@/components/ui/card';
import { Progress } from '@/components/ui/progress';
import { formatCurrencyIdr, formatDateId } from '@/lib/formatters';
import type { GisSummary } from '../types';

const { summary } = defineProps<{
  summary: GisSummary;
}>();

const padRealizationPct = computed(() => {
  if (summary.total_pad_potential_idr <= 0) return 0;
  return Math.round((summary.total_pad_realized_idr / summary.total_pad_potential_idr) * 100);
});
</script>

<template>
  <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
    <Card size="sm" class="gap-1.5 py-2.5">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Potensi vs Realisasi PAD</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-muted-foreground">
          <CoinsIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="flex items-baseline justify-between gap-2">
          <span class="text-lg font-bold tabular-nums">{{ formatCurrencyIdr(summary.total_pad_realized_idr) }}</span>
          <Badge :variant="summary.pad_gap_pct > 25 ? 'destructive' : 'secondary'" class="px-1.5 py-0 text-[10px]">
            Gap {{ summary.pad_gap_pct }}%
          </Badge>
        </div>
        <Progress :model-value="padRealizationPct" class="h-1.5" />
        <p class="text-[11px] text-muted-foreground">
          Target Potensi: {{ formatCurrencyIdr(summary.total_pad_potential_idr) }}
        </p>
      </CardContent>
    </Card>

    <Card size="sm" class="gap-1.5 py-2.5">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Overlay Progul Lapangan</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-emerald-600">
          <ShieldCheckIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="text-lg font-bold tabular-nums">{{ summary.progul_total }} Titik Renaksi</div>
        <div class="flex flex-wrap gap-1.5">
          <Badge variant="default" class="px-1.5 py-0 text-[10px]">Terverifikasi: {{ summary.progul_verified }}</Badge>
          <Badge :variant="summary.progul_attention > 0 ? 'destructive' : 'secondary'" class="px-1.5 py-0 text-[10px]">
            Atensi: {{ summary.progul_attention }}
          </Badge>
        </div>
        <p class="text-[11px] text-muted-foreground">
          {{ summary.evidence_geotagged }} foto eviden ber-geotag EXIF
        </p>
      </CardContent>
    </Card>

    <Card size="sm" class="gap-1.5 py-2.5">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Sinyal Aduan Spasial</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-rose-500">
          <MessageSquareWarningIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="flex items-baseline justify-between gap-2">
          <span class="text-lg font-bold tabular-nums">{{ summary.issues_total }} Titik Aduan</span>
          <Badge :variant="summary.issues_near_progul > 0 ? 'destructive' : 'outline'" class="px-1.5 py-0 text-[10px]">
            {{ summary.issues_near_progul }} dekat Progul
          </Badge>
        </div>
        <p class="text-[11px] text-muted-foreground">
          Radius 600 m dari titik Progul fisik (pemicu R-IMP-02)
        </p>
      </CardContent>
    </Card>

    <Card size="sm" class="gap-1.5 py-2.5">
      <CardHeader class="flex flex-row items-center justify-between space-y-0 pb-0">
        <CardDescription class="text-xs font-medium">Cakupan Layer PostGIS</CardDescription>
        <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-primary">
          <LayersIcon class="size-3.5" />
        </div>
      </CardHeader>
      <CardContent class="flex flex-col gap-1.5">
        <div class="text-lg font-bold tabular-nums">{{ summary.total_features }} Fitur Spasial</div>
        <p class="text-[11px] text-muted-foreground">
          7 Layer Strategis (SRID 4326) · Pemutakhiran: {{ formatDateId(summary.last_updated_at) }}
        </p>
      </CardContent>
    </Card>
  </div>
</template>
