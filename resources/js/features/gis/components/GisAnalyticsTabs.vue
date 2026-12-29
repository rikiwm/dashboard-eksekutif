<script setup lang="ts">
import { computed } from 'vue';
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart } from 'echarts/charts';
import { GridComponent, LegendComponent, TooltipComponent } from 'echarts/components';
import VChart from 'vue-echarts';
import { CrosshairIcon } from '@lucide/vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatCurrencyIdr, formatLayerName, formatPercent } from '@/lib/formatters';
import type { GisFeatureItem, GisSelection, GisSpatialAnomaly } from '../types';

use([CanvasRenderer, BarChart, GridComponent, TooltipComponent, LegendComponent]);

const props = defineProps<{
  features: GisFeatureItem[];
  anomalies: GisSpatialAnomaly[];
}>();

const emit = defineEmits<{
  focus: [lat: number, lng: number, selection?: GisSelection];
}>();

const padRows = computed(() =>
  props.features
    .filter((f) => f.layer === 'potensi_pad')
    .map((f) => ({
      item: f,
      potential: Number(f.properties.potential_idr ?? 0),
      realized: Number(f.properties.realized_idr ?? 0),
      gapPct: Number(f.properties.gap_pct ?? 0),
    })),
);

const padChartOption = computed(() => ({
  tooltip: { trigger: 'axis', axisPointer: { type: 'shadow' } },
  legend: { bottom: 0 },
  grid: { left: 16, right: 16, top: 16, bottom: 40, containLabel: true },
  xAxis: {
    type: 'category',
    data: padRows.value.map((r) => r.item.district ?? r.item.name),
    axisLabel: { fontSize: 11 },
  },
  yAxis: {
    type: 'value',
    axisLabel: { formatter: (val: number) => `${(val / 1_000_000_000).toFixed(0)}M` },
  },
  series: [
    {
      name: 'Potensi PAD',
      type: 'bar',
      data: padRows.value.map((r) => r.potential),
      itemStyle: { color: '#94a3b8', borderRadius: [4, 4, 0, 0] },
    },
    {
      name: 'Realisasi PAD',
      type: 'bar',
      data: padRows.value.map((r) => r.realized),
      itemStyle: { color: '#0ea5e9', borderRadius: [4, 4, 0, 0] },
    },
  ],
}));
</script>

<template>
  <Tabs default-value="pad" class="flex flex-col gap-3">
    <TabsList class="w-fit">
      <TabsTrigger value="pad">Potensi vs Realisasi PAD ({{ padRows.length }})</TabsTrigger>
      <TabsTrigger value="anomalies">Overlay Verifikasi Spasial ({{ anomalies.length }})</TabsTrigger>
      <TabsTrigger value="matrix">Matriks Fitur Spasial ({{ features.length }})</TabsTrigger>
    </TabsList>

    <TabsContent value="pad">
      <Card size="sm" class="gap-2.5 py-3">
        <CardHeader>
          <CardTitle class="text-sm font-semibold">Gap Potensi vs Realisasi PAD per Kawasan</CardTitle>
          <CardDescription class="text-xs">Klik tombol Fokus Peta untuk mengarahkan kamera peta ke kawasan terkait</CardDescription>
        </CardHeader>
        <CardContent class="grid gap-4 lg:grid-cols-12">
          <div class="neu-inset h-56 rounded-xl p-2 lg:col-span-6">
            <VChart :option="padChartOption" autoresize />
          </div>
          <div class="neu-inset overflow-x-auto rounded-xl p-1.5 lg:col-span-6">
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>Kawasan</TableHead>
                  <TableHead class="text-right">Potensi</TableHead>
                  <TableHead class="text-right">Realisasi</TableHead>
                  <TableHead class="text-right">Gap</TableHead>
                  <TableHead class="text-right">Peta</TableHead>
                </TableRow>
              </TableHeader>
              <TableBody>
                <TableRow v-for="row in padRows" :key="row.item.id">
                  <TableCell class="whitespace-normal font-medium">{{ row.item.name }}</TableCell>
                  <TableCell class="text-right text-xs">{{ formatCurrencyIdr(row.potential) }}</TableCell>
                  <TableCell class="text-right text-xs font-semibold">{{ formatCurrencyIdr(row.realized) }}</TableCell>
                  <TableCell class="text-right">
                    <Badge :variant="row.gapPct > 25 ? 'destructive' : 'secondary'">{{ row.gapPct }}%</Badge>
                  </TableCell>
                  <TableCell class="text-right">
                    <Button
                      v-if="row.item.latitude && row.item.longitude"
                      size="xs"
                      variant="ghost"
                      @click="emit('focus', row.item.latitude, row.item.longitude, { kind: 'feature', item: row.item })"
                    >
                      <CrosshairIcon data-icon="inline-start" />
                      <span>Fokus</span>
                    </Button>
                  </TableCell>
                </TableRow>
              </TableBody>
            </Table>
          </div>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="anomalies">
      <Card size="sm" class="gap-2.5 py-3">
        <CardHeader>
          <CardTitle class="text-sm font-semibold">Anomali Verifikasi Spasial (Progul &amp; Aduan Radius 600 m)</CardTitle>
          <CardDescription class="text-xs">Daftar lokasi Renaksi Progul dengan status mismatch/klarifikasi atau memiliki aduan warga berdekatan</CardDescription>
        </CardHeader>
        <CardContent>
          <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Renaksi Progul</TableHead>
                <TableHead>OPD</TableHead>
                <TableHead class="text-right">Klaim / Fakta</TableHead>
                <TableHead class="text-right">Aduan &lt; 600 m</TableHead>
                <TableHead>Status</TableHead>
                <TableHead class="text-right">Aksi</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="a in anomalies" :key="a.action_plan_id">
                <TableCell class="whitespace-normal">
                  <div class="flex flex-col">
                    <span class="font-medium">{{ a.title }}</span>
                    <span class="text-xs text-muted-foreground">{{ a.program_code }}</span>
                  </div>
                </TableCell>
                <TableCell>{{ a.agency ?? '—' }}</TableCell>
                <TableCell class="text-right text-xs">
                  {{ formatPercent(a.reported_progress_pct) }} / <strong>{{ formatPercent(a.verified_progress_pct) }}</strong>
                </TableCell>
                <TableCell class="text-right">
                  <Badge :variant="a.nearby_negative_issues > 0 ? 'destructive' : 'outline'">
                    {{ a.nearby_negative_issues }} aduan
                  </Badge>
                </TableCell>
                <TableCell><StatusBadge :status="a.verification_status" /></TableCell>
                <TableCell class="text-right">
                  <Button size="xs" variant="outline" @click="emit('focus', a.latitude, a.longitude)">
                    <CrosshairIcon data-icon="inline-start" />
                    <span>Fokus Peta</span>
                  </Button>
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
          </div>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="matrix">
      <Card size="sm" class="gap-2.5 py-3">
        <CardHeader>
          <CardTitle class="text-sm font-semibold">Matriks Fitur Layer Aktif</CardTitle>
        </CardHeader>
        <CardContent>
          <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>Layer</TableHead>
                <TableHead>Nama Fitur</TableHead>
                <TableHead>Kecamatan</TableHead>
                <TableHead>Koordinat</TableHead>
                <TableHead class="text-right">Peta</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="feat in features" :key="feat.id">
                <TableCell><Badge variant="secondary">{{ formatLayerName(feat.layer) }}</Badge></TableCell>
                <TableCell class="whitespace-normal font-medium">{{ feat.name }}</TableCell>
                <TableCell>{{ feat.district ?? '—' }}</TableCell>
                <TableCell class="font-mono text-xs">
                  {{ feat.latitude?.toFixed(4) }}, {{ feat.longitude?.toFixed(4) }}
                </TableCell>
                <TableCell class="text-right">
                  <Button
                    v-if="feat.latitude && feat.longitude"
                    size="xs"
                    variant="ghost"
                    @click="emit('focus', feat.latitude, feat.longitude, { kind: 'feature', item: feat })"
                  >
                    <CrosshairIcon data-icon="inline-start" />
                    <span>Fokus</span>
                  </Button>
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
          </div>
        </CardContent>
      </Card>
    </TabsContent>
  </Tabs>
</template>
