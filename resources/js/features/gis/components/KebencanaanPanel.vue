<script setup lang="ts">
import { computed, shallowRef, type Component } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  ActivityIcon,
  CloudDrizzleIcon,
  CloudIcon,
  CloudLightningIcon,
  CloudRainIcon,
  CloudSunIcon,
  DropletsIcon,
  MapIcon,
  RefreshCwIcon,
  ShieldAlertIcon,
  SunIcon,
  UmbrellaIcon,
  WindIcon,
} from '@lucide/vue';
import PadangGeoJsonMap from '@/features/gis/components/PadangGeoJsonMap.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Skeleton } from '@/components/ui/skeleton';
import { api } from '@/lib/api';
import type { ApiEnvelope } from '@/types/domain';

interface WeatherCurrent {
  temperature: number;
  apparent_temperature: number;
  humidity: number;
  precipitation: number;
  wind_speed: number;
  weather_label: string;
  weather_icon: string;
}

interface WeatherDaily {
  date: string;
  temp_max: number;
  temp_min: number;
  rain_probability: number;
  weather_label: string;
  weather_icon: string;
}

interface NearbyEarthquake {
  id: string;
  magnitude: number;
  place: string;
  time_iso: string | null;
  depth_km: number;
  distance_km: number;
}

interface KebencanaanPayload {
  weather: {
    current: WeatherCurrent | null;
    daily: WeatherDaily[];
    error: string | null;
  };
  earthquakes: {
    latest_bmkg: {
      tanggal: string;
      jam: string;
      magnitude: number;
      kedalaman: string;
      wilayah: string;
      dirasakan: string;
    } | null;
    nearby: NearbyEarthquake[];
  };
  incidents: {
    total: number;
    hazard_zones_count: number;
    notice: string;
  };
  geojson: {
    geojson_url: string;
    kecamatan_count: number;
    kelurahan_count: number;
  };
}

const props = defineProps<{
  selectedDistrict: string;
}>();

const emit = defineEmits<{
  'update:selectedDistrict': [value: string];
}>();

const refreshing = shallowRef(false);

const { data, isPending, refetch } = useQuery({
  queryKey: ['gis-kebencanaan'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<KebencanaanPayload>>('/gis/kebencanaan');
    return res.data.data;
  },
  staleTime: 300_000,
});

const selectedKecamatan = computed(() => (props.selectedDistrict === 'all' ? null : props.selectedDistrict));

function handleSelectKecamatan(kecamatan: string | null): void {
  emit('update:selectedDistrict', kecamatan ?? 'all');
}

async function refreshOverview(): Promise<void> {
  refreshing.value = true;
  try {
    await api.get<ApiEnvelope<KebencanaanPayload>>('/gis/kebencanaan', { params: { refresh: 1 } });
    await refetch();
  } finally {
    refreshing.value = false;
  }
}

function weatherIcon(key?: string): Component {
  switch (key) {
    case 'sun':
      return SunIcon;
    case 'cloud-sun':
      return CloudSunIcon;
    case 'cloud-drizzle':
      return CloudDrizzleIcon;
    case 'cloud-rain':
      return CloudRainIcon;
    case 'cloud-lightning':
      return CloudLightningIcon;
    default:
      return CloudIcon;
  }
}

function formatDayShort(isoDate: string): string {
  const dt = new Date(`${isoDate}T00:00:00`);
  return dt.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' });
}
</script>

<template>
  <div class="flex flex-col gap-3">
    <div class="flex flex-wrap items-center justify-between gap-2.5">
      <div class="flex flex-col gap-0.5">
        <h2 class="text-base font-semibold tracking-tight">Pantauan Kebencanaan, Gempa &amp; Cuaca</h2>
        <p class="text-xs text-muted-foreground">
          Peta wilayah administratif GeoJSON Kota Padang, prakiraan cuaca, serta pemantauan aktivitas seismik terkini.
        </p>
      </div>
      <Button size="sm" variant="outline" :disabled="refreshing" @click="refreshOverview">
        <RefreshCwIcon data-icon="inline-start" :class="{ 'animate-spin': refreshing }" />
        <span>Muat Ulang</span>
      </Button>
    </div>

    <div v-if="isPending" class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
      <Skeleton v-for="n in 4" :key="n" class="h-24 rounded-xl" />
    </div>

    <template v-else-if="data">
      <!-- 4 KPI Cards -->
      <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-start justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Cuaca Padang</span>
              <span class="text-lg font-bold tabular-nums">
                {{ data.weather.current ? `${data.weather.current.temperature}°C` : '—' }}
              </span>
              <span class="text-[11px] text-muted-foreground">
                {{ data.weather.current ? `${data.weather.current.weather_label} · Kelembapan ${data.weather.current.humidity}%` : (data.weather.error ?? 'Memuat cuaca') }}
              </span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-muted-foreground">
              <component :is="weatherIcon(data.weather.current?.weather_icon)" class="size-3.5" />
            </div>
          </CardContent>
        </Card>

        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-start justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Kejadian Bencana</span>
              <div class="flex items-center gap-1.5">
                <span class="text-lg font-bold tabular-nums">{{ data.incidents.total }} Laporan</span>
                <Badge variant="outline" class="px-1.5 py-0 text-[10px]">
                  {{ data.incidents.total === 0 ? 'Kosong' : 'Aktif' }}
                </Badge>
              </div>
              <span class="text-[11px] text-muted-foreground">{{ data.incidents.notice }}</span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-amber-500">
              <ShieldAlertIcon class="size-3.5" />
            </div>
          </CardContent>
        </Card>

        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-start justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Gempa Sekitar (&le;400 km)</span>
              <span class="text-lg font-bold tabular-nums">{{ data.earthquakes.nearby.length }} Kejadian</span>
              <span class="text-[11px] text-muted-foreground">
                {{ data.earthquakes.nearby[0] ? `Terbaru M ${data.earthquakes.nearby[0].magnitude} · ${data.earthquakes.nearby[0].distance_km} km` : 'Tidak ada aktivitas baru' }}
              </span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-rose-500">
              <ActivityIcon class="size-3.5" />
            </div>
          </CardContent>
        </Card>

        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-start justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Peta GeoJSON</span>
              <span class="text-lg font-bold tabular-nums">{{ data.geojson.kecamatan_count }} Kecamatan</span>
              <span class="text-[11px] text-muted-foreground">{{ data.geojson.kelurahan_count }} kelurahan terpetakan</span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-emerald-600">
              <MapIcon class="size-3.5" />
            </div>
          </CardContent>
        </Card>
      </div>

      <!-- Weather + GeoJSON Map Grid -->
      <div class="grid gap-3 lg:grid-cols-12">
        <Card size="sm" class="gap-2.5 py-3 lg:col-span-5">
          <CardHeader>
            <CardTitle class="text-sm font-semibold">Info Cuaca Kota Padang</CardTitle>
            <CardDescription class="text-xs">Kondisi terkini &amp; prakiraan 5 hari ke depan (WIB).</CardDescription>
          </CardHeader>
          <CardContent class="flex flex-col gap-3">
            <div v-if="data.weather.current" class="neu-inset flex items-center justify-between rounded-xl p-3">
              <div class="flex items-center gap-2.5">
                <div class="neu-surface flex size-10 items-center justify-center rounded-xl">
                  <component :is="weatherIcon(data.weather.current.weather_icon)" class="size-5 text-primary" />
                </div>
                <div>
                  <div class="text-xl font-bold tabular-nums">{{ data.weather.current.temperature }}°C</div>
                  <div class="text-xs text-muted-foreground">{{ data.weather.current.weather_label }}</div>
                </div>
              </div>
              <div class="text-right">
                <div class="text-[11px] text-muted-foreground">Terasa seperti</div>
                <div class="text-xs font-semibold tabular-nums">{{ data.weather.current.apparent_temperature }}°C</div>
              </div>
            </div>

            <div v-if="data.weather.current" class="grid grid-cols-3 gap-2 text-xs">
              <div class="neu-inset-sm flex items-center gap-2 rounded-lg p-2">
                <DropletsIcon class="size-3.5 text-sky-500" />
                <div>
                  <div class="text-[10px] text-muted-foreground">Kelembapan</div>
                  <div class="font-semibold">{{ data.weather.current.humidity }}%</div>
                </div>
              </div>
              <div class="neu-inset-sm flex items-center gap-2 rounded-lg p-2">
                <WindIcon class="size-3.5 text-teal-500" />
                <div>
                  <div class="text-[10px] text-muted-foreground">Angin</div>
                  <div class="font-semibold">{{ data.weather.current.wind_speed }} km/j</div>
                </div>
              </div>
              <div class="neu-inset-sm flex items-center gap-2 rounded-lg p-2">
                <UmbrellaIcon class="size-3.5 text-indigo-500" />
                <div>
                  <div class="text-[10px] text-muted-foreground">Presipitasi</div>
                  <div class="font-semibold">{{ data.weather.current.precipitation }} mm</div>
                </div>
              </div>
            </div>

            <div class="flex flex-col gap-1.5">
              <div
                v-for="day in data.weather.daily"
                :key="day.date"
                class="neu-inset-sm flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs"
              >
                <div class="flex items-center gap-2">
                  <component :is="weatherIcon(day.weather_icon)" class="size-3.5 text-muted-foreground" />
                  <div>
                    <div class="font-medium">{{ formatDayShort(day.date) }}</div>
                    <div class="text-[10px] text-muted-foreground">{{ day.weather_label }}</div>
                  </div>
                </div>
                <div class="flex items-center gap-2">
                  <Badge variant="secondary" class="px-1.5 py-0 text-[10px]">Hujan {{ day.rain_probability }}%</Badge>
                  <span class="font-mono text-xs font-semibold">{{ Math.round(day.temp_min) }}° / {{ Math.round(day.temp_max) }}°C</span>
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        <Card size="sm" class="gap-2.5 py-3 lg:col-span-7">
          <CardHeader>
            <CardTitle class="text-sm font-semibold">Peta GeoJSON Kota Padang</CardTitle>
            <CardDescription class="text-xs">
              Batas administratif {{ data.geojson.kecamatan_count }} kecamatan dan {{ data.geojson.kelurahan_count }} kelurahan.
            </CardDescription>
          </CardHeader>
          <CardContent>
            <PadangGeoJsonMap
              :geojson-url="data.geojson.geojson_url"
              :selected-kecamatan="selectedKecamatan"
              @select-kecamatan="handleSelectKecamatan"
            />
          </CardContent>
        </Card>
      </div>

      <!-- Seismic List -->
      <Card v-if="data.earthquakes.nearby.length > 0 || data.earthquakes.latest_bmkg" size="sm" class="gap-2 py-3">
        <CardHeader class="pb-1">
          <CardTitle class="text-sm font-semibold">Aktivitas Seismik Terkini (BMKG &amp; USGS &le;400 km)</CardTitle>
        </CardHeader>
        <CardContent class="flex flex-col gap-2">
          <div
            v-if="data.earthquakes.latest_bmkg"
            class="neu-inset-sm flex flex-wrap items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-xs"
          >
            <div class="flex items-center gap-2">
              <Badge variant="outline">BMKG Nasional</Badge>
              <span class="font-semibold">M {{ data.earthquakes.latest_bmkg.magnitude }}</span>
              <span>{{ data.earthquakes.latest_bmkg.wilayah }}</span>
            </div>
            <span class="text-muted-foreground">
              {{ data.earthquakes.latest_bmkg.tanggal }} {{ data.earthquakes.latest_bmkg.jam }} · Kedalaman {{ data.earthquakes.latest_bmkg.kedalaman }}
            </span>
          </div>
          <div class="grid gap-2 md:grid-cols-2">
            <div
              v-for="eq in data.earthquakes.nearby"
              :key="eq.id"
              class="neu-inset-sm flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs"
            >
              <div class="flex items-center gap-2">
                <Badge :variant="eq.magnitude >= 5 ? 'destructive' : 'secondary'">M {{ eq.magnitude }}</Badge>
                <span class="font-medium">{{ eq.place }}</span>
              </div>
              <span class="shrink-0 font-mono text-muted-foreground">{{ eq.distance_km }} km · {{ eq.depth_km }} km</span>
            </div>
          </div>
        </CardContent>
      </Card>
    </template>
  </div>
</template>
