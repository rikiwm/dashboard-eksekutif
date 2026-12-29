<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { Map as MapLibreMap, Marker, NavigationControl, Popup, setWorkerUrl, type GeoJSONSource } from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

setWorkerUrl('/maplibre-gl-worker.js');
import type { Feature, FeatureCollection, LineString } from 'geojson';
import { CameraIcon, MapPinIcon, ShieldCheckIcon } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ScrollArea } from '@/components/ui/scroll-area';
import { formatPercent } from '@/lib/formatters';
import type { ActionPlan, EvidenceItem, FlagshipProgram } from '@/types/domain';

const props = defineProps<{
  program: FlagshipProgram;
}>();

const mapContainer = ref<HTMLDivElement | null>(null);
let mapInstance: MapLibreMap | null = null;
let resizeObserver: ResizeObserver | null = null;
const activeMarkers: Marker[] = [];

interface MapEvidencePoint {
  evidence: EvidenceItem;
  plan: ActionPlan;
  geotagValid: boolean;
}

const physicalPlans = computed(() =>
  (props.program.action_plans ?? []).filter((p) => p.latitude !== null && p.longitude !== null),
);

const evidencePoints = computed<MapEvidencePoint[]>(() => {
  const list: MapEvidencePoint[] = [];
  for (const plan of props.program.action_plans ?? []) {
    for (const ev of plan.evidences ?? []) {
      if (ev.latitude !== null && ev.longitude !== null) {
        const geotagCheck = (ev.checks ?? []).find((c) => c.check_type === 'geotag');
        list.push({
          evidence: ev,
          plan,
          geotagValid: geotagCheck ? geotagCheck.passed : true,
        });
      }
    }
  }
  return list;
});

function clearMarkers(): void {
  while (activeMarkers.length > 0) {
    activeMarkers.pop()?.remove();
  }
}

function renderMapFeatures(): void {
  if (!mapInstance) return;
  clearMarkers();

  const lineFeatures: Feature<LineString>[] = [];

  for (const plan of physicalPlans.value) {
    const lng = Number(plan.longitude);
    const lat = Number(plan.latitude);

    const el = document.createElement('div');
    el.className =
      'flex size-7 items-center justify-center rounded-full border-2 border-white bg-blue-600 text-[10px] font-bold text-white shadow-md cursor-pointer';
    el.textContent = 'R';

    const popupHtml = `
      <div style="min-width:200px;font-family:sans-serif;font-size:12px;">
        <div style="font-weight:700;margin-bottom:4px;">${plan.title}</div>
        <div>Lokasi: ${plan.location_name ?? '-'}</div>
        <div>Klaim: <b>${plan.reported_progress_pct}%</b> · Fakta: <b>${plan.verified_progress_pct}%</b></div>
      </div>
    `;

    const marker = new Marker({ element: el })
      .setLngLat([lng, lat])
      .setPopup(new Popup({ offset: 14 }).setHTML(popupHtml))
      .addTo(mapInstance);
    activeMarkers.push(marker);
  }

  for (const pt of evidencePoints.value) {
    const lng = Number(pt.evidence.longitude);
    const lat = Number(pt.evidence.latitude);

    const el = document.createElement('div');
    el.className = `flex size-6 items-center justify-center rounded-full border-2 border-white text-[10px] font-bold text-white shadow cursor-pointer ${
      pt.geotagValid ? 'bg-emerald-600' : 'bg-rose-600'
    }`;
    el.textContent = 'E';

    const thumbHtml = pt.evidence.thumb_url || pt.evidence.media_url
      ? `<img src="${pt.evidence.thumb_url ?? pt.evidence.media_url}" style="width:100%;height:96px;object-fit:cover;border-radius:6px;margin-bottom:6px;" />`
      : '';

    const popupHtml = `
      <div style="min-width:200px;max-width:240px;font-family:sans-serif;font-size:12px;">
        ${thumbHtml}
        <div style="font-weight:700;margin-bottom:2px;">${pt.evidence.title}</div>
        <div style="color:${pt.geotagValid ? '#059669' : '#e11d48'};font-weight:600;">
          ${pt.geotagValid ? 'Geotag Valid' : 'Geotag Di Luar Radius (>300m)'}
        </div>
        <div style="color:#6b7280;margin-top:2px;">Renaksi: ${pt.plan.title}</div>
      </div>
    `;

    const marker = new Marker({ element: el })
      .setLngLat([lng, lat])
      .setPopup(new Popup({ offset: 12 }).setHTML(popupHtml))
      .addTo(mapInstance);
    activeMarkers.push(marker);

    if (pt.plan.latitude !== null && pt.plan.longitude !== null) {
      lineFeatures.push({
        type: 'Feature',
        properties: { valid: pt.geotagValid },
        geometry: {
          type: 'LineString',
          coordinates: [
            [Number(pt.plan.longitude), Number(pt.plan.latitude)],
            [lng, lat],
          ],
        },
      });
    }
  }

  const source = mapInstance.getSource('evidence-links') as GeoJSONSource | undefined;
  if (source) {
    const fc: FeatureCollection<LineString> = { type: 'FeatureCollection', features: lineFeatures };
    source.setData(fc);
  }
}

function flyTo(lat: number, lng: number): void {
  mapInstance?.flyTo({ center: [lng, lat], zoom: 14, duration: 700 });
}

onMounted(() => {
  if (!mapContainer.value) return;

  mapInstance = new MapLibreMap({
    container: mapContainer.value,
    style: {
      version: 8,
      sources: {
        osm: {
          type: 'raster',
          tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
          tileSize: 256,
          attribution: '© OpenStreetMap contributors',
        },
      },
      layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
    },
    center: [100.3605, -0.9471],
    zoom: 12.2,
  });

  mapInstance.addControl(new NavigationControl({ visualizePitch: false }), 'top-right');

  mapInstance.on('load', () => {
    mapInstance?.addSource('evidence-links', {
      type: 'geojson',
      data: { type: 'FeatureCollection', features: [] },
    });
    mapInstance?.addLayer({
      id: 'evidence-links-line',
      type: 'line',
      source: 'evidence-links',
      paint: {
        'line-color': ['case', ['get', 'valid'], '#10b981', '#e11d48'],
        'line-width': 2,
        'line-dasharray': [2, 2],
      },
    });
    renderMapFeatures();
  });

  resizeObserver = new ResizeObserver(() => {
    mapInstance?.resize();
  });
  resizeObserver.observe(mapContainer.value);
});

watch(
  () => props.program,
  () => {
    renderMapFeatures();
  },
  { deep: true },
);

onUnmounted(() => {
  clearMarkers();
  resizeObserver?.disconnect();
  mapInstance?.remove();
  mapInstance = null;
});
</script>

<template>
  <div class="grid gap-4 lg:grid-cols-3">
    <Card class="lg:col-span-2">
      <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
        <div>
          <CardTitle class="text-base">Peta Sebaran Lokasi Renaksi &amp; Geotag Bukti</CardTitle>
          <CardDescription>
            Biru (R) = Lokasi Renaksi · Hijau (E) = Geotag Valid · Merah (E) = Deviasi Radius &gt; 300m
          </CardDescription>
        </div>
        <div class="flex items-center gap-2">
          <Badge variant="outline">{{ physicalPlans.length }} Titik Renaksi</Badge>
          <Badge variant="secondary">{{ evidencePoints.length }} Foto Geotag</Badge>
        </div>
      </CardHeader>
      <CardContent>
        <div ref="mapContainer" class="h-[420px] w-full overflow-hidden rounded-lg border" />
      </CardContent>
    </Card>

    <Card>
      <CardHeader class="pb-3">
        <CardTitle class="text-base">Daftar Titik &amp; Hasil Kunjungan Tim</CardTitle>
        <CardDescription>Klik titik untuk memusatkan peta ke lokasi lapangan</CardDescription>
      </CardHeader>
      <CardContent>
        <ScrollArea class="h-[420px] pr-3">
          <div class="flex flex-col gap-3">
            <div
              v-if="physicalPlans.length === 0"
              class="rounded-lg border border-dashed p-4 text-xs text-muted-foreground"
            >
              Belum ada Renaksi fisik dengan koordinat geotag pada Progul ini.
            </div>
            <button
              v-for="plan in physicalPlans"
              :key="plan.id"
              type="button"
              class="flex flex-col gap-1.5 rounded-lg border p-3 text-left text-xs transition-colors hover:bg-muted/60"
              @click="flyTo(Number(plan.latitude), Number(plan.longitude))"
            >
              <div class="flex items-start justify-between gap-2">
                <span class="font-semibold">{{ plan.title }}</span>
                <MapPinIcon class="size-3.5 shrink-0 text-blue-600" />
              </div>
              <span class="text-muted-foreground">{{ plan.location_name ?? 'Koordinat tercatat' }}</span>
              <div class="flex items-center justify-between text-[11px]">
                <span>Klaim {{ formatPercent(plan.reported_progress_pct) }}</span>
                <span class="font-semibold">Fakta {{ formatPercent(plan.verified_progress_pct) }}</span>
              </div>
              <div class="flex items-center gap-2 pt-1 text-[11px] text-muted-foreground">
                <CameraIcon class="size-3" />
                <span>{{ (plan.evidences ?? []).length }} bukti</span>
                <ShieldCheckIcon class="ml-1 size-3" />
                <span>{{ (plan.field_visits ?? []).length }} kunjungan Tim Khusus</span>
              </div>
            </button>
          </div>
        </ScrollArea>
      </CardContent>
    </Card>
  </div>
</template>
