<script setup lang="ts">
import { computed, shallowRef } from 'vue';
import { CopyIcon, ExternalLinkIcon, MapPinIcon, ShieldAlertIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Progress } from '@/components/ui/progress';
import { Separator } from '@/components/ui/separator';
import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from '@/components/ui/sheet';
import { api } from '@/lib/api';
import {
  formatCurrencyIdr,
  formatDateId,
  formatIssueSource,
  formatLayerName,
  formatPercent,
} from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { GisSelection } from '../types';

const open = defineModel<boolean>('open', { required: true });

const { selection } = defineProps<{
  selection: GisSelection | null;
}>();

const auth = useAuthStore();
const requesting = shallowRef(false);

const coordsText = computed(() => {
  if (!selection) return '';
  const lat = selection.item.latitude;
  const lng = selection.item.longitude;
  if (lat === null || lng === null) return '';
  return `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
});

async function copyCoordinates(): Promise<void> {
  if (!coordsText.value) return;
  await navigator.clipboard.writeText(coordsText.value);
  toast.success('Koordinat disalin ke clipboard.');
}

async function requestDynamicVisit(): Promise<void> {
  if (!selection || selection.kind !== 'progul') return;
  requesting.value = true;
  try {
    await api.post('/verification/visits/dynamic', {
      target_type: 'action_plan',
      target_id: selection.item.id,
      notes: `Permintaan verifikasi dinamis dari Peta Strategis untuk: ${selection.item.title}`,
    });
    toast.success('Permintaan verifikasi lapangan dinamis dikirim ke Tim Khusus.');
  } catch {
    toast.error('Gagal mengirim permintaan verifikasi dinamis.');
  } finally {
    requesting.value = false;
  }
}
</script>

<template>
  <Sheet v-model:open="open">
    <SheetContent class="w-full overflow-y-auto sm:max-w-md">
      <template v-if="selection">
        <SheetHeader>
          <div class="flex items-center gap-2">
            <Badge variant="outline">
              <template v-if="selection.kind === 'feature'">{{ formatLayerName(selection.item.layer) }}</template>
              <template v-else-if="selection.kind === 'progul'">Renaksi Progul</template>
              <template v-else-if="selection.kind === 'issue'">{{ formatIssueSource(selection.item.source) }}</template>
              <template v-else>Foto Eviden EXIF</template>
            </Badge>
          </div>
          <SheetTitle>
            {{ selection.kind === 'feature' ? selection.item.name : selection.item.title }}
          </SheetTitle>
          <SheetDescription>
            <template v-if="selection.kind === 'feature'">
              {{ selection.item.district ?? 'Kota Padang' }} · Kode {{ selection.item.code ?? '—' }}
            </template>
            <template v-else-if="selection.kind === 'progul'">
              {{ selection.item.program_code }} · {{ selection.item.agency ?? 'OPD' }}
            </template>
            <template v-else-if="selection.kind === 'issue'">
              {{ selection.item.category }} · {{ selection.item.district ?? 'Kota Padang' }}
            </template>
            <template v-else>
              Kategori {{ selection.item.category }} · Diambil {{ formatDateId(selection.item.captured_at) }}
            </template>
          </SheetDescription>
        </SheetHeader>

        <div class="mt-5 flex flex-col gap-4 px-1">
          <div v-if="coordsText" class="flex items-center justify-between rounded-lg border bg-muted/40 px-3 py-2 text-xs">
            <span class="flex items-center gap-1.5 font-mono">
              <MapPinIcon class="size-3.5 text-muted-foreground" />
              {{ coordsText }}
            </span>
            <Button type="button" size="sm" variant="ghost" class="h-7 px-2" @click="copyCoordinates">
              <CopyIcon data-icon="inline-start" />
              <span>Salin</span>
            </Button>
          </div>

          <Separator />

          <!-- Feature Detail -->
          <template v-if="selection.kind === 'feature'">
            <div v-if="selection.item.layer === 'potensi_pad'" class="flex flex-col gap-3">
              <div class="flex justify-between text-sm">
                <span class="text-muted-foreground">Potensi PAD</span>
                <span class="font-semibold">{{ formatCurrencyIdr(Number(selection.item.properties.potential_idr ?? 0)) }}</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-muted-foreground">Realisasi PAD</span>
                <span class="font-semibold">{{ formatCurrencyIdr(Number(selection.item.properties.realized_idr ?? 0)) }}</span>
              </div>
              <div class="flex justify-between text-sm">
                <span class="text-muted-foreground">Gap Potensi</span>
                <Badge variant="secondary">{{ selection.item.properties.gap_pct ?? 0 }}%</Badge>
              </div>
            </div>

            <div v-else class="flex flex-col gap-2">
              <div
                v-for="(val, key) in selection.item.properties"
                :key="String(key)"
                class="flex items-center justify-between rounded-md border px-3 py-2 text-sm"
              >
                <span class="text-xs text-muted-foreground">{{ String(key) }}</span>
                <span class="font-medium">{{ String(val) }}</span>
              </div>
            </div>
          </template>

          <!-- Progul Point Detail -->
          <template v-else-if="selection.kind === 'progul'">
            <div class="flex items-center justify-between">
              <span class="text-sm text-muted-foreground">Status Verifikasi</span>
              <StatusBadge :status="selection.item.verification_status" />
            </div>

            <div class="flex flex-col gap-2 rounded-lg border p-3">
              <div class="flex justify-between text-sm">
                <span>Dilaporkan (Klaim OPD)</span>
                <span class="font-semibold">{{ formatPercent(selection.item.reported_progress_pct) }}</span>
              </div>
              <Progress :model-value="selection.item.reported_progress_pct" />
              <div class="mt-2 flex justify-between text-sm">
                <span>Terverifikasi (Fakta Lapangan)</span>
                <span class="font-semibold">{{ formatPercent(selection.item.verified_progress_pct) }}</span>
              </div>
              <Progress :model-value="selection.item.verified_progress_pct" />
              <div class="mt-1 text-xs text-muted-foreground">
                Gap Verifikasi: <strong>{{ formatPercent(selection.item.verification_gap_pct) }}</strong>
              </div>
            </div>

            <div class="flex flex-col gap-2">
              <Button as-child variant="outline">
                <RouterLink :to="`/progul/${selection.item.flagship_program_id}`">
                  <ExternalLinkIcon data-icon="inline-start" />
                  <span>Buka Detail Progul &amp; Bukti</span>
                </RouterLink>
              </Button>
              <Button
                v-if="auth.can('verification.request_dynamic')"
                variant="secondary"
                :disabled="requesting"
                @click="requestDynamicVisit"
              >
                <ShieldAlertIcon data-icon="inline-start" />
                <span>Minta Verifikasi Dinamis Tim Khusus</span>
              </Button>
            </div>
          </template>

          <!-- Issue Point Detail -->
          <template v-else-if="selection.kind === 'issue'">
            <div class="flex items-center gap-2">
              <Badge :variant="selection.item.sentiment === 'negative' ? 'destructive' : 'default'">
                {{ selection.item.sentiment }}
              </Badge>
              <Badge variant="secondary">{{ selection.item.status }}</Badge>
            </div>
            <p class="text-sm leading-relaxed">{{ selection.item.description }}</p>
            <div class="text-xs text-muted-foreground">
              OPD Tujuan: {{ selection.item.agency ?? '—' }} · Progul: {{ selection.item.program_code ?? 'Umum' }}
            </div>
          </template>

          <!-- Evidence EXIF Detail -->
          <template v-else>
            <div class="flex items-center justify-between">
              <span class="text-sm text-muted-foreground">Status Eviden</span>
              <StatusBadge :status="selection.item.verification_status" />
            </div>
            <div v-if="selection.item.geotag_check" class="rounded-lg border p-3 text-sm">
              <div class="font-medium">
                Validasi Geotag: {{ selection.item.geotag_check.passed ? 'Dalam Radius' : 'Di Luar Radius 300 m' }}
              </div>
              <p class="mt-1 text-xs text-muted-foreground">
                {{ selection.item.geotag_check.detail?.message }}
              </p>
            </div>
          </template>
        </div>
      </template>
    </SheetContent>
  </Sheet>
</template>
