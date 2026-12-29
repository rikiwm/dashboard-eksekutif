<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { AlertTriangle, Save } from '@lucide/vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { Spinner } from '@/components/ui/spinner';
import { api } from '@/lib/api';
import type { AgencyIndicatorItem, PublicServiceItem, SubActivityItem } from '../types';

const props = defineProps<{
    subActivity: SubActivityItem | null;
    publicService: PublicServiceItem | null;
    agencyIndicator?: AgencyIndicatorItem | null;
}>();

const emit = defineEmits<{
    'update:subActivity': [value: SubActivityItem | null];
    'update:publicService': [value: PublicServiceItem | null];
    'update:agencyIndicator': [value: AgencyIndicatorItem | null];
    updated: [];
}>();

const saving = ref(false);

const subForm = reactive({
    budget_realized: 0,
    physical_pct: 0,
    planned_pct: 0,
});

const svcForm = reactive({
    avg_completion_minutes: 1,
    monthly_volume: 0,
    complaint_count: 0,
    satisfaction_score: '' as string | number,
});

const indForm = reactive({
    target_value: 100,
    realized_value: 0,
});

watch(
    () => props.subActivity,
    (item) => {
        if (!item) return;
        subForm.budget_realized = item.budget_realized;
        subForm.physical_pct = item.physical_pct;
        subForm.planned_pct = item.planned_pct;
    },
    { immediate: true },
);

watch(
    () => props.publicService,
    (item) => {
        if (!item) return;
        svcForm.avg_completion_minutes = item.avg_completion_minutes;
        svcForm.monthly_volume = item.monthly_volume;
        svcForm.complaint_count = item.complaint_count;
        svcForm.satisfaction_score = item.satisfaction_score ?? '';
    },
    { immediate: true },
);

watch(
    () => props.agencyIndicator,
    (item) => {
        if (!item) return;
        indForm.target_value = item.target_value;
        indForm.realized_value = item.realized_value;
    },
    { immediate: true },
);

const previewIndicatorPct = computed(() => {
    if (indForm.target_value <= 0) return 0;
    return Math.min(120, (Number(indForm.realized_value) / Number(indForm.target_value)) * 100);
});

const previewFinancialPct = computed(() => {
    if (!props.subActivity || props.subActivity.budget_ceiling <= 0) return 0;
    return Math.min(100, (Number(subForm.budget_realized) / props.subActivity.budget_ceiling) * 100);
});

const previewGap = computed(() => previewFinancialPct.value - Number(subForm.physical_pct));

async function saveSubActivity(): Promise<void> {
    if (!props.subActivity) return;
    saving.value = true;
    try {
        await api.patch(`/agency-performance/sub-activities/${props.subActivity.id}`, {
            budget_realized: Number(subForm.budget_realized),
            physical_pct: Number(subForm.physical_pct),
            planned_pct: Number(subForm.planned_pct),
        });
        toast.success('Realisasi Sub Kegiatan berhasil diperbarui.');
        emit('update:subActivity', null);
        emit('updated');
    } catch {
        toast.error('Gagal memperbarui realisasi Sub Kegiatan.');
    } finally {
        saving.value = false;
    }
}

async function savePublicService(): Promise<void> {
    if (!props.publicService) return;
    saving.value = true;
    try {
        const satScore =
            svcForm.satisfaction_score === '' || svcForm.satisfaction_score === null
                ? null
                : Number(svcForm.satisfaction_score);

        await api.patch(`/agency-performance/services/${props.publicService.id}`, {
            avg_completion_minutes: Number(svcForm.avg_completion_minutes),
            monthly_volume: Number(svcForm.monthly_volume),
            complaint_count: Number(svcForm.complaint_count),
            satisfaction_score: satScore,
        });
        toast.success('Metrik Layanan Publik berhasil diperbarui.');
        emit('update:publicService', null);
        emit('updated');
    } catch {
        toast.error('Gagal memperbarui metrik Layanan Publik.');
    } finally {
        saving.value = false;
    }
}

async function saveAgencyIndicator(): Promise<void> {
    if (!props.agencyIndicator) return;
    saving.value = true;
    try {
        await api.patch(`/agency-performance/indicators/${props.agencyIndicator.id}`, {
            target_value: Number(indForm.target_value),
            realized_value: Number(indForm.realized_value),
        });
        toast.success('Capaian indikator e-Kinerja berhasil diperbarui.');
        emit('update:agencyIndicator', null);
        emit('updated');
    } catch {
        toast.error('Gagal memperbarui indikator e-Kinerja.');
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Dialog
        :open="subActivity !== null"
        @update:open="(open) => !open && emit('update:subActivity', null)"
    >
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Update Realisasi Sub Kegiatan</DialogTitle>
                <DialogDescription>
                    {{ subActivity?.code }} — {{ subActivity?.name }}
                </DialogDescription>
            </DialogHeader>

            <form class="flex flex-col gap-4" @submit.prevent="saveSubActivity">
                <FieldGroup>
                    <Field>
                        <FieldLabel for="sub-budget-realized">
                            Realisasi Anggaran (Rp) — Pagu: Rp
                            {{ subActivity?.budget_ceiling.toLocaleString('id-ID') }}
                        </FieldLabel>
                        <Input
                            id="sub-budget-realized"
                            v-model.number="subForm.budget_realized"
                            type="number"
                            min="0"
                            step="1000"
                            required
                        />
                    </Field>

                    <div class="grid grid-cols-2 gap-4">
                        <Field>
                            <FieldLabel for="sub-physical-pct">Progres Fisik Klaim (%)</FieldLabel>
                            <Input
                                id="sub-physical-pct"
                                v-model.number="subForm.physical_pct"
                                type="number"
                                min="0"
                                max="100"
                                step="0.1"
                                required
                            />
                        </Field>
                        <Field>
                            <FieldLabel for="sub-planned-pct">Target Rencana S-Curve (%)</FieldLabel>
                            <Input
                                id="sub-planned-pct"
                                v-model.number="subForm.planned_pct"
                                type="number"
                                min="0"
                                max="100"
                                step="0.1"
                                required
                            />
                        </Field>
                    </div>
                </FieldGroup>

                <div class="rounded-lg border bg-muted/40 p-3 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Kalkulasi Serapan Keuangan:</span>
                        <span class="font-semibold tabular-nums">{{ previewFinancialPct.toFixed(1) }}%</span>
                    </div>
                    <div class="mt-1 flex items-center justify-between">
                        <span class="text-muted-foreground">Selisih Keuangan – Fisik:</span>
                        <span
                            class="font-semibold tabular-nums"
                            :class="previewGap >= 15 ? 'text-destructive' : 'text-foreground'"
                        >
                            {{ previewGap > 0 ? `+${previewGap.toFixed(1)}%` : `${previewGap.toFixed(1)}%` }}
                        </span>
                    </div>
                </div>

                <Alert v-if="previewGap >= 15" variant="destructive">
                    <AlertTriangle class="size-4" />
                    <AlertTitle>Peringatan Aturan R-OPD-02</AlertTitle>
                    <AlertDescription>
                        Serapan keuangan mendahului progres fisik ≥ 15%. Sub kegiatan ini akan ditandai untuk uji petik Tim Khusus.
                    </AlertDescription>
                </Alert>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:subActivity', null)"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="saving">
                        <Spinner v-if="saving" data-icon="inline-start" />
                        <Save v-else data-icon="inline-start" />
                        Simpan Realisasi
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="publicService !== null"
        @update:open="(open) => !open && emit('update:publicService', null)"
    >
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Update Metrik Layanan Publik</DialogTitle>
                <DialogDescription>
                    {{ publicService?.code }} — {{ publicService?.name }} (Standar SLA:
                    {{ publicService?.sla_minutes }} menit)
                </DialogDescription>
            </DialogHeader>

            <form class="flex flex-col gap-4" @submit.prevent="savePublicService">
                <FieldGroup>
                    <div class="grid grid-cols-2 gap-4">
                        <Field>
                            <FieldLabel for="svc-avg-min">Rata-rata Selesai (Menit)</FieldLabel>
                            <Input
                                id="svc-avg-min"
                                v-model.number="svcForm.avg_completion_minutes"
                                type="number"
                                min="1"
                                required
                            />
                        </Field>
                        <Field>
                            <FieldLabel for="svc-volume">Volume Bulanan</FieldLabel>
                            <Input
                                id="svc-volume"
                                v-model.number="svcForm.monthly_volume"
                                type="number"
                                min="0"
                                required
                            />
                        </Field>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <Field>
                            <FieldLabel for="svc-complaints">Jumlah Pengaduan</FieldLabel>
                            <Input
                                id="svc-complaints"
                                v-model.number="svcForm.complaint_count"
                                type="number"
                                min="0"
                                required
                            />
                        </Field>
                        <Field>
                            <FieldLabel for="svc-ikm">Skor IKM (0–100)</FieldLabel>
                            <Input
                                id="svc-ikm"
                                v-model="svcForm.satisfaction_score"
                                type="number"
                                min="0"
                                max="100"
                                step="0.1"
                                placeholder="Opsional"
                            />
                        </Field>
                    </div>
                </FieldGroup>

                <Alert
                    v-if="publicService && Number(svcForm.avg_completion_minutes) > publicService.sla_minutes"
                    variant="destructive"
                >
                    <AlertTriangle class="size-4" />
                    <AlertTitle>Melebihi Standar SLA</AlertTitle>
                    <AlertDescription>
                        Waktu penyelesaian ({{ svcForm.avg_completion_minutes }} menit) melampaui batas SLA
                        {{ publicService.sla_minutes }} menit.
                    </AlertDescription>
                </Alert>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:publicService', null)"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="saving">
                        <Spinner v-if="saving" data-icon="inline-start" />
                        <Save v-else data-icon="inline-start" />
                        Simpan Metrik
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog
        :open="Boolean(agencyIndicator)"
        @update:open="(open) => !open && emit('update:agencyIndicator', null)"
    >
        <DialogContent class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>Update Capaian Indikator e-Kinerja / SAKIP</DialogTitle>
                <DialogDescription>
                    {{ agencyIndicator?.code }} — {{ agencyIndicator?.name }} ({{ agencyIndicator?.unit }})
                </DialogDescription>
            </DialogHeader>

            <form class="flex flex-col gap-4" @submit.prevent="saveAgencyIndicator">
                <FieldGroup>
                    <div class="grid grid-cols-2 gap-4">
                        <Field>
                            <FieldLabel for="ind-target">Target</FieldLabel>
                            <Input
                                id="ind-target"
                                v-model.number="indForm.target_value"
                                type="number"
                                min="0.01"
                                step="0.01"
                                required
                            />
                        </Field>
                        <Field>
                            <FieldLabel for="ind-realized">Realisasi</FieldLabel>
                            <Input
                                id="ind-realized"
                                v-model.number="indForm.realized_value"
                                type="number"
                                min="0"
                                step="0.01"
                                required
                            />
                        </Field>
                    </div>
                </FieldGroup>

                <div class="rounded-lg border bg-muted/40 p-3 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-muted-foreground">Kalkulasi Capaian e-Kinerja:</span>
                        <span class="font-semibold tabular-nums">{{ previewIndicatorPct.toFixed(1) }}%</span>
                    </div>
                </div>

                <Alert
                    v-if="
                        previewIndicatorPct >= 100 &&
                        agencyIndicator?.sub_activity &&
                        !['verified_field', 'verified_doc'].includes(agencyIndicator.sub_activity.verification_status)
                    "
                    variant="destructive"
                >
                    <AlertTriangle class="size-4" />
                    <AlertTitle>Peringatan Aturan R-OPD-03</AlertTitle>
                    <AlertDescription>
                        Capaian indikator mencapai 100%, namun sub kegiatan pendukung belum terverifikasi
                        ({{ agencyIndicator.sub_activity.verification_status }}).
                    </AlertDescription>
                </Alert>

                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="emit('update:agencyIndicator', null)"
                    >
                        Batal
                    </Button>
                    <Button type="submit" :disabled="saving">
                        <Spinner v-if="saving" data-icon="inline-start" />
                        <Save v-else data-icon="inline-start" />
                        Simpan Capaian
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
