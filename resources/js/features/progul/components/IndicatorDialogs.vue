<script setup lang="ts">
import { computed, reactive, shallowRef } from 'vue';
import { toast } from 'vue-sonner';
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
import { Field, FieldDescription, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import type { IndicatorAchievement, ProgramIndicator } from '@/types/domain';

const { programId, fiscalYear } = defineProps<{
  programId: string;
  fiscalYear: number;
}>();

const emit = defineEmits<{
  updated: [];
}>();

// 1. Add Indicator + Targets
const addOpen = shallowRef(false);
const savingInd = shallowRef(false);
const indForm = reactive({
  level: 'output',
  code: '',
  name: '',
  operational_definition: '',
  measurement_method: '',
  unit: 'unit',
  direction: 'higher_better',
  aggregation_method: 'cumulative',
  target_q1: 25,
  target_q2: 50,
  target_q3: 75,
  target_q4: 100,
  target_annual: 100,
});

const targetConsistencyError = computed(() => {
  const q1 = Number(indForm.target_q1);
  const q2 = Number(indForm.target_q2);
  const q3 = Number(indForm.target_q3);
  const q4 = Number(indForm.target_q4);
  const annual = Number(indForm.target_annual);

  if (indForm.aggregation_method === 'cumulative') {
    const ok = Math.abs(q4 - annual) <= 0.01 || Math.abs(q1 + q2 + q3 + q4 - annual) <= 0.01;
    return ok ? null : 'Untuk kumulatif, target Tahunan harus sama dengan Q4 (progresif) atau Q1+Q2+Q3+Q4 (inkremental).';
  }
  if (indForm.aggregation_method === 'average') {
    const ok = Math.abs((q1 + q2 + q3 + q4) / 4 - annual) <= 0.5;
    return ok ? null : 'Untuk rata-rata, target Tahunan harus sama dengan rata-rata Q1–Q4.';
  }
  const ok = Math.abs(q4 - annual) <= 0.01;
  return ok ? null : 'Untuk posisi akhir (last), target Tahunan harus sama dengan Q4.';
});

// 2. Record Achievement (with IKM survey metadata for Impact)
const achOpen = shallowRef(false);
const savingAch = shallowRef(false);
const activeIndicator = shallowRef<ProgramIndicator | null>(null);
const achForm = reactive({
  indicator_target_id: '',
  reported_value: 0,
  notes: '',
  survey_name: '',
  institution: '',
  sample_size: 400,
  survey_date: '2026-11-30',
});

// 3. Revise Target (Bappeda)
const revOpen = shallowRef(false);
const savingRev = shallowRef(false);
const revForm = reactive({
  period: 'Q4',
  target_value: 0,
  revision_reason: '',
});

// 4. Upload Achievement Evidence
const evOpen = shallowRef(false);
const uploadingEv = shallowRef(false);
const activeAchievement = shallowRef<IndicatorAchievement | null>(null);
const selectedEvFile = shallowRef<File | null>(null);
const evForm = reactive({
  category: 'document',
  title: '',
  description: '',
  external_url: '',
});

function openAddIndicator(): void {
  indForm.code = '';
  indForm.name = '';
  indForm.operational_definition = '';
  indForm.measurement_method = '';
  addOpen.value = true;
}

function openRecordAchievement(indicator: ProgramIndicator): void {
  activeIndicator.value = indicator;
  const firstTarget = indicator.targets?.[0];
  achForm.indicator_target_id = firstTarget?.id ?? '';
  achForm.reported_value = 0;
  achForm.notes = '';
  achForm.survey_name = '';
  achForm.institution = '';
  achOpen.value = true;
}

function openReviseTarget(indicator: ProgramIndicator): void {
  activeIndicator.value = indicator;
  const firstTarget = indicator.targets?.[0];
  revForm.period = firstTarget?.period ?? 'Q4';
  revForm.target_value = firstTarget?.target_value ?? 0;
  revForm.revision_reason = '';
  revOpen.value = true;
}

function openUploadAchievementEvidence(achievement: IndicatorAchievement, indicator: ProgramIndicator): void {
  activeAchievement.value = achievement;
  activeIndicator.value = indicator;
  evForm.category = indicator.level === 'impact' ? 'survey_report' : 'document';
  evForm.title = `Bukti Capaian ${indicator.code} (${achievement.period})`;
  evForm.description = '';
  evForm.external_url = '';
  selectedEvFile.value = null;
  evOpen.value = true;
}

function handleEvFileChange(event: Event): void {
  const input = event.target as HTMLInputElement;
  selectedEvFile.value = input.files?.[0] ?? null;
}

async function submitIndicator(): Promise<void> {
  if (targetConsistencyError.value) {
    toast.error(targetConsistencyError.value);
    return;
  }
  savingInd.value = true;
  try {
    await api.post(`/progul/${programId}/indicators`, {
      level: indForm.level,
      code: indForm.code,
      name: indForm.name,
      operational_definition: indForm.operational_definition,
      measurement_method: indForm.measurement_method,
      unit: indForm.unit,
      direction: indForm.direction,
      aggregation_method: indForm.aggregation_method,
      targets: [
        { period: 'Q1', target_value: indForm.target_q1 },
        { period: 'Q2', target_value: indForm.target_q2 },
        { period: 'Q3', target_value: indForm.target_q3 },
        { period: 'Q4', target_value: indForm.target_q4 },
        { period: 'ANNUAL', target_value: indForm.target_annual },
      ],
    });
    toast.success('Indikator kinerja & target tahunan (Q1–Q4) berhasil ditambahkan.');
    addOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal menambahkan indikator. Pastikan kode unik dalam Progul ini.');
  } finally {
    savingInd.value = false;
  }
}

async function submitAchievement(): Promise<void> {
  if (!activeIndicator.value) return;
  savingAch.value = true;
  try {
    const payload: Record<string, unknown> = {
      indicator_target_id: achForm.indicator_target_id,
      reported_value: achForm.reported_value,
      notes: achForm.notes || null,
    };
    if (activeIndicator.value.level === 'impact') {
      payload.survey_metadata = {
        survey_name: achForm.survey_name,
        institution: achForm.institution || null,
        sample_size: achForm.sample_size,
        survey_date: achForm.survey_date,
      };
    }

    await api.post(`/indicators/${activeIndicator.value.id}/achievements`, payload);
    toast.success('Capaian indikator berhasil dilaporkan.');
    achOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal menyimpan capaian indikator.');
  } finally {
    savingAch.value = false;
  }
}

async function submitRevision(): Promise<void> {
  if (!activeIndicator.value) return;
  savingRev.value = true;
  try {
    await api.post(`/indicators/${activeIndicator.value.id}/targets/revise`, {
      fiscal_year: fiscalYear,
      period: revForm.period,
      target_value: revForm.target_value,
      revision_reason: revForm.revision_reason,
    });
    toast.success('Revisi baseline target disetujui Bappeda dan versi baru dikunci.');
    revOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal merevisi target. Pastikan Anda memiliki izin Bappeda.');
  } finally {
    savingRev.value = false;
  }
}

async function submitAchievementEvidence(): Promise<void> {
  if (!activeAchievement.value) return;
  uploadingEv.value = true;
  try {
    const fd = new FormData();
    fd.append('evidenceable_type', 'indicator_achievement');
    fd.append('evidenceable_id', activeAchievement.value.id);
    fd.append('category', evForm.category);
    fd.append('title', evForm.title);
    if (evForm.description) fd.append('description', evForm.description);
    if (evForm.external_url) fd.append('external_url', evForm.external_url);
    if (selectedEvFile.value) fd.append('file', selectedEvFile.value);

    await api.post('/evidences', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    toast.success('Bukti capaian indikator berhasil diunggah.');
    evOpen.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal mengunggah bukti capaian.');
  } finally {
    uploadingEv.value = false;
  }
}

defineExpose({ openAddIndicator, openRecordAchievement, openReviseTarget, openUploadAchievementEvidence });
</script>

<template>
  <!-- 1. Add Indicator -->
  <Dialog v-model:open="addOpen">
    <DialogContent class="sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Tambah Indikator Kinerja &amp; Target Tahunan</DialogTitle>
        <DialogDescription>Horizon tahunan {{ fiscalYear }} dipecah ke target triwulanan Q1–Q4 dan Tahunan.</DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitIndicator">
        <FieldGroup>
          <div class="grid grid-cols-2 gap-3">
            <Field>
              <FieldLabel for="ind-lvl">Level Indikator</FieldLabel>
              <Select v-model="indForm.level">
                <SelectTrigger id="ind-lvl"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="output">Output</SelectItem>
                    <SelectItem value="outcome">Outcome</SelectItem>
                    <SelectItem value="impact">Dampak Publik (IKM)</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="ind-code">Kode Indikator</FieldLabel>
              <Input id="ind-code" v-model="indForm.code" placeholder="IND-OUT-02" required />
            </Field>
          </div>
          <Field>
            <FieldLabel for="ind-name">Nama Indikator</FieldLabel>
            <Input id="ind-name" v-model="indForm.name" required />
          </Field>
          <Field>
            <FieldLabel for="ind-def">Definisi Operasional (§2a)</FieldLabel>
            <Textarea id="ind-def" v-model="indForm.operational_definition" rows="2" placeholder="Penjelasan batasan, rumus, atau cakupan indikator..." required />
          </Field>
          <div class="grid grid-cols-3 gap-3">
            <Field>
              <FieldLabel for="ind-unit">Satuan</FieldLabel>
              <Input id="ind-unit" v-model="indForm.unit" placeholder="km / % / skor" required />
            </Field>
            <Field>
              <FieldLabel for="ind-dir">Arah Capaian</FieldLabel>
              <Select v-model="indForm.direction">
                <SelectTrigger id="ind-dir"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="higher_better">Makin Tinggi Baik</SelectItem>
                    <SelectItem value="lower_better">Makin Rendah Baik</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="ind-agg">Agregasi</FieldLabel>
              <Select v-model="indForm.aggregation_method">
                <SelectTrigger id="ind-agg"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="cumulative">Kumulatif</SelectItem>
                    <SelectItem value="average">Rata-rata</SelectItem>
                    <SelectItem value="last">Nilai Akhir</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
          </div>
          <Field>
            <FieldLabel for="ind-meas">Cara Pengukuran / Sumber Verifikasi</FieldLabel>
            <Input id="ind-meas" v-model="indForm.measurement_method" placeholder="Misal: Pengukuran BAST lapangan / Survei IKM eksternal" required />
          </Field>
          <div class="grid grid-cols-5 gap-2">
            <Field><FieldLabel for="tq1">Q1</FieldLabel><Input id="tq1" v-model.number="indForm.target_q1" type="number" step="0.1" /></Field>
            <Field><FieldLabel for="tq2">Q2</FieldLabel><Input id="tq2" v-model.number="indForm.target_q2" type="number" step="0.1" /></Field>
            <Field><FieldLabel for="tq3">Q3</FieldLabel><Input id="tq3" v-model.number="indForm.target_q3" type="number" step="0.1" /></Field>
            <Field><FieldLabel for="tq4">Q4</FieldLabel><Input id="tq4" v-model.number="indForm.target_q4" type="number" step="0.1" /></Field>
            <Field><FieldLabel for="tan">Tahunan</FieldLabel><Input id="tan" v-model.number="indForm.target_annual" type="number" step="0.1" /></Field>
          </div>
          <Alert v-if="targetConsistencyError" variant="destructive">
            <AlertTitle>Target Q1–Q4 Tidak Konsisten</AlertTitle>
            <AlertDescription class="text-xs">{{ targetConsistencyError }}</AlertDescription>
          </Alert>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="savingInd">Simpan Indikator</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <!-- 2. Record Achievement + IKM Survey Metadata -->
  <Dialog v-model:open="achOpen">
    <DialogContent class="sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Input Capaian Indikator</DialogTitle>
        <DialogDescription>{{ activeIndicator?.name }} ({{ activeIndicator?.unit }})</DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitAchievement">
        <FieldGroup>
          <Field>
            <FieldLabel for="ach-tgt">Target Periode</FieldLabel>
            <Select v-model="achForm.indicator_target_id">
              <SelectTrigger id="ach-tgt"><SelectValue placeholder="Pilih Target" /></SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem v-for="t in activeIndicator?.targets ?? []" :key="t.id" :value="t.id">
                    v{{ t.version }} · {{ t.period }} (Target: {{ t.target_value }})
                  </SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>
          <Field>
            <FieldLabel for="ach-val">Nilai Capaian</FieldLabel>
            <Input id="ach-val" v-model.number="achForm.reported_value" type="number" step="0.01" required />
            <FieldDescription>Persentase kinerja dihitung otomatis oleh sistem.</FieldDescription>
          </Field>

          <template v-if="activeIndicator?.level === 'impact'">
            <Field>
              <FieldLabel for="ikm-name">Nama Survei Eksternal (Wajib untuk Dampak)</FieldLabel>
              <Input id="ikm-name" v-model="achForm.survey_name" placeholder="Survei IKM Kota Padang 2026" required />
            </Field>
            <div class="grid grid-cols-3 gap-2">
              <Field>
                <FieldLabel for="ikm-inst">Lembaga</FieldLabel>
                <Input id="ikm-inst" v-model="achForm.institution" placeholder="LPPM Unand" />
              </Field>
              <Field>
                <FieldLabel for="ikm-n">Responden</FieldLabel>
                <Input id="ikm-n" v-model.number="achForm.sample_size" type="number" min="1" />
              </Field>
              <Field>
                <FieldLabel for="ikm-dt">Tanggal Survei</FieldLabel>
                <Input id="ikm-dt" v-model="achForm.survey_date" type="date" />
              </Field>
            </div>
          </template>

          <Field>
            <FieldLabel for="ach-notes">Catatan</FieldLabel>
            <Textarea id="ach-notes" v-model="achForm.notes" rows="2" />
          </Field>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="savingAch">Laporkan Capaian</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <!-- 3. Revise Target (Bappeda) -->
  <Dialog v-model:open="revOpen">
    <DialogContent>
      <DialogHeader>
        <DialogTitle>Revisi Baseline Target (Persetujuan Bappeda)</DialogTitle>
        <DialogDescription>{{ activeIndicator?.name }}</DialogDescription>
      </DialogHeader>
      <Alert>
        <AlertTitle>Jejak Versi Baseline</AlertTitle>
        <AlertDescription class="text-xs">
          Target lama tetap tersimpan. Revisi setelah capaian periode diinput akan otomatis memicu peringatan R-PRG-05.
        </AlertDescription>
      </Alert>
      <form class="flex flex-col gap-4" @submit.prevent="submitRevision">
        <FieldGroup>
          <Field>
            <FieldLabel for="rev-per">Periode</FieldLabel>
            <Select v-model="revForm.period">
              <SelectTrigger id="rev-per"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="Q1">Q1</SelectItem>
                  <SelectItem value="Q2">Q2</SelectItem>
                  <SelectItem value="Q3">Q3</SelectItem>
                  <SelectItem value="Q4">Q4</SelectItem>
                  <SelectItem value="ANNUAL">Tahunan (ANNUAL)</SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>
          <Field>
            <FieldLabel for="rev-val">Target Baru</FieldLabel>
            <Input id="rev-val" v-model.number="revForm.target_value" type="number" step="0.01" required />
          </Field>
          <Field>
            <FieldLabel for="rev-reason">Alasan Revisi (mis. APBD-P)</FieldLabel>
            <Textarea id="rev-reason" v-model="revForm.revision_reason" rows="2" required />
          </Field>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="savingRev">Setujui &amp; Kunci Versi Baru</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <!-- 4. Upload Achievement Evidence (§2a/§2b) -->
  <Dialog v-model:open="evOpen">
    <DialogContent>
      <DialogHeader>
        <DialogTitle>Unggah Bukti Capaian Indikator</DialogTitle>
        <DialogDescription>
          {{ activeIndicator?.name }} — Periode {{ activeAchievement?.period }}
        </DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitAchievementEvidence">
        <FieldGroup>
          <Field>
            <FieldLabel for="aev-cat">Kategori Bukti</FieldLabel>
            <Select v-model="evForm.category">
              <SelectTrigger id="aev-cat"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem value="document">Dokumen / Berita Acara</SelectItem>
                  <SelectItem value="survey_report">Laporan Survei Eksternal / IKM</SelectItem>
                  <SelectItem value="progress">Foto Dokumentasi</SelectItem>
                  <SelectItem value="link">Tautan Eksternal</SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>
          <Field>
            <FieldLabel for="aev-title">Judul Dokumen / Bukti</FieldLabel>
            <Input id="aev-title" v-model="evForm.title" required />
          </Field>
          <Field>
            <FieldLabel for="aev-file">File Lampiran (PDF / Gambar / Dokumen)</FieldLabel>
            <Input id="aev-file" type="file" accept="image/*,.pdf,.doc,.docx,.xlsx" @change="handleEvFileChange" />
          </Field>
          <Field>
            <FieldLabel for="aev-url">Tautan Eksternal (Opsional)</FieldLabel>
            <Input id="aev-url" v-model="evForm.external_url" type="url" placeholder="https://..." />
          </Field>
          <Field>
            <FieldLabel for="aev-desc">Keterangan</FieldLabel>
            <Textarea id="aev-desc" v-model="evForm.description" rows="2" />
          </Field>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="uploadingEv">
            <Spinner v-if="uploadingEv" data-icon="inline-start" />
            <span>Unggah Bukti</span>
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
