<script setup lang="ts">
import { computed } from 'vue';
import { RotateCcwIcon, SearchIcon } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { Label } from '@/components/ui/label';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Switch } from '@/components/ui/switch';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
  LAYER_META,
  type BasemapStyle,
  type StrategicLayerKey,
} from '../types';

const searchQuery = defineModel<string>('searchQuery', { required: true });
const selectedDistrict = defineModel<string>('selectedDistrict', { required: true });
const activeLayers = defineModel<StrategicLayerKey[]>('activeLayers', { required: true });
const showProgul = defineModel<boolean>('showProgul', { required: true });
const showIssues = defineModel<boolean>('showIssues', { required: true });
const showEvidences = defineModel<boolean>('showEvidences', { required: true });
const showGeofence = defineModel<boolean>('showGeofence', { required: true });
const basemap = defineModel<BasemapStyle>('basemap', { required: true });

const { districts, layerCounts, progulCount, issueCount, evidenceCount } = defineProps<{
  districts: string[];
  layerCounts: Record<string, number>;
  progulCount: number;
  issueCount: number;
  evidenceCount: number;
}>();

function isLayerActive(key: StrategicLayerKey): boolean {
  return activeLayers.value.includes(key);
}

function toggleLayer(key: StrategicLayerKey, checked: boolean): void {
  if (checked && !activeLayers.value.includes(key)) {
    activeLayers.value = [...activeLayers.value, key];
  } else if (!checked) {
    activeLayers.value = activeLayers.value.filter((k) => k !== key);
  }
}

function selectAllLayers(): void {
  activeLayers.value = LAYER_META.map((m) => m.key);
}

function clearLayers(): void {
  activeLayers.value = [];
}

const hasActiveFilter = computed(() =>
  searchQuery.value.trim() !== ''
  || selectedDistrict.value !== 'all'
  || activeLayers.value.length !== LAYER_META.length
  || !showProgul.value
  || !showIssues.value
  || !showEvidences.value,
);

function resetAllFilters(): void {
  searchQuery.value = '';
  selectedDistrict.value = 'all';
  activeLayers.value = LAYER_META.map((m) => m.key);
  showProgul.value = true;
  showIssues.value = true;
  showEvidences.value = true;
  showGeofence.value = true;
}
</script>

<template>
  <Card size="sm" class="flex h-full flex-col gap-2.5 py-3">
    <CardHeader class="pb-1">
      <div class="flex items-start justify-between gap-2">
        <div>
          <CardTitle class="text-sm font-semibold">Kontrol Peta &amp; Layer</CardTitle>
          <CardDescription class="text-xs">Filter wilayah, layer strategis, dan overlay verifikasi</CardDescription>
        </div>
        <Button
          v-if="hasActiveFilter"
          type="button"
          size="xs"
          variant="ghost"
          class="px-2 text-xs text-muted-foreground"
          @click="resetAllFilters"
        >
          <RotateCcwIcon data-icon="inline-start" class="size-3" />
          <span>Reset</span>
        </Button>
      </div>
    </CardHeader>

    <CardContent class="flex flex-1 flex-col gap-3 overflow-hidden">
      <div class="flex flex-col gap-2">
        <InputGroup>
          <InputGroupAddon align="inline-start">
            <SearchIcon class="size-3.5 text-muted-foreground" />
          </InputGroupAddon>
          <InputGroupInput
            v-model="searchQuery"
            class="h-8 text-xs"
            placeholder="Cari lokasi, PAD, Progul..."
          />
        </InputGroup>

        <Select v-model="selectedDistrict">
          <SelectTrigger class="h-8 text-xs" aria-label="Filter Kecamatan">
            <SelectValue placeholder="Semua Kecamatan" />
          </SelectTrigger>
          <SelectContent>
            <SelectGroup>
              <SelectItem value="all">Semua Kecamatan</SelectItem>
              <SelectItem v-for="dist in districts" :key="dist" :value="dist">
                {{ dist }}
              </SelectItem>
            </SelectGroup>
          </SelectContent>
        </Select>
      </div>

      <Separator />

      <ScrollArea class="flex-1 pr-2">
        <div class="flex flex-col gap-3">
          <!-- 7 Strategic Layers -->
          <div class="flex flex-col gap-1.5">
            <div class="flex items-center justify-between">
              <span class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
                7 Layer Strategis (PostGIS)
              </span>
              <div class="flex gap-1">
                <Button type="button" variant="ghost" size="xs" class="px-2 text-[11px]" @click="selectAllLayers">
                  Semua
                </Button>
                <Button type="button" variant="ghost" size="xs" class="px-2 text-[11px]" @click="clearLayers">
                  Nol
                </Button>
              </div>
            </div>

            <div
              v-for="meta in LAYER_META"
              :key="meta.key"
              class="neu-inset-sm flex items-center justify-between gap-2 rounded-lg px-2 py-1.5"
            >
              <div class="flex min-w-0 items-center gap-2">
                <span
                  class="size-2 shrink-0 rounded-full"
                  :style="{ backgroundColor: meta.color }"
                />
                <Label :for="`layer-${meta.key}`" class="cursor-pointer truncate text-xs font-medium">
                  {{ meta.label }}
                </Label>
              </div>
              <div class="flex items-center gap-2">
                <Badge variant="outline" class="px-1.5 py-0 text-[10px]">
                  {{ layerCounts[meta.key] ?? 0 }}
                </Badge>
                <Switch
                  :id="`layer-${meta.key}`"
                  size="sm"
                  :model-value="isLayerActive(meta.key)"
                  @update:model-value="(val: boolean) => toggleLayer(meta.key, val)"
                />
              </div>
            </div>
          </div>

          <Separator />

          <!-- 3 Cross-Module Overlays -->
          <div class="flex flex-col gap-1.5">
            <span class="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">
              Overlay Verifikasi Lintas Modul
            </span>

            <div class="neu-inset-sm flex items-center justify-between rounded-lg px-2 py-1.5">
              <div class="flex items-center gap-2">
                <span class="size-2 shrink-0 rounded-full bg-emerald-600" />
                <Label for="ov-progul" class="cursor-pointer text-xs font-medium">Renaksi Progul</Label>
              </div>
              <div class="flex items-center gap-2">
                <Badge variant="secondary" class="px-1.5 py-0 text-[10px]">{{ progulCount }}</Badge>
                <Switch id="ov-progul" v-model="showProgul" size="sm" />
              </div>
            </div>

            <div class="neu-inset-sm flex items-center justify-between rounded-lg px-2 py-1.5">
              <div class="flex items-center gap-2">
                <span class="size-2 shrink-0 rounded-full bg-rose-600" />
                <Label for="ov-issues" class="cursor-pointer text-xs font-medium">Aduan Publik (3 Kanal)</Label>
              </div>
              <div class="flex items-center gap-2">
                <Badge variant="secondary" class="px-1.5 py-0 text-[10px]">{{ issueCount }}</Badge>
                <Switch id="ov-issues" v-model="showIssues" size="sm" />
              </div>
            </div>

            <div class="neu-inset-sm flex items-center justify-between rounded-lg px-2 py-1.5">
              <div class="flex items-center gap-2">
                <span class="size-2 shrink-0 rounded-full bg-amber-500" />
                <Label for="ov-evidences" class="cursor-pointer text-xs font-medium">Foto Eviden EXIF</Label>
              </div>
              <div class="flex items-center gap-2">
                <Badge variant="secondary" class="px-1.5 py-0 text-[10px]">{{ evidenceCount }}</Badge>
                <Switch id="ov-evidences" v-model="showEvidences" size="sm" />
              </div>
            </div>

            <div class="neu-inset-sm flex items-center justify-between rounded-lg px-2 py-1.5">
              <Label for="ov-geofence" class="cursor-pointer text-xs font-medium">
                Radius Geofence 300 m
              </Label>
              <Switch id="ov-geofence" v-model="showGeofence" size="sm" />
            </div>
          </div>

          <Separator />

          <!-- Basemap Switcher -->
          <div class="flex flex-col gap-2">
            <span class="text-xs font-semibold uppercase tracking-wide text-muted-foreground">
              Gaya Peta Dasar
            </span>
            <ToggleGroup v-model="basemap" type="single" variant="outline" :spacing="1" class="w-full">
              <ToggleGroupItem value="osm" class="flex-1 text-xs">Jalan</ToggleGroupItem>
              <ToggleGroupItem value="topo" class="flex-1 text-xs">Terang</ToggleGroupItem>
              <ToggleGroupItem value="satellite" class="flex-1 text-xs">Satelit</ToggleGroupItem>
              <ToggleGroupItem value="dark" class="flex-1 text-xs">Gelap</ToggleGroupItem>
            </ToggleGroup>
          </div>
        </div>
      </ScrollArea>
    </CardContent>
  </Card>
</template>
