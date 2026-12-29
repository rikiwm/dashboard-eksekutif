<script setup lang="ts">
import { computed, reactive, ref, shallowRef, useTemplateRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { UploadIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Badge } from '@/components/ui/badge';
import { api } from '@/lib/api';
import type { ApiEnvelope } from '@/types/domain';
import GisAnalyticsTabs from '@/features/gis/components/GisAnalyticsTabs.vue';
import GisInspectorPanel from '@/features/gis/components/GisInspectorPanel.vue';
import GisKpiStrip from '@/features/gis/components/GisKpiStrip.vue';
import GisLayerPanel from '@/features/gis/components/GisLayerPanel.vue';
import GisMapCanvas from '@/features/gis/components/GisMapCanvas.vue';
import KebencanaanPanel from '@/features/gis/components/KebencanaanPanel.vue';
import {
  DISTRICT_COLORS,
  LAYER_META,
  type BasemapStyle,
  type GisPayload,
  type GisSelection,
  type StrategicLayerKey,
} from '@/features/gis/types';

const mapCanvasRef = useTemplateRef<InstanceType<typeof GisMapCanvas>>('mapCanvasRef');

const searchQuery = shallowRef('');
const selectedDistrict = shallowRef('all');
const activeLayers = ref<StrategicLayerKey[]>(LAYER_META.map((m) => m.key));
const showProgul = shallowRef(true);
const showIssues = shallowRef(true);
const showEvidences = shallowRef(true);
const showGeofence = shallowRef(true);
const basemap = shallowRef<BasemapStyle>('osm');

const activeGisTab = shallowRef<'kebencanaan' | 'strategis'>('strategis');
const inspectorOpen = shallowRef(false);
const activeSelection = ref<GisSelection | null>(null);
const geoDialogOpen = shallowRef(false);
const importingGeo = shallowRef(false);
const geoFile = shallowRef<File | null>(null);
const geoForm = reactive({
  layer: 'potensi_pad' as StrategicLayerKey,
});

const { data: gisData, isPending, refetch } = useQuery({
  queryKey: ['gis-features'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<GisPayload>>('/gis/features');
    return res.data.data;
  },
});

function handleGeoFileChange(event: Event): void {
  const input = event.target as HTMLInputElement;
  geoFile.value = input.files?.[0] ?? null;
}

async function submitGeoJsonImport(): Promise<void> {
  if (!geoFile.value) {
    toast.error('Pilih file .geojson / .json terlebih dahulu.');
    return;
  }
  importingGeo.value = true;
  try {
    const fd = new FormData();
    fd.append('layer', geoForm.layer);
    fd.append('file', geoFile.value);
    const { data } = await api.post<ApiEnvelope<{ imported_count: number; layer: string }>>(
      '/gis/import-geojson',
      fd,
      { headers: { 'Content-Type': 'multipart/form-data' } },
    );
    toast.success(`Berhasil mengimpor ${data.data.imported_count} fitur ke layer ${data.data.layer}.`);
    geoDialogOpen.value = false;
    geoFile.value = null;
    await refetch();
  } catch {
    toast.error('Gagal mengimpor file GeoJSON.');
  } finally {
    importingGeo.value = false;
  }
}

const normalizedQuery = computed(() => searchQuery.value.trim().toLowerCase());

const filteredFeatures = computed(() => {
  const list = gisData.value?.layers ?? [];
  return list.filter((feat) => {
    if (!activeLayers.value.includes(feat.layer)) return false;
    if (feat.layer !== 'batas_wilayah' && selectedDistrict.value !== 'all' && feat.district !== selectedDistrict.value) {
      return false;
    }
    if (normalizedQuery.value) {
      const hay = `${feat.name} ${feat.code ?? ''} ${feat.district ?? ''}`.toLowerCase();
      if (!hay.includes(normalizedQuery.value)) return false;
    }
    return true;
  });
});

const filteredProgul = computed(() => {
  const list = gisData.value?.progul_points ?? [];
  if (!normalizedQuery.value) return list;
  return list.filter((p) =>
    `${p.title} ${p.program_name ?? ''} ${p.location_name ?? ''}`.toLowerCase().includes(normalizedQuery.value),
  );
});

const filteredIssues = computed(() => {
  const list = gisData.value?.issue_points ?? [];
  return list.filter((i) => {
    if (selectedDistrict.value !== 'all' && i.district !== selectedDistrict.value) return false;
    if (normalizedQuery.value) {
      return `${i.title} ${i.category} ${i.district ?? ''}`.toLowerCase().includes(normalizedQuery.value);
    }
    return true;
  });
});

const filteredEvidences = computed(() => {
  const list = gisData.value?.evidence_points ?? [];
  if (!normalizedQuery.value) return list;
  return list.filter((e) =>
    `${e.title} ${e.category}`.toLowerCase().includes(normalizedQuery.value),
  );
});

const districtPills = computed(() => {
  const counts = new Map<string, number>();
  for (const feat of gisData.value?.layers ?? []) {
    if (feat.layer === 'batas_wilayah' && feat.district) {
      counts.set(feat.district, (counts.get(feat.district) ?? 0) + 1);
    }
  }
  return Array.from(counts.entries())
    .map(([name, count]) => ({
      name,
      count,
      color: DISTRICT_COLORS[name] ?? '#64748b',
    }))
    .sort((a, b) => a.name.localeCompare(b.name));
});

function toggleDistrictFilter(district: string): void {
  selectedDistrict.value = selectedDistrict.value === district ? 'all' : district;
}

function handleMapSelect(selection: GisSelection): void {
  activeSelection.value = selection;
  inspectorOpen.value = true;
}

function handleFocusLocation(lat: number, lng: number, selection?: GisSelection): void {
  mapCanvasRef.value?.flyTo(lng, lat, 15.2);
  if (selection) {
    activeSelection.value = selection;
    inspectorOpen.value = true;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-col gap-0.5">
        <h1 class="text-xl font-bold tracking-tight">GIS / Peta Strategis Kota Padang (PostGIS)</h1>
        <p class="text-xs text-muted-foreground">
          Peta interaktif 7 layer strategis dengan overlay verifikasi Renaksi Progul, Foto Eviden EXIF, dan Aduan Publik
        </p>
      </div>
      <Button size="sm" variant="outline" @click="geoDialogOpen = true">
        <UploadIcon data-icon="inline-start" />
        <span>Import GeoJSON</span>
      </Button>
    </div>

    <Tabs v-model="activeGisTab" class="flex min-w-0 flex-col gap-3">
      <TabsList class="w-fit">
        <TabsTrigger value="strategis">Peta Strategis PostGIS (7 Layer)</TabsTrigger>
        <TabsTrigger value="kebencanaan">Kebencanaan, Gempa &amp; Cuaca (11 Kecamatan)</TabsTrigger>
      </TabsList>

      <TabsContent value="kebencanaan">
        <KebencanaanPanel v-model:selected-district="selectedDistrict" />
      </TabsContent>

      <TabsContent value="strategis" class="flex min-w-0 flex-col gap-3">
        <div v-if="isPending" class="flex flex-col gap-3">
          <div class="grid gap-2.5 md:grid-cols-4">
            <Skeleton v-for="n in 4" :key="n" class="h-24 w-full rounded-xl" />
          </div>
          <Skeleton class="h-[520px] w-full rounded-xl" />
        </div>

        <template v-else-if="gisData">
          <GisKpiStrip :summary="gisData.summary" />

          <div class="grid gap-3 lg:grid-cols-12">
            <div class="lg:col-span-4 xl:col-span-3 lg:h-[560px]">
              <GisLayerPanel
                v-model:search-query="searchQuery"
                v-model:selected-district="selectedDistrict"
                v-model:active-layers="activeLayers"
                v-model:show-progul="showProgul"
                v-model:show-issues="showIssues"
                v-model:show-evidences="showEvidences"
                v-model:show-geofence="showGeofence"
                v-model:basemap="basemap"
                :districts="gisData.summary.districts"
                :layer-counts="gisData.summary.layer_counts"
                :progul-count="filteredProgul.length"
                :issue-count="filteredIssues.length"
                :evidence-count="filteredEvidences.length"
              />
            </div>

            <div class="lg:col-span-8 xl:col-span-9 flex flex-col gap-3">
              <GisMapCanvas
                ref="mapCanvasRef"
                :features="filteredFeatures"
                :progul-points="filteredProgul"
                :issue-points="filteredIssues"
                :evidence-points="filteredEvidences"
                :show-progul="showProgul"
                :show-issues="showIssues"
                :show-evidences="showEvidences"
                :show-geofence="showGeofence"
                :basemap="basemap"
                :selected-district="selectedDistrict"
                :district-boundaries="gisData.district_boundaries ?? []"
                @select="handleMapSelect"
                @select-district="toggleDistrictFilter"
                @update:basemap="basemap = $event"
              />
              <div v-if="districtPills.length > 0" class="flex flex-wrap items-center gap-1.5">
                <button
                  v-if="selectedDistrict !== 'all'"
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-full border border-dashed px-2.5 py-1 text-xs font-medium hover:bg-muted/60"
                  @click="selectedDistrict = 'all'"
                >
                  <span>Semua Kecamatan</span>
                </button>
                <button
                  v-for="pill in districtPills"
                  :key="pill.name"
                  type="button"
                  class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-colors"
                  :class="selectedDistrict === pill.name ? 'border-primary bg-primary text-primary-foreground font-semibold shadow-xs' : 'bg-background hover:bg-muted/60'"
                  @click="toggleDistrictFilter(pill.name)"
                >
                  <span class="size-2 rounded-full ring-1 ring-white/80" :style="{ backgroundColor: pill.color }" />
                  <span>{{ pill.name }}</span>
                  <Badge
                    :variant="selectedDistrict === pill.name ? 'outline' : 'secondary'"
                    class="h-4 px-1 font-mono text-[10px]"
                    :class="selectedDistrict === pill.name ? 'border-primary-foreground/40 text-primary-foreground' : ''"
                  >
                    {{ pill.count }}
                  </Badge>
                </button>
              </div>
            </div>
          </div>

          <GisAnalyticsTabs
            :features="filteredFeatures"
            :anomalies="gisData.spatial_anomalies"
            @focus="handleFocusLocation"
          />

          <GisInspectorPanel
            v-model:open="inspectorOpen"
            :selection="activeSelection"
          />
        </template>
      </TabsContent>
    </Tabs>

    <Dialog v-model:open="geoDialogOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Import Layer GeoJSON ke PostGIS</DialogTitle>
          <DialogDescription>Unggah FeatureCollection GeoJSON untuk memperbarui atau menambah fitur layer strategis.</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-4" @submit.prevent="submitGeoJsonImport">
          <FieldGroup>
            <Field>
              <FieldLabel for="gis-layer">Target Layer Strategis</FieldLabel>
              <Select v-model="geoForm.layer">
                <SelectTrigger id="gis-layer">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem v-for="meta in LAYER_META" :key="meta.key" :value="meta.key">
                      {{ meta.label }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="gis-file">File GeoJSON (.geojson / .json)</FieldLabel>
              <Input id="gis-file" type="file" accept=".geojson,.json,application/geo+json,application/json" @change="handleGeoFileChange" />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit" :disabled="importingGeo">Import ke PostGIS</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </ExecutiveLayout>
</template>
