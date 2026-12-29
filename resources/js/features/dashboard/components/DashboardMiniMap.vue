<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import { LngLatBounds, Map as MapLibreMap, Marker, NavigationControl, Popup, setWorkerUrl } from 'maplibre-gl';
import { LocateFixedIcon, MapPinIcon, ScanSearchIcon } from '@lucide/vue';
import 'maplibre-gl/dist/maplibre-gl.css';

setWorkerUrl('/maplibre-gl-worker.js');

export interface MiniMapPoint {
  kind: 'progul' | 'pad' | 'issue';
  label: string;
  lat: number;
  lng: number;
}

const PADANG_CENTER: [number, number] = [100.3605, -0.9471];
const PADANG_ZOOM = 11.8;

const KIND_META: Record<MiniMapPoint['kind'], { title: string; dotClass: string; badgeClass: string }> = {
  progul: {
    title: 'Progul',
    dotClass: 'bg-sky-500 ring-4 ring-sky-500/25',
    badgeClass: 'text-sky-700 dark:text-sky-300',
  },
  pad: {
    title: 'Potensi PAD',
    dotClass: 'bg-emerald-500 ring-4 ring-emerald-500/25',
    badgeClass: 'text-emerald-700 dark:text-emerald-300',
  },
  issue: {
    title: 'Isu Publik',
    dotClass: 'bg-rose-500 ring-4 ring-rose-500/30 animate-pulse',
    badgeClass: 'text-rose-700 dark:text-rose-300',
  },
};

const props = defineProps<{
  points: MiniMapPoint[];
}>();

const activeKind = shallowRef<'all' | MiniMapPoint['kind']>('all');
const selectedLabel = shallowRef<string | null>(null);
const container = ref<HTMLDivElement | null>(null);
let map: MapLibreMap | null = null;
const markerEntries: Array<{ point: MiniMapPoint; marker: Marker }> = [];

const safePoints = computed<MiniMapPoint[]>(() => (Array.isArray(props.points) ? props.points : []));

const counts = computed(() => {
  const list = safePoints.value;
  return {
    all: list.length,
    progul: list.filter((p) => p.kind === 'progul').length,
    pad: list.filter((p) => p.kind === 'pad').length,
    issue: list.filter((p) => p.kind === 'issue').length,
  };
});

const filteredPoints = computed<MiniMapPoint[]>(() => {
  if (activeKind.value === 'all') return safePoints.value;
  return safePoints.value.filter((p) => p.kind === activeKind.value);
});

function buildPopupNode(pt: MiniMapPoint): HTMLElement {
  const meta = KIND_META[pt.kind];
  const root = document.createElement('div');
  root.className = 'flex flex-col gap-1 p-1 text-xs text-slate-900';

  const kindBadge = document.createElement('span');
  kindBadge.className = 'font-mono text-[10px] font-semibold uppercase tracking-wide text-slate-500';
  kindBadge.textContent = meta.title;

  const title = document.createElement('strong');
  title.className = 'text-xs font-semibold leading-snug text-slate-900';
  title.textContent = pt.label;

  const coords = document.createElement('span');
  coords.className = 'font-mono text-[10px] text-slate-500';
  coords.textContent = `${pt.lat.toFixed(4)}, ${pt.lng.toFixed(4)}`;

  root.append(kindBadge, title, coords);
  return root;
}

function clearMarkers(): void {
  while (markerEntries.length > 0) {
    markerEntries.pop()?.marker.remove();
  }
}

function renderMarkers(): void {
  if (!map) return;
  clearMarkers();

  for (const pt of filteredPoints.value) {
    if (!Number.isFinite(pt.lat) || !Number.isFinite(pt.lng)) continue;

    const meta = KIND_META[pt.kind];
    const el = document.createElement('button');
    el.type = 'button';
    el.setAttribute('aria-label', pt.label);
    el.className = `size-3.5 rounded-full border-2 border-white shadow-md cursor-pointer transition-transform hover:scale-125 ${meta.dotClass}`;

    const popup = new Popup({ offset: 12, closeButton: false }).setDOMContent(buildPopupNode(pt));
    const marker = new Marker({ element: el }).setLngLat([pt.lng, pt.lat]).setPopup(popup).addTo(map);
    markerEntries.push({ point: pt, marker });
  }
}

function resetPadang(): void {
  selectedLabel.value = null;
  map?.flyTo({ center: PADANG_CENTER, zoom: PADANG_ZOOM, duration: 750 });
}

function fitAllPoints(): void {
  if (!map) return;
  const pts = filteredPoints.value.filter((p) => Number.isFinite(p.lat) && Number.isFinite(p.lng));
  if (pts.length === 0) {
    resetPadang();
    return;
  }
  if (pts.length === 1) {
    map.flyTo({ center: [pts[0].lng, pts[0].lat], zoom: 13.8, duration: 750 });
    return;
  }
  const bounds = new LngLatBounds();
  for (const p of pts) {
    bounds.extend([p.lng, p.lat]);
  }
  map.fitBounds(bounds, { padding: 48, maxZoom: 14, duration: 750 });
}

function focusPoint(pt: MiniMapPoint): void {
  if (!map) return;
  selectedLabel.value = pt.label;
  map.flyTo({ center: [pt.lng, pt.lat], zoom: 14.2, duration: 750 });
  const entry = markerEntries.find(
    (m) => m.point.label === pt.label && m.point.lat === pt.lat && m.point.lng === pt.lng,
  );
  if (entry) {
    for (const item of markerEntries) {
      if (item !== entry && item.marker.getPopup()?.isOpen()) {
        item.marker.togglePopup();
      }
    }
    if (!entry.marker.getPopup()?.isOpen()) {
      entry.marker.togglePopup();
    }
  }
}

onMounted(() => {
  if (!container.value) return;
  map = new MapLibreMap({
    container: container.value,
    style: {
      version: 8,
      sources: {
        osm: {
          type: 'raster',
          tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
          tileSize: 256,
          attribution: '© OpenStreetMap',
        },
      },
      layers: [{ id: 'osm', type: 'raster', source: 'osm' }],
    },
    center: PADANG_CENTER,
    zoom: PADANG_ZOOM,
  });
  map.addControl(new NavigationControl({ visualizePitch: false }), 'top-right');
  map.on('load', renderMarkers);
});

watch([() => props.points, activeKind], renderMarkers, { deep: true });

onUnmounted(() => {
  clearMarkers();
  map?.remove();
  map = null;
});
</script>

<template>
  <div class="flex flex-col gap-3">
    <!-- Interactive Layer Filter & Map Controls -->
    <div class="flex flex-wrap items-center justify-between gap-2 px-1 pt-1">
      <div class="neu-inset-sm flex flex-wrap items-center gap-1 rounded-xl p-1 text-[11px]">
        <button
          type="button"
          class="rounded-lg px-2.5 py-1 font-medium transition-all"
          :class="activeKind === 'all' ? 'neu-surface-sm text-foreground' : 'text-muted-foreground hover:text-foreground'"
          @click="activeKind = 'all'"
        >
          Semua ({{ counts.all }})
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 font-medium transition-all"
          :class="activeKind === 'progul' ? 'neu-surface-sm text-sky-700 dark:text-sky-300' : 'text-muted-foreground hover:text-foreground'"
          @click="activeKind = 'progul'"
        >
          <span class="size-2 rounded-full bg-sky-500" />
          <span>Progul ({{ counts.progul }})</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 font-medium transition-all"
          :class="activeKind === 'pad' ? 'neu-surface-sm text-emerald-700 dark:text-emerald-300' : 'text-muted-foreground hover:text-foreground'"
          @click="activeKind = 'pad'"
        >
          <span class="size-2 rounded-full bg-emerald-500" />
          <span>PAD ({{ counts.pad }})</span>
        </button>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 font-medium transition-all"
          :class="activeKind === 'issue' ? 'neu-surface-sm text-rose-700 dark:text-rose-300' : 'text-muted-foreground hover:text-foreground'"
          @click="activeKind = 'issue'"
        >
          <span class="size-2 rounded-full bg-rose-500" />
          <span>Isu ({{ counts.issue }})</span>
        </button>
      </div>

      <div class="flex items-center gap-1.5">
        <button
          type="button"
          class="neu-btn inline-flex items-center gap-1 rounded-xl px-2.5 py-1 text-[11px] font-medium text-foreground"
          @click="fitAllPoints"
        >
          <ScanSearchIcon class="size-3" />
          <span>Fit Semua</span>
        </button>
        <button
          type="button"
          class="neu-btn inline-flex items-center gap-1 rounded-xl px-2.5 py-1 text-[11px] font-medium text-foreground"
          @click="resetPadang"
        >
          <LocateFixedIcon class="size-3" />
          <span>Reset</span>
        </button>
      </div>
    </div>

    <!-- Map Canvas Container -->
    <div class="neu-mini-map relative overflow-hidden rounded-xl">
      <div ref="container" class="h-80 w-full" />
      <div class="pointer-events-none absolute bottom-2.5 left-2.5 z-10 inline-flex items-center gap-1.5 rounded-full bg-background/85 px-2.5 py-1 font-mono text-[10px] font-medium text-foreground shadow-sm backdrop-blur-md">
        <span class="size-1.5 animate-pulse rounded-full bg-emerald-500" />
        <span>Kota Padang · {{ filteredPoints.length }} titik aktif</span>
      </div>
    </div>

    <!-- Quick-Jump Point Chips -->
    <div v-if="filteredPoints.length > 0" class="flex flex-wrap items-center gap-1.5 px-1 pb-1">
      <button
        v-for="pt in filteredPoints.slice(0, 6)"
        :key="`${pt.kind}-${pt.label}-${pt.lat}`"
        type="button"
        class="neu-btn inline-flex max-w-52 items-center gap-1.5 rounded-lg px-2.5 py-1 text-[11px] transition-all"
        :class="selectedLabel === pt.label ? 'ring-1 ring-cyan-500/60' : ''"
        @click="focusPoint(pt)"
      >
        <MapPinIcon class="size-3 shrink-0" :class="KIND_META[pt.kind].badgeClass" />
        <span class="truncate text-foreground">{{ pt.label }}</span>
      </button>
    </div>
  </div>
</template>
