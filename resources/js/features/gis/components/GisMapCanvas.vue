<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, shallowRef, useTemplateRef, watch } from 'vue';
import type { Feature, FeatureCollection, Geometry } from 'geojson';
import {
  Map as MapLibreMap,
  Marker,
  NavigationControl,
  ScaleControl,
  setWorkerUrl,
  type GeoJSONSource,
  type MapLayerMouseEvent,
  type MapMouseEvent,
  type StyleSpecification,
} from 'maplibre-gl';
import 'maplibre-gl/dist/maplibre-gl.css';

setWorkerUrl('/maplibre-gl-worker.js');
import {
  Building2Icon,
  CompassIcon,
  LayersIcon,
  Maximize2Icon,
  Minimize2Icon,
  RotateCcwIcon,
  TagIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  DISTRICT_COLORS,
  LAYER_META,
  type BasemapStyle,
  type DistrictBoundaryItem,
  type GisEvidencePoint,
  type GisFeatureItem,
  type GisIssuePoint,
  type GisProgulPoint,
  type GisSelection,
} from '../types';

const props = withDefaults(
  defineProps<{
    features: GisFeatureItem[];
    progulPoints: GisProgulPoint[];
    issuePoints: GisIssuePoint[];
    evidencePoints: GisEvidencePoint[];
    showProgul: boolean;
    showIssues: boolean;
    showEvidences: boolean;
    showGeofence: boolean;
    basemap: BasemapStyle;
    selectedDistrict?: string;
    districtBoundaries?: DistrictBoundaryItem[];
  }>(),
  {
    selectedDistrict: 'all',
    districtBoundaries: () => [],
  },
);

const emit = defineEmits<{
  select: [selection: GisSelection];
  'select-district': [district: string];
  'update:basemap': [basemap: BasemapStyle];
}>();

const PADANG_CENTER: [number, number] = [100.405, -0.925];
const PADANG_DOWNTOWN_3D: [number, number] = [100.3605, -0.9478];
const PADANG_ZOOM = 11.2;

const mapWrapper = useTemplateRef<HTMLDivElement>('mapWrapper');
const mapContainer = useTemplateRef<HTMLDivElement>('mapContainer');
const mapInstance = shallowRef<MapLibreMap | null>(null);
const mapLoaded = shallowRef(false);
const is3dPitch = shallowRef(false);
const show3dBuildings = shallowRef(false);
const isFullscreen = shallowRef(false);
const showDistrictLabels = shallowRef(true);
const showLegend = shallowRef(true);
const interactionsBound = shallowRef(false);
const cursorCoords = shallowRef<{ lat: number; lng: number }>({ lat: -0.925, lng: 100.405 });
const hoveredRegion = shallowRef<{ name: string; district: string } | null>(null);
const hoveredFeature = shallowRef<{ title: string; subtitle: string } | null>(null);

const districtLabelMarkers: Marker[] = [];
let resizeObserver: ResizeObserver | null = null;

const BASEMAP_OPTIONS: Array<{ value: BasemapStyle; label: string }> = [
  { value: 'osm', label: 'Jalan' },
  { value: 'topo', label: 'Terang' },
  { value: 'satellite', label: 'Satelit' },
  { value: 'dark', label: 'Gelap' },
];

const hasDistrictFilter = computed(() => props.selectedDistrict !== 'all');

const BASEMAP_SOURCES: Record<BasemapStyle, { url: string; attribution: string }> = {
  osm: {
    url: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    attribution: '&copy; OpenStreetMap contributors',
  },
  topo: {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}',
    attribution: '&copy; Esri, OpenStreetMap',
  },
  satellite: {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
    attribution: '&copy; Esri, Maxar, Earthstar Geographics',
  },
  dark: {
    url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
    attribution: '&copy; Esri, OpenStreetMap',
  },
};

function createCirclePolygon(lng: number, lat: number, radiusMeters: number, steps = 40): number[][][] {
  const coords: number[][] = [];
  const earthRadius = 6371000;
  const latRad = (lat * Math.PI) / 180;
  const lngRad = (lng * Math.PI) / 180;
  const angularDist = radiusMeters / earthRadius;

  for (let i = 0; i <= steps; i++) {
    const bearing = (i * 2 * Math.PI) / steps;
    const pLat = Math.asin(
      Math.sin(latRad) * Math.cos(angularDist) +
        Math.cos(latRad) * Math.sin(angularDist) * Math.cos(bearing),
    );
    const pLng =
      lngRad +
      Math.atan2(
        Math.sin(bearing) * Math.sin(angularDist) * Math.cos(latRad),
        Math.cos(angularDist) - Math.sin(latRad) * Math.sin(pLat),
      );
    coords.push([(pLng * 180) / Math.PI, (pLat * 180) / Math.PI]);
  }
  return [coords];
}

function getLayerColor(layerKey: string): string {
  return LAYER_META.find((m) => m.key === layerKey)?.color ?? '#64748b';
}

function buildMapStyle(styleKey: BasemapStyle): StyleSpecification {
  const cfg = BASEMAP_SOURCES[styleKey] ?? BASEMAP_SOURCES.osm;
  return {
    version: 8,
    light: {
      anchor: 'viewport',
      color: styleKey === 'dark' ? '#cbd5e1' : '#ffffff',
      intensity: 0.45,
    },
    sources: {
      'basemap-tiles': {
        type: 'raster',
        tiles: [cfg.url],
        tileSize: 256,
        attribution: cfg.attribution,
      },
      openfreemap: {
        type: 'vector',
        url: 'https://tiles.openfreemap.org/planet',
      },
    },
    layers: [
      {
        id: 'basemap-tiles-layer',
        type: 'raster',
        source: 'basemap-tiles',
        minzoom: 0,
        maxzoom: 19,
      },
    ],
  };
}

function syncSourcesAndLayers(): void {
  const map = mapInstance.value;
  if (!map || !mapLoaded.value) return;

  // 1. Polygon features (batas_wilayah + potensi_bencana)
  const hasSelectedDistrict = props.selectedDistrict !== 'all';
  const polygonGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: props.features
      .filter((f) => f.geometry && (f.geometry.type === 'Polygon' || f.geometry.type === 'MultiPolygon'))
      .map((f) => {
        const isSelected = hasSelectedDistrict && f.district === props.selectedDistrict;
        return {
          type: 'Feature',
          geometry: f.geometry as Geometry,
          properties: {
            id: f.id,
            layer: f.layer,
            name: f.name,
            district: f.district ?? '',
            districtColor: DISTRICT_COLORS[f.district ?? ''] ?? '#64748b',
            fillOpacity: !hasSelectedDistrict ? 0.34 : isSelected ? 0.44 : 0.1,
          },
        };
      }),
  };

  // 1b. All 11 Kecamatan dissolved boundaries + Selected Kecamatan bold outline
  const allDistrictsGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: props.districtBoundaries
      .filter((b) => b.geometry && (b.geometry.type === 'Polygon' || b.geometry.type === 'MultiPolygon'))
      .map((b) => ({
        type: 'Feature',
        geometry: b.geometry as Geometry,
        properties: {
          district: b.district,
          districtColor: DISTRICT_COLORS[b.district] ?? '#334155',
        },
      })),
  };

  const selectedBoundary = hasSelectedDistrict
    ? props.districtBoundaries.find((b) => b.district === props.selectedDistrict && b.geometry)
    : null;
  const fallbackSelectedFeatures =
    hasSelectedDistrict && !selectedBoundary?.geometry
      ? props.features.filter((f) => f.layer === 'batas_wilayah' && f.district === props.selectedDistrict && f.geometry)
      : [];
  const districtOutlineGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: selectedBoundary?.geometry
      ? [
          {
            type: 'Feature',
            geometry: selectedBoundary.geometry as Geometry,
            properties: {
              district: selectedBoundary.district,
              districtColor: DISTRICT_COLORS[selectedBoundary.district] ?? '#0f172a',
            },
          },
        ]
      : fallbackSelectedFeatures.map((f) => ({
          type: 'Feature',
          geometry: f.geometry as Geometry,
          properties: {
            district: f.district ?? '',
            districtColor: DISTRICT_COLORS[f.district ?? ''] ?? '#0f172a',
          },
        })),
  };

  // 2. Strategic Point features
  const pointGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: props.features
      .filter((f) => f.latitude !== null && f.longitude !== null && f.layer !== 'batas_wilayah')
      .map((f) => ({
        type: 'Feature',
        geometry: {
          type: 'Point',
          coordinates: [f.longitude as number, f.latitude as number],
        },
        properties: {
          id: f.id,
          layer: f.layer,
          name: f.name,
          color: getLayerColor(f.layer),
        },
      })),
  };

  // 3. Geofence 300m circles around Progul
  const geofenceGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features:
      props.showProgul && props.showGeofence
        ? props.progulPoints.map((p) => ({
            type: 'Feature',
            geometry: {
              type: 'Polygon',
              coordinates: createCirclePolygon(p.longitude, p.latitude, 300),
            },
            properties: { id: p.id, status: p.verification_status },
          }))
        : [],
  };

  // 4. Progul points
  const progulGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: props.showProgul
      ? props.progulPoints.map((p) => ({
          type: 'Feature',
          geometry: { type: 'Point', coordinates: [p.longitude, p.latitude] },
          properties: {
            id: p.id,
            title: p.title,
            status: p.verification_status,
            color:
              p.verification_status === 'verified_field' || p.verification_status === 'verified_doc'
                ? '#16a34a'
                : p.verification_status === 'mismatch'
                  ? '#dc2626'
                  : '#f59e0b',
          },
        }))
      : [],
  };

  // 5. Public Issues
  const issueGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: props.showIssues
      ? props.issuePoints.map((i) => ({
          type: 'Feature',
          geometry: { type: 'Point', coordinates: [i.longitude, i.latitude] },
          properties: {
            id: i.id,
            title: i.title,
            sentiment: i.sentiment,
            color: i.sentiment === 'negative' ? '#e11d48' : '#0284c7',
          },
        }))
      : [],
  };

  // 6. Evidence EXIF points + drift line to parent ActionPlan
  const evidenceGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: props.showEvidences
      ? props.evidencePoints.map((e) => ({
          type: 'Feature',
          geometry: { type: 'Point', coordinates: [e.longitude, e.latitude] },
          properties: {
            id: e.id,
            title: e.title,
            status: e.verification_status,
            color: e.verification_status === 'valid' ? '#059669' : '#d97706',
          },
        }))
      : [],
  };

  const driftLines: Feature[] = [];
  if (props.showEvidences && props.showProgul) {
    for (const ev of props.evidencePoints) {
      if (ev.evidenceable_type === 'action_plan') {
        const target = props.progulPoints.find((p) => p.id === ev.evidenceable_id);
        if (target) {
          driftLines.push({
            type: 'Feature',
            geometry: {
              type: 'LineString',
              coordinates: [
                [target.longitude, target.latitude],
                [ev.longitude, ev.latitude],
              ],
            },
            properties: { id: ev.id, passed: ev.geotag_check?.passed ?? false },
          });
        }
      }
    }
  }
  const driftGeoJson: FeatureCollection = {
    type: 'FeatureCollection',
    features: driftLines,
  };

  const upsertSource = (id: string, data: FeatureCollection): void => {
    const src = map.getSource(id) as GeoJSONSource | undefined;
    if (src) {
      src.setData(data);
    } else {
      map.addSource(id, { type: 'geojson', data });
    }
  };

  upsertSource('ewk-polygons', polygonGeoJson);
  upsertSource('ewk-all-districts', allDistrictsGeoJson);
  upsertSource('ewk-district-outline', districtOutlineGeoJson);
  upsertSource('ewk-geofences', geofenceGeoJson);
  upsertSource('ewk-drift-lines', driftGeoJson);
  upsertSource('ewk-strategic-points', pointGeoJson);
  upsertSource('ewk-progul-points', progulGeoJson);
  upsertSource('ewk-issue-points', issueGeoJson);
  upsertSource('ewk-evidence-points', evidenceGeoJson);

  if (!map.getLayer('ewk-batas-fill')) {
    map.addLayer({
      id: 'ewk-batas-fill',
      type: 'fill',
      source: 'ewk-polygons',
      filter: ['==', ['get', 'layer'], 'batas_wilayah'],
      paint: { 'fill-color': ['get', 'districtColor'], 'fill-opacity': ['get', 'fillOpacity'] },
    });
    map.addLayer({
      id: 'ewk-batas-line',
      type: 'line',
      source: 'ewk-polygons',
      filter: ['==', ['get', 'layer'], 'batas_wilayah'],
      paint: { 'line-color': '#ffffff', 'line-width': 1.0, 'line-opacity': 0.85 },
    });
    map.addLayer({
      id: 'ewk-all-districts-line',
      type: 'line',
      source: 'ewk-all-districts',
      paint: { 'line-color': '#334155', 'line-width': 1.5, 'line-opacity': 0.65 },
    });
    map.addLayer({
      id: 'ewk-district-outline-halo',
      type: 'line',
      source: 'ewk-district-outline',
      paint: { 'line-color': '#ffffff', 'line-width': 7, 'line-opacity': 0.95 },
    });
    map.addLayer({
      id: 'ewk-district-outline-line',
      type: 'line',
      source: 'ewk-district-outline',
      paint: { 'line-color': '#0f172a', 'line-width': 3.5, 'line-opacity': 1 },
    });
    map.addLayer({
      id: 'ewk-bencana-fill',
      type: 'fill',
      source: 'ewk-polygons',
      filter: ['==', ['get', 'layer'], 'potensi_bencana'],
      paint: { 'fill-color': '#ef4444', 'fill-opacity': 0.22 },
    });
    map.addLayer({
      id: 'ewk-bencana-line',
      type: 'line',
      source: 'ewk-polygons',
      filter: ['==', ['get', 'layer'], 'potensi_bencana'],
      paint: { 'line-color': '#dc2626', 'line-width': 2 },
    });
    map.addLayer({
      id: 'ewk-geofence-fill',
      type: 'fill',
      source: 'ewk-geofences',
      paint: { 'fill-color': '#10b981', 'fill-opacity': 0.1 },
    });
    map.addLayer({
      id: 'ewk-geofence-line',
      type: 'line',
      source: 'ewk-geofences',
      paint: { 'line-color': '#10b981', 'line-width': 1.2, 'line-dasharray': [2, 2] },
    });
    map.addLayer({
      id: 'ewk-drift-line-layer',
      type: 'line',
      source: 'ewk-drift-lines',
      paint: {
        'line-color': '#d97706',
        'line-width': 2,
        'line-dasharray': [4, 3],
      },
    });
    if (map.getSource('openfreemap') && !map.getLayer('ewk-3d-buildings')) {
      const isDarkBasemap = props.basemap === 'dark';
      map.addLayer({
        id: 'ewk-3d-buildings',
        type: 'fill-extrusion',
        source: 'openfreemap',
        'source-layer': 'building',
        minzoom: 13.5,
        filter: ['!=', ['get', 'hide_3d'], true],
        layout: {
          visibility: show3dBuildings.value ? 'visible' : 'none',
        },
        paint: {
          'fill-extrusion-color': [
            'interpolate',
            ['linear'],
            ['coalesce', ['get', 'render_height'], 10],
            0,
            isDarkBasemap ? '#334155' : '#cbd5e1',
            25,
            isDarkBasemap ? '#475569' : '#94a3b8',
            60,
            isDarkBasemap ? '#38bdf8' : '#0284c7',
          ],
          'fill-extrusion-height': [
            'interpolate',
            ['linear'],
            ['zoom'],
            13.5,
            0,
            14.5,
            ['coalesce', ['get', 'render_height'], 10],
          ],
          'fill-extrusion-base': [
            'interpolate',
            ['linear'],
            ['zoom'],
            13.5,
            0,
            14.5,
            ['coalesce', ['get', 'render_min_height'], 0],
          ],
          'fill-extrusion-opacity': isDarkBasemap ? 0.85 : 0.82,
          'fill-extrusion-vertical-gradient': true,
        },
      });
    }
    map.addLayer({
      id: 'ewk-strategic-circles',
      type: 'circle',
      source: 'ewk-strategic-points',
      paint: {
        'circle-radius': 7,
        'circle-color': ['get', 'color'],
        'circle-stroke-width': 2,
        'circle-stroke-color': '#ffffff',
      },
    });
    map.addLayer({
      id: 'ewk-evidence-circles',
      type: 'circle',
      source: 'ewk-evidence-points',
      paint: {
        'circle-radius': 6,
        'circle-color': ['get', 'color'],
        'circle-stroke-width': 2,
        'circle-stroke-color': '#fef3c7',
      },
    });
    map.addLayer({
      id: 'ewk-issue-circles',
      type: 'circle',
      source: 'ewk-issue-points',
      paint: {
        'circle-radius': 7,
        'circle-color': ['get', 'color'],
        'circle-stroke-width': 2,
        'circle-stroke-color': '#ffffff',
      },
    });
    map.addLayer({
      id: 'ewk-progul-circles',
      type: 'circle',
      source: 'ewk-progul-points',
      paint: {
        'circle-radius': 9,
        'circle-color': ['get', 'color'],
        'circle-stroke-width': 2.5,
        'circle-stroke-color': '#ffffff',
      },
    });

    bindLayerInteractions(map);
  }

  if (map.getLayer('ewk-3d-buildings')) {
    map.setLayoutProperty('ewk-3d-buildings', 'visibility', show3dBuildings.value ? 'visible' : 'none');
  }
  syncDistrictLabels();
}

function clearDistrictLabels(): void {
  while (districtLabelMarkers.length > 0) {
    districtLabelMarkers.pop()?.remove();
  }
}

function computeGeometryCenter(geometry: Geometry): [number, number] | null {
  const rings: Array<Array<[number, number]>> = [];

  const collectRings = (geom: { type?: string; coordinates?: unknown; geometries?: unknown[] }): void => {
    if (geom.type === 'Polygon' && Array.isArray(geom.coordinates) && Array.isArray(geom.coordinates[0])) {
      rings.push(geom.coordinates[0] as Array<[number, number]>);
    } else if (geom.type === 'MultiPolygon' && Array.isArray(geom.coordinates)) {
      for (const poly of geom.coordinates as unknown[]) {
        if (Array.isArray(poly) && Array.isArray(poly[0])) {
          rings.push(poly[0] as Array<[number, number]>);
        }
      }
    } else if (Array.isArray(geom.geometries)) {
      for (const child of geom.geometries) {
        if (child && typeof child === 'object') {
          collectRings(child as { type?: string; coordinates?: unknown; geometries?: unknown[] });
        }
      }
    }
  };

  collectRings(geometry as unknown as { type?: string; coordinates?: unknown; geometries?: unknown[] });

  const mainRing = rings.sort((a, b) => b.length - a.length)[0];
  if (!mainRing || mainRing.length === 0) return null;

  let sumLng = 0;
  let sumLat = 0;
  for (const pt of mainRing) {
    sumLng += pt[0];
    sumLat += pt[1];
  }
  return [sumLng / mainRing.length, sumLat / mainRing.length];
}

function syncDistrictLabels(): void {
  clearDistrictLabels();
  const map = mapInstance.value;
  if (!map || !mapLoaded.value || !showDistrictLabels.value) return;

  for (const b of props.districtBoundaries) {
    if (!b.geometry) continue;
    const center = computeGeometryCenter(b.geometry as Geometry);
    if (!center) continue;

    const el = document.createElement('button');
    el.type = 'button';
    const isSelected = hasDistrictFilter.value && props.selectedDistrict === b.district;
    el.className = `pointer-events-auto rounded-full border px-2 py-0.5 text-[10px] font-semibold tracking-tight shadow-xs backdrop-blur-xs transition-transform hover:scale-105 ${
      isSelected
        ? 'border-slate-900 bg-slate-900 text-white'
        : 'border-white/80 bg-white/85 text-slate-800'
    }`;
    el.textContent = b.district;
    el.addEventListener('click', (ev) => {
      ev.stopPropagation();
      emit('select-district', b.district);
    });

    const marker = new Marker({ element: el, anchor: 'center' }).setLngLat(center).addTo(map);
    districtLabelMarkers.push(marker);
  }
}

function bindLayerInteractions(map: MapLibreMap): void {
  if (interactionsBound.value) return;
  interactionsBound.value = true;

  const clickableLayers = [
    'ewk-progul-circles',
    'ewk-issue-circles',
    'ewk-evidence-circles',
    'ewk-strategic-circles',
    'ewk-bencana-fill',
    'ewk-batas-fill',
  ];

  for (const layerId of clickableLayers) {
    map.on('mouseenter', layerId, () => {
      map.getCanvas().style.cursor = 'pointer';
    });
    map.on('mouseleave', layerId, () => {
      map.getCanvas().style.cursor = '';
      if (layerId !== 'ewk-batas-fill') {
        hoveredFeature.value = null;
      }
    });
  }

  map.on('mousemove', 'ewk-batas-fill', (e: MapLayerMouseEvent) => {
    const feat = e.features?.[0];
    if (feat?.properties) {
      hoveredRegion.value = {
        name: String(feat.properties.name ?? ''),
        district: String(feat.properties.district ?? ''),
      };
    }
  });
  map.on('mouseleave', 'ewk-batas-fill', () => {
    hoveredRegion.value = null;
  });
  map.on('click', 'ewk-batas-fill', (e: MapLayerMouseEvent) => {
    const district = e.features?.[0]?.properties?.district as string | undefined;
    if (district) {
      emit('select-district', district);
    }
  });

  map.on('mousemove', 'ewk-progul-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.progulPoints.find((p) => p.id === id);
    if (found) {
      hoveredFeature.value = {
        title: found.title,
        subtitle: `Renaksi Progul · Klaim ${found.reported_progress_pct}% · Fakta ${found.verified_progress_pct}%`,
      };
    }
  });
  map.on('click', 'ewk-progul-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.progulPoints.find((p) => p.id === id);
    if (found) emit('select', { kind: 'progul', item: found });
  });

  map.on('mousemove', 'ewk-issue-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.issuePoints.find((i) => i.id === id);
    if (found) {
      hoveredFeature.value = {
        title: found.title,
        subtitle: `Aduan (${found.category}) · ${found.sentiment}`,
      };
    }
  });
  map.on('click', 'ewk-issue-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.issuePoints.find((p) => p.id === id);
    if (found) emit('select', { kind: 'issue', item: found });
  });

  map.on('mousemove', 'ewk-evidence-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.evidencePoints.find((ev) => ev.id === id);
    if (found) {
      hoveredFeature.value = {
        title: found.title,
        subtitle: `Eviden EXIF · ${found.verification_status}`,
      };
    }
  });
  map.on('click', 'ewk-evidence-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.evidencePoints.find((p) => p.id === id);
    if (found) emit('select', { kind: 'evidence', item: found });
  });

  map.on('mousemove', 'ewk-strategic-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.features.find((f) => f.id === id);
    if (found) {
      hoveredFeature.value = {
        title: found.name,
        subtitle: `${LAYER_META.find((m) => m.key === found.layer)?.label ?? found.layer}${found.district ? ` · Kec. ${found.district}` : ''}`,
      };
    }
  });
  map.on('click', 'ewk-strategic-circles', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.features.find((f) => f.id === id);
    if (found) emit('select', { kind: 'feature', item: found });
  });

  map.on('mousemove', 'ewk-bencana-fill', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.features.find((f) => f.id === id);
    if (found) {
      hoveredFeature.value = {
        title: found.name,
        subtitle: `Zona Bencana${found.district ? ` · Kec. ${found.district}` : ''}`,
      };
    }
  });
  map.on('click', 'ewk-bencana-fill', (e: MapLayerMouseEvent) => {
    const id = e.features?.[0]?.properties?.id as string | undefined;
    const found = props.features.find((f) => f.id === id);
    if (found) emit('select', { kind: 'feature', item: found });
  });
}

function resetView(): void {
  const map = mapInstance.value;
  show3dBuildings.value = false;
  if (map?.getLayer('ewk-3d-buildings')) {
    map.setLayoutProperty('ewk-3d-buildings', 'visibility', 'none');
  }
  map?.flyTo({
    center: PADANG_CENTER,
    zoom: PADANG_ZOOM,
    pitch: 0,
    bearing: 0,
    duration: 700,
  });
  is3dPitch.value = false;
}

function togglePitch(): void {
  const next = !is3dPitch.value;
  is3dPitch.value = next;
  mapInstance.value?.easeTo({ pitch: next ? 45 : 0, duration: 500 });
}

function toggle3dBuildings(): void {
  const map = mapInstance.value;
  const next = !show3dBuildings.value;
  show3dBuildings.value = next;

  if (map?.getLayer('ewk-3d-buildings')) {
    map.setLayoutProperty('ewk-3d-buildings', 'visibility', next ? 'visible' : 'none');
  }

  if (!map) return;

  if (next) {
    is3dPitch.value = true;
    if (map.getZoom() < 13.5) {
      map.flyTo({
        center: PADANG_DOWNTOWN_3D,
        zoom: 15.8,
        pitch: 58,
        bearing: -20,
        duration: 900,
      });
    } else {
      map.easeTo({
        zoom: Math.max(map.getZoom(), 15.5),
        pitch: 58,
        bearing: -20,
        duration: 700,
      });
    }
  } else if (is3dPitch.value) {
    is3dPitch.value = false;
    map.easeTo({ pitch: 0, bearing: 0, duration: 500 });
  }
}

async function toggleFullscreen(): Promise<void> {
  isFullscreen.value = !isFullscreen.value;
  document.body.style.overflow = isFullscreen.value ? 'hidden' : '';
  await nextTick();
  mapInstance.value?.resize();
}

function handleEscapeKey(event: KeyboardEvent): void {
  if (event.key === 'Escape' && isFullscreen.value) {
    void toggleFullscreen();
  }
}

function toggleDistrictLabels(): void {
  showDistrictLabels.value = !showDistrictLabels.value;
  syncDistrictLabels();
}

function flyTo(lng: number, lat: number, zoom = 15): void {
  mapInstance.value?.flyTo({
    center: [lng, lat],
    zoom,
    duration: 800,
  });
}

defineExpose({ flyTo, resetView, toggleFullscreen });

onMounted(() => {
  window.addEventListener('keydown', handleEscapeKey);

  if (!mapContainer.value) return;

  const map = new MapLibreMap({
    container: mapContainer.value,
    style: buildMapStyle(props.basemap),
    center: PADANG_CENTER,
    zoom: PADANG_ZOOM,
    maxPitch: 75,
  });

  mapInstance.value = map;
  map.addControl(new NavigationControl({ showCompass: true }), 'bottom-right');
  map.addControl(new ScaleControl({ maxWidth: 100, unit: 'metric' }), 'bottom-right');

  if (mapWrapper.value && typeof ResizeObserver !== 'undefined') {
    resizeObserver = new ResizeObserver(() => {
      mapInstance.value?.resize();
    });
    resizeObserver.observe(mapWrapper.value);
  }

  const onStyleReady = (): void => {
    mapLoaded.value = true;
    syncSourcesAndLayers();
    if (props.selectedDistrict !== 'all') {
      fitDistrictBounds(props.selectedDistrict);
    }
  };

  map.on('style.load', onStyleReady);
  if (map.isStyleLoaded()) {
    onStyleReady();
  }

  map.on('mousemove', (e: MapMouseEvent) => {
    cursorCoords.value = {
      lat: Number(e.lngLat.lat.toFixed(4)),
      lng: Number(e.lngLat.lng.toFixed(4)),
    };
  });
});

watch(
  () => [
    props.features,
    props.progulPoints,
    props.issuePoints,
    props.evidencePoints,
    props.showProgul,
    props.showIssues,
    props.showEvidences,
    props.showGeofence,
    props.selectedDistrict,
    props.districtBoundaries,
  ],
  () => syncSourcesAndLayers(),
  { deep: true },
);

function fitDistrictBounds(district: string): void {
  const map = mapInstance.value;
  if (!map || !mapLoaded.value) return;

  if (district === 'all') {
    resetView();
    return;
  }

  const boundary = props.districtBoundaries.find((b) => b.district === district && b.geometry);
  const geometries = boundary?.geometry
    ? [boundary.geometry]
    : props.features.filter((f) => f.layer === 'batas_wilayah' && f.district === district && f.geometry).map((f) => f.geometry!);

  if (geometries.length === 0) return;

  let minLng = Infinity;
  let maxLng = -Infinity;
  let minLat = Infinity;
  let maxLat = -Infinity;

  const scan = (node: unknown): void => {
    if (!Array.isArray(node)) return;
    if (typeof node[0] === 'number' && typeof node[1] === 'number') {
      if (node[0] < minLng) minLng = node[0];
      if (node[0] > maxLng) maxLng = node[0];
      if (node[1] < minLat) minLat = node[1];
      if (node[1] > maxLat) maxLat = node[1];
      return;
    }
    for (const child of node) scan(child);
  };

  for (const geom of geometries) {
    const raw = geom as unknown as { coordinates?: unknown; geometries?: Array<{ coordinates?: unknown }> };
    if (raw.coordinates) {
      scan(raw.coordinates);
    } else if (Array.isArray(raw.geometries)) {
      for (const child of raw.geometries) scan(child.coordinates);
    }
  }

  if (Number.isFinite(minLng) && Number.isFinite(minLat)) {
    map.fitBounds(
      [
        [minLng, minLat],
        [maxLng, maxLat],
      ],
      { padding: 48, maxZoom: 14, duration: 700 },
    );
  }
}

watch(
  () => props.selectedDistrict,
  (nextDistrict) => {
    fitDistrictBounds(nextDistrict);
  },
);

watch(
  () => props.basemap,
  (nextStyle) => {
    const map = mapInstance.value;
    if (!map) return;
    mapLoaded.value = false;
    map.setStyle(buildMapStyle(nextStyle));
    map.once('style.load', () => {
      mapLoaded.value = true;
      syncSourcesAndLayers();
    });
  },
);

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleEscapeKey);
  document.body.style.overflow = '';
  resizeObserver?.disconnect();
  resizeObserver = null;
  clearDistrictLabels();
  mapInstance.value?.remove();
  mapInstance.value = null;
});
</script>

<template>
  <div
    ref="mapWrapper"
    :class="
      isFullscreen
        ? 'fixed inset-0 z-40 h-dvh w-screen bg-background'
        : 'relative h-[560px] w-full overflow-hidden rounded-xl border bg-muted/30'
    "
  >
    <div ref="mapContainer" class="size-full" />

    <!-- Top-left floating HUD: Quick controls -->
    <div class="pointer-events-none absolute top-3 left-3 z-10 flex flex-wrap items-center gap-1.5">
      <Button
        type="button"
        size="sm"
        variant="secondary"
        class="pointer-events-auto shadow-sm backdrop-blur-sm"
        @click="resetView"
      >
        <RotateCcwIcon data-icon="inline-start" />
        <span>Reset Padang</span>
      </Button>
      <Button
        type="button"
        size="sm"
        :variant="is3dPitch ? 'default' : 'secondary'"
        class="pointer-events-auto shadow-sm backdrop-blur-sm"
        @click="togglePitch"
      >
        <CompassIcon data-icon="inline-start" />
        <span>3D Tilt</span>
      </Button>
      <Button
        type="button"
        size="sm"
        :variant="show3dBuildings ? 'default' : 'secondary'"
        class="pointer-events-auto shadow-sm backdrop-blur-sm"
        @click="toggle3dBuildings"
      >
        <Building2Icon data-icon="inline-start" />
        <span>3D Bangunan</span>
      </Button>
      <Button
        type="button"
        size="sm"
        :variant="showDistrictLabels ? 'default' : 'secondary'"
        class="pointer-events-auto shadow-sm backdrop-blur-sm"
        @click="toggleDistrictLabels"
      >
        <TagIcon data-icon="inline-start" />
        <span>Label Kec.</span>
      </Button>
      <Button
        type="button"
        size="sm"
        :variant="isFullscreen ? 'default' : 'secondary'"
        class="pointer-events-auto shadow-sm backdrop-blur-sm"
        :aria-label="isFullscreen ? 'Keluar Layar Penuh' : 'Layar Penuh'"
        @click="toggleFullscreen"
      >
        <Minimize2Icon v-if="isFullscreen" data-icon="inline-start" />
        <Maximize2Icon v-else data-icon="inline-start" />
        <span>{{ isFullscreen ? 'Keluar (Esc)' : 'Layar Penuh' }}</span>
      </Button>
    </div>

    <!-- Top-right floating HUD: Quick Basemap + Coordinates & Hover Preview -->
    <div class="pointer-events-none absolute top-3 right-3 z-10 flex flex-col items-end gap-1.5">
      <div class="pointer-events-auto flex items-center gap-1 rounded-lg border bg-background/90 p-1 shadow-sm backdrop-blur-sm">
        <button
          v-for="opt in BASEMAP_OPTIONS"
          :key="opt.value"
          type="button"
          class="rounded-md px-2 py-0.5 text-[11px] font-medium transition-colors"
          :class="
            basemap === opt.value
              ? 'bg-primary text-primary-foreground shadow-2xs'
              : 'text-muted-foreground hover:bg-muted hover:text-foreground'
          "
          @click="emit('update:basemap', opt.value)"
        >
          {{ opt.label }}
        </button>
      </div>

      <Badge variant="secondary" class="font-mono text-[11px] shadow-sm backdrop-blur-sm">
        {{ cursorCoords.lat.toFixed(4) }}, {{ cursorCoords.lng.toFixed(4) }}
      </Badge>

      <Badge v-if="hoveredRegion" variant="default" class="text-[11px] shadow-sm">
        Kel. {{ hoveredRegion.name }} — Kec. {{ hoveredRegion.district }}
      </Badge>

      <div
        v-if="hoveredFeature"
        class="max-w-xs rounded-lg border bg-background/95 px-3 py-1.5 text-right shadow-md backdrop-blur-sm"
      >
        <div class="truncate text-xs font-semibold">{{ hoveredFeature.title }}</div>
        <div class="truncate text-[11px] text-muted-foreground">{{ hoveredFeature.subtitle }}</div>
      </div>
    </div>

    <!-- Bottom-left collapsible legend -->
    <div class="pointer-events-auto absolute bottom-3 left-3 z-10 flex flex-col items-start gap-1.5">
      <div
        v-if="showLegend"
        class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-lg border bg-background/92 px-3 py-2 text-[11px] shadow-sm backdrop-blur-sm"
      >
        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-emerald-600" />Progul Sesuai</span>
        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-amber-500" />Klarifikasi / EXIF</span>
        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-red-600" />Mismatch / Aduan</span>
        <span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full bg-sky-500" />Potensi PAD</span>
        <span class="flex items-center gap-1.5">
          <span class="size-2.5 rounded-full border border-dashed border-emerald-600 bg-emerald-500/20" />
          Geofence 300 m
        </span>
        <span class="flex items-center gap-1.5">
          <span class="h-0.5 w-3 bg-slate-800" />
          Batas Kecamatan
        </span>
        <button
          type="button"
          class="ml-1 text-[10px] font-medium text-muted-foreground underline-offset-2 hover:underline"
          @click="showLegend = false"
        >
          Sembunyikan
        </button>
      </div>

      <Button
        v-else
        type="button"
        size="sm"
        variant="secondary"
        class="h-7 px-2.5 text-[11px] shadow-sm"
        @click="showLegend = true"
      >
        <LayersIcon data-icon="inline-start" class="size-3" />
        <span>Legenda</span>
      </Button>
    </div>
  </div>
</template>
