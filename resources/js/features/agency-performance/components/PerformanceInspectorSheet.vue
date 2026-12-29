<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink } from 'vue-router';
import { toast } from 'vue-sonner';
import {
    AlertTriangle,
    ArrowUpRight,
    ClipboardCheck,
    Clock,
    Pencil,
    ShieldCheck,
} from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { api } from '@/lib/api';
import type { InspectorSelection } from '../types';

const props = defineProps<{
    selection: InspectorSelection;
}>();

const emit = defineEmits<{
    close: [];
    edit: [selection: NonNullable<InspectorSelection>];
    updated: [];
}>();

const requestingVisit = ref(false);

function visitResultLabel(result: string): string {
    switch (result) {
        case 'sesuai':
            return 'Sesuai Fakta';
        case 'sebagian':
            return 'Sebagian Sesuai';
        case 'tidak_sesuai':
            return 'Tidak Sesuai';
        default:
            return 'Menunggu Kunjungan';
    }
}

async function requestDynamicVisit(): Promise<void> {
    if (!props.selection) return;
    requestingVisit.value = true;
    try {
        await api.post('/verification/visits/dynamic', {
            target_type: props.selection.kind,
            target_id: props.selection.item.id,
            notes:
                props.selection.kind === 'sub_activity'
                    ? `Permintaan uji petik dinamis Sub Kegiatan ${props.selection.item.code}`
                    : `Permintaan uji petik SLA dinamis Layanan ${props.selection.item.name}`,
        });
        toast.success('Permintaan uji petik dinamis berhasil dikirim ke Tim Khusus.');
        emit('updated');
    } catch {
        toast.error('Gagal mengirim permintaan uji petik dinamis.');
    } finally {
        requestingVisit.value = false;
    }
}
</script>

<template>
    <Sheet :open="selection !== null" @update:open="(open) => !open && emit('close')">
        <SheetContent class="flex w-full flex-col gap-0 p-0 sm:max-w-xl">
            <SheetHeader class="border-b px-6 py-4">
                <div class="flex items-center gap-2">
                    <Badge variant="outline">
                        {{ selection?.kind === 'sub_activity' ? 'Sub Kegiatan OPD' : 'Layanan Publik' }}
                    </Badge>
                    <Badge variant="secondary">
                        {{ selection?.item.agency?.short_name }}
                    </Badge>
                </div>
                <SheetTitle class="mt-1 text-base">
                    {{ selection?.item.name }}
                </SheetTitle>
                <SheetDescription>
                    Kode: {{ selection?.item.code }} • Kanal Input: {{ selection?.item.input_channel }}
                </SheetDescription>
            </SheetHeader>

            <ScrollArea class="flex-1 px-6 py-4">
                <div v-if="selection?.kind === 'sub_activity'" class="flex flex-col gap-5">
                    <div class="rounded-lg border bg-muted/30 p-3 text-xs">
                        <div class="font-medium text-muted-foreground">Hierarki Program & Kegiatan</div>
                        <div class="mt-1 flex flex-col gap-0.5">
                            <span>
                                <strong>Program:</strong>
                                {{ selection.item.activity?.agency_program?.name ?? '—' }}
                            </span>
                            <span>
                                <strong>Kegiatan:</strong>
                                {{ selection.item.activity?.name ?? '—' }}
                            </span>
                        </div>
                    </div>

                    <div
                        v-if="selection.item.nomenclature"
                        class="rounded-lg border bg-muted/20 p-3 text-xs"
                    >
                        <div class="flex items-center justify-between gap-2 font-medium text-muted-foreground">
                            <span>Standar Nomenklatur SIPD</span>
                            <Badge variant="outline" class="font-mono text-[10px]">
                                {{ selection.item.nomenclature.code }}
                            </Badge>
                        </div>
                        <div class="mt-1.5 flex flex-col gap-1">
                            <span v-if="selection.item.nomenclature.performance_desc">
                                <strong>Kinerja:</strong> {{ selection.item.nomenclature.performance_desc }}
                            </span>
                            <span v-if="selection.item.nomenclature.indicator_name">
                                <strong>Indikator:</strong> {{ selection.item.nomenclature.indicator_name }}
                                <template v-if="selection.item.nomenclature.unit">
                                    ({{ selection.item.nomenclature.unit }})
                                </template>
                            </span>
                        </div>
                    </div>

                    <Alert v-if="selection.item.is_fin_phys_anomaly" variant="destructive">
                        <AlertTriangle class="size-4" />
                        <AlertTitle>Anomali R-OPD-02 Terdeteksi</AlertTitle>
                        <AlertDescription>
                            Serapan keuangan ({{ selection.item.financial_pct.toFixed(1) }}%) mendahului progres fisik
                            sebesar +{{ selection.item.fin_phys_gap.toFixed(1) }}%. Perlu klarifikasi OPD atau uji petik.
                        </AlertDescription>
                    </Alert>

                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Rencana S-Curve</div>
                            <div class="mt-1 text-lg font-bold tabular-nums">
                                {{ selection.item.planned_pct.toFixed(1) }}%
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Serapan Keuangan</div>
                            <div class="mt-1 text-lg font-bold tabular-nums text-blue-600 dark:text-blue-400">
                                {{ selection.item.financial_pct.toFixed(1) }}%
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Fisik Klaim</div>
                            <div class="mt-1 text-lg font-bold tabular-nums">
                                {{ selection.item.physical_pct.toFixed(1) }}%
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Fisik Fakta</div>
                            <div class="mt-1 text-lg font-bold tabular-nums text-emerald-600 dark:text-emerald-400">
                                {{
                                    selection.item.verified_physical_pct !== null
                                        ? `${selection.item.verified_physical_pct.toFixed(1)}%`
                                        : '—'
                                }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <h4 class="text-sm font-semibold">Keterkaitan Rencana Aksi Progul</h4>
                        <div
                            v-if="!selection.item.linked_action_plans?.length"
                            class="rounded-lg border border-dashed p-3 text-xs text-muted-foreground"
                        >
                            Belum terhubung langsung ke Rencana Aksi Progul.
                        </div>
                        <div
                            v-for="ap in selection.item.linked_action_plans"
                            :key="ap.id"
                            class="flex items-center justify-between gap-2 rounded-lg border p-3"
                        >
                            <div class="min-w-0">
                                <div class="truncate text-sm font-medium">{{ ap.title }}</div>
                                <div class="text-xs text-muted-foreground">
                                    {{ ap.flagship_program?.code }} — {{ ap.flagship_program?.name }}
                                </div>
                            </div>
                            <Button
                                v-if="ap.flagship_program_id"
                                as-child
                                variant="outline"
                                size="sm"
                            >
                                <RouterLink :to="`/progul/${ap.flagship_program_id}`">
                                    Buka
                                    <ArrowUpRight data-icon="inline-end" />
                                </RouterLink>
                            </Button>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <h4 class="text-sm font-semibold">Riwayat Uji Petik Tim Khusus</h4>
                        <div
                            v-if="!selection.item.field_visits?.length"
                            class="rounded-lg border border-dashed p-3 text-xs text-muted-foreground"
                        >
                            Belum ada kunjungan uji petik Tim Khusus untuk sub kegiatan ini.
                        </div>
                        <div
                            v-for="visit in selection.item.field_visits"
                            :key="visit.id"
                            class="flex flex-col gap-1 rounded-lg border p-3 text-xs"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <Badge variant="outline">
                                    {{ visit.visit_mode === 'dynamic' ? 'Dinamis' : 'Triwulanan' }}
                                </Badge>
                                <Badge
                                    :variant="visit.result === 'tidak_sesuai' ? 'destructive' : 'secondary'"
                                >
                                    {{ visitResultLabel(visit.result) }}
                                </Badge>
                            </div>
                            <div class="text-muted-foreground">
                                Verifikator: {{ visit.verifier?.name ?? 'Belum ditugaskan' }} •
                                Jadwal: {{ visit.scheduled_date ?? '—' }}
                            </div>
                            <p v-if="visit.notes" class="text-foreground">{{ visit.notes }}</p>
                        </div>
                    </div>
                </div>

                <div v-else-if="selection?.kind === 'public_service'" class="flex flex-col gap-5">
                    <Alert v-if="selection.item.sla_breached" variant="destructive">
                        <Clock class="size-4" />
                        <AlertTitle>Pelanggaran SLA Layanan (R-OPD-04)</AlertTitle>
                        <AlertDescription>
                            Waktu penyelesaian efektif ({{ selection.item.effective_sla_minutes }} menit) melampaui
                            standar SLA {{ selection.item.sla_minutes }} menit (+{{ selection.item.sla_gap_minutes }} menit).
                        </AlertDescription>
                    </Alert>

                    <div class="grid grid-cols-3 gap-3">
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Standar SLA</div>
                            <div class="mt-1 text-lg font-bold tabular-nums">
                                {{ selection.item.sla_minutes }} mnt
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Klaim OPD</div>
                            <div class="mt-1 text-lg font-bold tabular-nums">
                                {{ selection.item.avg_completion_minutes }} mnt
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-[11px] text-muted-foreground">Uji Petik Tim</div>
                            <div class="mt-1 text-lg font-bold tabular-nums">
                                {{
                                    selection.item.verified_sla_minutes !== null
                                        ? `${selection.item.verified_sla_minutes} mnt`
                                        : '—'
                                }}
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-3 text-xs">
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Volume / Bulan</div>
                            <div class="mt-1 text-base font-semibold tabular-nums">
                                {{ selection.item.monthly_volume.toLocaleString('id-ID') }}
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Pengaduan</div>
                            <div class="mt-1 text-base font-semibold tabular-nums">
                                {{ selection.item.complaint_count }}
                            </div>
                        </div>
                        <div class="rounded-lg border p-3">
                            <div class="text-muted-foreground">Skor IKM</div>
                            <div class="mt-1 text-base font-semibold tabular-nums">
                                {{
                                    selection.item.satisfaction_score !== null
                                        ? selection.item.satisfaction_score.toFixed(1)
                                        : '—'
                                }}
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-col gap-2">
                        <h4 class="text-sm font-semibold">Riwayat Uji Petik SLA Tim Khusus</h4>
                        <div
                            v-if="!selection.item.field_visits?.length"
                            class="rounded-lg border border-dashed p-3 text-xs text-muted-foreground"
                        >
                            Belum ada kunjungan uji petik SLA untuk layanan ini.
                        </div>
                        <div
                            v-for="visit in selection.item.field_visits"
                            :key="visit.id"
                            class="flex flex-col gap-1 rounded-lg border p-3 text-xs"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <Badge variant="outline">
                                    <ShieldCheck class="size-3" />
                                    {{ visit.visit_mode === 'dynamic' ? 'Dinamis' : 'Triwulanan' }}
                                </Badge>
                                <Badge
                                    :variant="visit.result === 'tidak_sesuai' ? 'destructive' : 'secondary'"
                                >
                                    {{ visitResultLabel(visit.result) }}
                                </Badge>
                            </div>
                            <div class="text-muted-foreground">
                                Verifikator: {{ visit.verifier?.name ?? 'Belum ditugaskan' }} •
                                Jadwal: {{ visit.scheduled_date ?? '—' }}
                            </div>
                            <p v-if="visit.notes" class="text-foreground">{{ visit.notes }}</p>
                        </div>
                    </div>
                </div>
            </ScrollArea>

            <SheetFooter class="border-t px-6 py-4">
                <div class="flex w-full flex-wrap items-center justify-between gap-2">
                    <Button
                        v-if="selection"
                        type="button"
                        variant="outline"
                        @click="emit('edit', selection)"
                    >
                        <Pencil data-icon="inline-start" />
                        Edit Data
                    </Button>
                    <Button
                        type="button"
                        :disabled="requestingVisit"
                        @click="requestDynamicVisit"
                    >
                        <Spinner v-if="requestingVisit" data-icon="inline-start" />
                        <ClipboardCheck v-else data-icon="inline-start" />
                        Minta Uji Petik Dinamis
                    </Button>
                </div>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>
