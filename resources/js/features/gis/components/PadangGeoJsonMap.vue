<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { MapPinIcon, Maximize2Icon, Minimize2Icon, RotateCcwIcon, ZoomInIcon, ZoomOutIcon } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';

interface GeoJsonFeature {
  properties: {
    district_code?: string;
    district?: string;
    village_code?: string;
    village?: string;
  };
  geometry: {
    type: 'Polygon' | 'MultiPolygon';
    coordinates: number[][][] | number[][][][];
  };
}

const props = defineProps<{
  geojsonUrl: string;
  selectedKecamatan: string | null;
}>();

const emit = defineEmits<{
  'select-kecamatan': [kecamatan: string | null];
}>();

const DISTRICT_COLORS: Record<string, string> = {
  'Bungus Teluk Kabung': '#0ea5e9',
  'Koto Tangah': '#10b981',
  Kuranji: '#8b5cf6',
  'Lubuk Begalung': '#f59e0b',
  'Lubuk Kilangan': '#ef4444',
  Nanggalo: '#ec4899',
  'Padang Barat': '#06b6d4',
  'Padang Selatan': '#f97316',
  'Padang Timur': '#6366f1',
  'Padang Utara': '#14b8a6',
  Pauh: '#84cc16',
};

const SVG_WIDTH = 600;
const SVG_HEIGHT = 520;

const loading = shallowRef(true);
const errorMsg = shallowRef<string | null>(null);
const features = ref<GeoJsonFeature[]>([]);
const hovered = shallowRef<{ district: string; village: string } | null>(null);
const zoom = shallowRef(1);
const isFullscreen = shallowRef(false);
const panOffset = ref({ x: 0, y: 0 });
const dragging = shallowRef(false);
let dragStart = { x: 0, y: 0, originX: 0, originY: 0 };

function toggleFullscreen(): void {
  isFullscreen.value = !isFullscreen.value;
  document.body.style.overflow = isFullscreen.value ? 'hidden' : '';
}

function handleEscapeKey(event: KeyboardEvent): void {
  if (event.key === 'Escape' && isFullscreen.value) {
    toggleFullscreen();
  }
}

function resetZoom(): void {
  zoom.value = 1;
  panOffset.value = { x: 0, y: 0 };
}

function startPan(event: PointerEvent): void {
  if (zoom.value <= 1) return;
  dragging.value = true;
  dragStart = {
    x: event.clientX,
    y: event.clientY,
    originX: panOffset.value.x,
    originY: panOffset.value.y,
  };
}

function movePan(event: PointerEvent): void {
  if (!dragging.value) return;
  panOffset.value = {
    x: dragStart.originX + (event.clientX - dragStart.x),
    y: dragStart.originY + (event.clientY - dragStart.y),
  };
}

function endPan(): void {
  dragging.value = false;
}

const districtLegend = computed(() => {
  const counts = new Map<string, number>();
  for (const feat of features.value) {
    const d = feat.properties.district;
    if (d) counts.set(d, (counts.get(d) ?? 0) + 1);
  }
  return Array.from(counts.entries())
    .map(([name, kelurahanCount]) => ({
      name,
      kelurahanCount,
      color: DISTRICT_COLORS[name] ?? '#64748b',
    }))
    .sort((a, b) => a.name.localeCompare(b.name));
});

const projectedPaths = computed(() => {
  if (features.value.length === 0) return [];

  let minX = Infinity;
  let maxX = -Infinity;
  let minY = Infinity;
  let maxY = -Infinity;

  const scanRing = (ring: number[][]) => {
    for (const pt of ring) {
      const x = pt[0];
      const y = pt[1];
      if (x < minX) minX = x;
      if (x > maxX) maxX = x;
      if (y < minY) minY = y;
      if (y > maxY) maxY = y;
    }
  };

  for (const f of features.value) {
    if (f.geometry.type === 'Polygon') {
      for (const ring of f.geometry.coordinates as number[][][]) scanRing(ring);
    } else if (f.geometry.type === 'MultiPolygon') {
      for (const poly of f.geometry.coordinates as number[][][][]) {
        for (const ring of poly) scanRing(ring);
      }
    }
  }

  const padding = 24;
  const spanX = Math.max(0.0001, maxX - minX);
  const spanY = Math.max(0.0001, maxY - minY);
  const scale = Math.min((SVG_WIDTH - padding * 2) / spanX, (SVG_HEIGHT - padding * 2) / spanY);
  const offsetX = (SVG_WIDTH - spanX * scale) / 2;
  const offsetY = (SVG_HEIGHT - spanY * scale) / 2;

  const projectRing = (ring: number[][]): string =>
    ring
      .map((pt, idx) => {
        const px = (offsetX + (pt[0] - minX) * scale).toFixed(2);
        const py = (SVG_HEIGHT - offsetY - (pt[1] - minY) * scale).toFixed(2);
        return `${idx === 0 ? 'M' : 'L'}${px},${py}`;
      })
      .join(' ') + ' Z';

  const items = features.value.map((f, idx) => {
    const district = f.properties.district ?? 'Lainnya';
    const village = f.properties.village ?? '-';
    let d = '';
    if (f.geometry.type === 'Polygon') {
      d = (f.geometry.coordinates as number[][][]).map(projectRing).join(' ');
    } else if (f.geometry.type === 'MultiPolygon') {
      d = (f.geometry.coordinates as number[][][][])
        .flatMap((poly) => poly.map(projectRing))
        .join(' ');
    }

    return {
      key: f.properties.village_code ?? `${district}-${idx}`,
      district,
      village,
      d,
      fill: DISTRICT_COLORS[district] ?? '#64748b',
    };
  });

  if (!props.selectedKecamatan) return items;

  return [...items].sort((a, b) => {
    const aSel = a.district === props.selectedKecamatan ? 1 : 0;
    const bSel = b.district === props.selectedKecamatan ? 1 : 0;
    return aSel - bSel;
  });
});

function toggleDistrict(district: string): void {
  emit('select-kecamatan', props.selectedKecamatan === district ? null : district);
}

function adjustZoom(delta: number): void {
  const next = Math.min(2.6, Math.max(1, Number((zoom.value + delta).toFixed(2))));
  zoom.value = next;
  if (next === 1) {
    panOffset.value = { x: 0, y: 0 };
  }
}

onMounted(async () => {
  window.addEventListener('keydown', handleEscapeKey);
  try {
    const res = await fetch(props.geojsonUrl);
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    const data = (await res.json()) as { features?: GeoJsonFeature[] };
    features.value = Array.isArray(data.features) ? data.features : [];
  } catch {
    errorMsg.value = 'Gagal memuat file GeoJSON Kota Padang.';
  } finally {
    loading.value = false;
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscapeKey);
  document.body.style.overflow = '';
});
</script>

<template>
  <div
    :class="
      isFullscreen
        ? 'fixed inset-0 z-40 flex h-dvh w-screen flex-col gap-3 bg-background p-4 sm:p-6'
        : 'flex flex-col gap-3'
    "
  >
    <div
      class="relative w-full overflow-hidden rounded-xl border bg-muted/20 select-none"
      :class="[
        isFullscreen ? 'min-h-0 flex-1' : 'h-[380px]',
        zoom > 1 ? (dragging ? 'cursor-grabbing' : 'cursor-grab') : '',
      ]"
      @pointerdown="startPan"
      @pointermove="movePan"
      @pointerup="endPan"
      @pointerleave="endPan"
    >
      <!-- Top-left HUD -->
      <div class="pointer-events-none absolute top-3 left-3 z-10 rounded-lg border bg-background/95 px-3 py-2 shadow-sm backdrop-blur">
        <div class="flex items-center gap-1.5 text-xs font-semibold">
          <MapPinIcon class="size-3.5 text-muted-foreground" />
          <span>
            {{ hovered ? `${hovered.village} — Kec. ${hovered.district}` : selectedKecamatan ? `Kec. ${selectedKecamatan}` : 'Kota Padang (11 Kecamatan)' }}
          </span>
        </div>
        <div class="text-[11px] text-muted-foreground">
          {{ zoom > 1 ? 'Seret untuk menggeser peta atau klik kecamatan' : 'Arahkan kursor atau klik kecamatan untuk memfilter' }}
        </div>
      </div>

      <!-- Top-right zoom & fullscreen controls -->
      <div class="absolute top-3 right-3 z-10 flex items-center gap-1">
        <Button
          v-if="zoom > 1"
          type="button"
          size="sm"
          variant="outline"
          class="h-8 bg-background/95 px-2 text-xs"
          @click.stop="resetZoom"
        >
          <RotateCcwIcon class="size-3.5" />
          <span class="ml-1">1x</span>
        </Button>
        <Button
          type="button"
          size="icon"
          variant="outline"
          class="size-8 bg-background/95"
          aria-label="Perbesar"
          @click.stop="adjustZoom(0.25)"
        >
          <ZoomInIcon class="size-4" />
        </Button>
        <Button
          type="button"
          size="icon"
          variant="outline"
          class="size-8 bg-background/95"
          aria-label="Perkecil"
          @click.stop="adjustZoom(-0.25)"
        >
          <ZoomOutIcon class="size-4" />
        </Button>
        <Button
          type="button"
          size="sm"
          :variant="isFullscreen ? 'default' : 'outline'"
          class="h-8 bg-background/95 px-2.5 text-xs"
          :class="isFullscreen ? 'bg-primary text-primary-foreground' : ''"
          :aria-label="isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'"
          @click.stop="toggleFullscreen"
        >
          <Minimize2Icon v-if="isFullscreen" class="size-3.5" />
          <Maximize2Icon v-else class="size-3.5" />
          <span class="ml-1 hidden sm:inline">{{ isFullscreen ? 'Keluar (Esc)' : 'Layar Penuh' }}</span>
        </Button>
      </div>

      <div v-if="loading" class="flex h-full items-center justify-center text-xs text-muted-foreground">
        Memuat batas administratif 104 kelurahan...
      </div>
      <div v-else-if="errorMsg" class="flex h-full items-center justify-center text-xs text-destructive">
        {{ errorMsg }}
      </div>
      <svg
        v-else
        :viewBox="`0 0 ${SVG_WIDTH} ${SVG_HEIGHT}`"
        class="h-full w-full transition-transform duration-150 ease-out"
        :style="{
          transform: `translate(${panOffset.x}px, ${panOffset.y}px) scale(${zoom})`,
          transformOrigin: 'center center',
        }"
        role="img"
        aria-label="Peta GeoJSON Kota Padang"
      >
        <path
          v-for="item in projectedPaths"
          :key="item.key"
          :d="item.d"
          :fill="item.fill"
          :fill-opacity="selectedKecamatan && selectedKecamatan !== item.district ? 0.25 : 0.8"
          :stroke="selectedKecamatan === item.district ? '#0f172a' : '#ffffff'"
          :stroke-width="selectedKecamatan === item.district ? '1.6' : '0.7'"
          class="cursor-pointer transition-opacity duration-150 hover:opacity-100"
          @mouseenter="hovered = { district: item.district, village: item.village }"
          @mouseleave="hovered = null"
          @click="toggleDistrict(item.district)"
        />
      </svg>
    </div>

    <!-- 11 Kecamatan Legend Pills -->
    <div class="flex flex-wrap items-center gap-1.5">
      <button
        v-for="d in districtLegend"
        :key="d.name"
        type="button"
        class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-colors"
        :class="selectedKecamatan === d.name ? 'border-primary bg-primary/10 font-semibold' : 'bg-background hover:bg-muted/60'"
        @click="toggleDistrict(d.name)"
      >
        <span class="size-2 rounded-full" :style="{ backgroundColor: d.color }" />
        <span>{{ d.name }}</span>
        <Badge variant="secondary" class="h-4 px-1 font-mono text-[10px]">
          {{ d.kelurahanCount }}
        </Badge>
      </button>
    </div>
  </div>
</template>
