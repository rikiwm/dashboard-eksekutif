<script setup lang="ts">
import { computed, reactive, shallowRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  ActivityIcon,
  AlertTriangleIcon,
  DatabaseIcon,
  DownloadIcon,
  ExternalLinkIcon,
  KeyRoundIcon,
  Link2Icon,
  PlayIcon,
  PlusIcon,
  Trash2Icon,
  UploadIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { api } from '@/lib/api';
import { formatDateId } from '@/lib/formatters';
import type { ApiEnvelope } from '@/types/domain';

interface SyncRunRow {
  id: string;
  channel: string;
  status: string;
  records_total: number;
  records_ok: number;
  records_quarantined: number;
  started_at: string | null;
  finished_at: string | null;
  triggered_by?: { id: number; name: string } | null;
}

interface DataSourceRow {
  id: string;
  code: string;
  name: string;
  module: string;
  active_channel: 'manual' | 'import' | 'api';
  freshness_sla_hours: number;
  is_active: boolean;
  last_synced_at: string | null;
  sync_runs?: SyncRunRow[];
}

interface QuarantineRow {
  id: string;
  external_ref: string | null;
  raw_payload: Record<string, unknown>;
  validation_errors: string[] | null;
  created_at: string;
  sync_run?: {
    id: string;
    channel: string;
    data_source?: { code: string; name: string } | null;
  } | null;
}

interface CodeMappingRow {
  id: string;
  source_code: string;
  entity_type: string;
  external_code: string;
  internal_id: string;
}

interface AuditLogRow {
  id: number;
  log_name: string | null;
  description: string;
  subject_type: string | null;
  properties: Record<string, unknown> | null;
  created_at: string;
  causer?: { id: number; name: string } | null;
}

const activeTab = shallowRef('sources');
const mappingForm = reactive({
  source_code: 'sipd',
  entity_type: 'agency',
  external_code: '',
  internal_id: '',
});
const savingMapping = shallowRef(false);

const publicApiKey = shallowRef('ewk-padang-public-dev-key-2026');
const publicTestLoading = shallowRef(false);
const publicTestOutput = shallowRef<string>('');

const { data: sources, refetch: refetchSources } = useQuery({
  queryKey: ['ingest-sources'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<DataSourceRow[]>>('/ingest/sources');
    return res.data.data;
  },
});

const { data: quarantined, refetch: refetchQuarantine } = useQuery({
  queryKey: ['ingest-quarantine'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<QuarantineRow[]>>('/ingest/quarantine');
    return res.data.data;
  },
});

const { data: codeMappings, refetch: refetchMappings } = useQuery({
  queryKey: ['ingest-code-mappings'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<CodeMappingRow[]>>('/ingest/code-mappings');
    return res.data.data;
  },
});

const { data: auditLogs, refetch: refetchAudit } = useQuery({
  queryKey: ['ingest-audit-logs'],
  queryFn: async () => {
    const res = await api.get<ApiEnvelope<AuditLogRow[]>>('/audit-logs');
    return res.data.data;
  },
});

const syncRuns = computed(() =>
  (sources.value ?? [])
    .flatMap((src) =>
      (src.sync_runs ?? []).map((run) => ({
        ...run,
        source_name: src.name,
        source_code: src.code,
      })),
    )
    .sort((a, b) => (b.started_at ?? '').localeCompare(a.started_at ?? '')),
);

const stats = computed(() => {
  const list = sources.value ?? [];
  const runs = syncRuns.value;
  return {
    totalSources: list.length,
    activeSources: list.filter((s) => s.is_active).length,
    totalOk: runs.reduce((sum, r) => sum + r.records_ok, 0),
    totalQuarantined: (quarantined.value ?? []).length,
  };
});

async function handleChannelChange(source: DataSourceRow, channel: string): Promise<void> {
  try {
    await api.patch(`/ingest/sources/${source.id}`, { active_channel: channel });
    toast.success(`Kanal sumber ${source.name} diubah menjadi "${channel}".`);
    await Promise.all([refetchSources(), refetchAudit()]);
  } catch {
    toast.error('Gagal mengubah kanal sumber data.');
  }
}

async function handleCsvUpload(source: DataSourceRow, event: Event): Promise<void> {
  const input = event.target as HTMLInputElement;
  const file = input.files?.[0];
  if (!file) return;

  const fd = new FormData();
  fd.append('file', file);
  try {
    const { data } = await api.post<ApiEnvelope<{ records_ok: number; records_quarantined: number }>>(
      `/ingest/sources/${source.id}/import`,
      fd,
      { headers: { 'Content-Type': 'multipart/form-data' } },
    );
    toast.success(`Import ${source.name} selesai: ${data.data.records_ok} valid, ${data.data.records_quarantined} dikarantina.`);
    await Promise.all([refetchSources(), refetchQuarantine(), refetchAudit()]);
  } catch {
    toast.error('Gagal mengimpor file CSV.');
  } finally {
    input.value = '';
  }
}

async function downloadTemplate(source: DataSourceRow): Promise<void> {
  try {
    const res = await api.get<Blob>(`/ingest/sources/${source.id}/template`, { responseType: 'blob' });
    const url = window.URL.createObjectURL(res.data);
    const link = document.createElement('a');
    link.href = url;
    link.download = `template_${source.code}.csv`;
    link.click();
    window.URL.revokeObjectURL(url);
  } catch {
    toast.error('Gagal mengunduh template CSV.');
  }
}

async function addCodeMapping(): Promise<void> {
  if (!mappingForm.external_code.trim() || !mappingForm.internal_id.trim()) return;
  savingMapping.value = true;
  try {
    await api.post('/ingest/code-mappings', mappingForm);
    toast.success('Mapping kode berhasil disimpan.');
    mappingForm.external_code = '';
    mappingForm.internal_id = '';
    await refetchMappings();
  } catch {
    toast.error('Gagal menyimpan mapping kode.');
  } finally {
    savingMapping.value = false;
  }
}

async function removeCodeMapping(id: string): Promise<void> {
  try {
    await api.delete(`/ingest/code-mappings/${id}`);
    toast.success('Mapping kode dihapus.');
    await refetchMappings();
  } catch {
    toast.error('Gagal menghapus mapping kode.');
  }
}

async function testPublicSummary(): Promise<void> {
  publicTestLoading.value = true;
  try {
    const response = await fetch('/api/public/v1/summary?fiscal_year=2026', {
      headers: {
        Accept: 'application/json',
        'X-API-Key': publicApiKey.value,
      },
    });
    const json = (await response.json()) as unknown;
    publicTestOutput.value = JSON.stringify(json, null, 2);
  } catch {
    publicTestOutput.value = 'Gagal menghubungi endpoint /api/public/v1/summary.';
  } finally {
    publicTestLoading.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <div class="flex flex-col gap-0.5">
        <h1 class="text-xl font-bold tracking-tight">Ingest Hibrida, Audit Log &amp; Public API (`padang.go.id`)</h1>
        <p class="text-xs text-muted-foreground">
          Arsitektur source-agnostic: kelola kanal (Manual/Import CSV/API), karantina anomali, mapping kode, jejak audit Spatie, dan uji Public Read-Only API
        </p>
      </div>

      <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-center justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Sumber Terdaftar</span>
              <span class="text-lg font-bold tabular-nums">{{ stats.totalSources }}</span>
              <span class="text-[11px] text-muted-foreground">{{ stats.activeSources }} aktif</span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-muted-foreground">
              <DatabaseIcon class="size-3.5" />
            </div>
          </CardContent>
        </Card>
        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-center justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Baris Valid Tersinkron</span>
              <span class="text-lg font-bold text-emerald-600 tabular-nums">{{ stats.totalOk }}</span>
              <span class="text-[11px] text-muted-foreground">Dari riwayat sinkron terbaru</span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-emerald-600">
              <ActivityIcon class="size-3.5" />
            </div>
          </CardContent>
        </Card>
        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-center justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Antrean Karantina</span>
              <span class="text-lg font-bold text-amber-600 tabular-nums">{{ stats.totalQuarantined }}</span>
              <span class="text-[11px] text-muted-foreground">Gagal validasi skema</span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-amber-500">
              <AlertTriangleIcon class="size-3.5" />
            </div>
          </CardContent>
        </Card>
        <Card size="sm" class="py-2.5">
          <CardContent class="flex items-center justify-between gap-2 px-3">
            <div class="flex flex-col gap-0.5">
              <span class="text-[11px] font-medium text-muted-foreground">Mapping Kode Aktif</span>
              <span class="text-lg font-bold tabular-nums">{{ (codeMappings ?? []).length }}</span>
              <span class="text-[11px] text-muted-foreground">OPD / Sub Kegiatan / Kanal</span>
            </div>
            <div class="neu-inset flex size-7 shrink-0 items-center justify-center rounded-lg text-primary">
              <Link2Icon class="size-3.5" />
            </div>
          </CardContent>
        </Card>
      </div>

      <Tabs v-model="activeTab" class="flex flex-col gap-3">
        <TabsList class="w-fit flex-wrap">
          <TabsTrigger value="sources">Sumber Data &amp; Template CSV</TabsTrigger>
          <TabsTrigger value="quarantine">Riwayat Sync &amp; Karantina ({{ stats.totalQuarantined }})</TabsTrigger>
          <TabsTrigger value="mappings">Mapping Kode ({{ (codeMappings ?? []).length }})</TabsTrigger>
          <TabsTrigger value="public_audit">Audit Log &amp; Public API M10</TabsTrigger>
        </TabsList>

        <TabsContent value="sources">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Registri Sumber Data Hibrida (Staging JSON → Validasi → Karantina → Domain)</CardTitle>
              <CardDescription class="text-xs">Ubah kanal aktif (Manual / Import / API), unduh template CSV standar, atau unggah file CSV</CardDescription>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Sumber Data</TableHead>
                      <TableHead>Modul</TableHead>
                      <TableHead>Kanal Aktif</TableHead>
                      <TableHead>SLA Kesegaran</TableHead>
                      <TableHead>Sinkron Terakhir</TableHead>
                      <TableHead class="text-right">Template &amp; Import CSV</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-for="src in sources ?? []" :key="src.id">
                      <TableCell>
                        <div class="flex flex-col">
                          <span class="font-medium">{{ src.name }}</span>
                          <span class="font-mono text-[11px] text-muted-foreground">{{ src.code }}</span>
                        </div>
                      </TableCell>
                      <TableCell><Badge variant="outline">{{ src.module }}</Badge></TableCell>
                      <TableCell>
                        <Select :model-value="src.active_channel" @update:model-value="(val) => handleChannelChange(src, String(val))">
                          <SelectTrigger class="h-7 w-28 text-xs">
                            <SelectValue />
                          </SelectTrigger>
                          <SelectContent>
                            <SelectGroup>
                              <SelectItem value="manual">manual</SelectItem>
                              <SelectItem value="import">import</SelectItem>
                              <SelectItem value="api">api</SelectItem>
                            </SelectGroup>
                          </SelectContent>
                        </Select>
                      </TableCell>
                      <TableCell class="text-xs">{{ src.freshness_sla_hours }} jam</TableCell>
                      <TableCell class="text-xs">{{ formatDateId(src.last_synced_at) }}</TableCell>
                      <TableCell class="text-right">
                        <div class="flex justify-end gap-1.5">
                          <Button size="xs" variant="ghost" @click="downloadTemplate(src)">
                            <DownloadIcon data-icon="inline-start" />
                            <span>Template</span>
                          </Button>
                          <label class="inline-flex cursor-pointer">
                            <input
                              type="file"
                              accept=".csv,text/csv"
                              class="sr-only"
                              @change="(e) => handleCsvUpload(src, e)"
                            />
                            <Button as="span" size="xs" variant="outline">
                              <UploadIcon data-icon="inline-start" />
                              <span>Upload CSV</span>
                            </Button>
                          </label>
                        </div>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="quarantine" class="flex flex-col gap-3">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Riwayat Eksekusi Sinkronisasi Terbaru</CardTitle>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Sumber</TableHead>
                      <TableHead>Kanal</TableHead>
                      <TableHead>Status</TableHead>
                      <TableHead class="text-right">Total</TableHead>
                      <TableHead class="text-right">Valid</TableHead>
                      <TableHead class="text-right">Karantina</TableHead>
                      <TableHead>Waktu</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-for="run in syncRuns" :key="run.id">
                      <TableCell class="font-medium">{{ run.source_name }}</TableCell>
                      <TableCell><Badge variant="outline">{{ run.channel }}</Badge></TableCell>
                      <TableCell><StatusBadge :status="run.status" /></TableCell>
                      <TableCell class="text-right">{{ run.records_total }}</TableCell>
                      <TableCell class="text-right text-emerald-600">{{ run.records_ok }}</TableCell>
                      <TableCell class="text-right text-amber-600">{{ run.records_quarantined }}</TableCell>
                      <TableCell class="text-xs text-muted-foreground">{{ formatDateId(run.started_at) }}</TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Data Karantina (Staging Records Gagal Validasi)</CardTitle>
              <CardDescription class="text-xs">Baris yang ditolak saat ingest agar tidak mencemari data domain utama</CardDescription>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Sumber</TableHead>
                      <TableHead>Ref Eksternal</TableHead>
                      <TableHead>Alasan Karantina</TableHead>
                      <TableHead>Payload Mentah</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-for="q in quarantined ?? []" :key="q.id">
                      <TableCell class="text-xs font-medium">{{ q.sync_run?.data_source?.name ?? '—' }}</TableCell>
                      <TableCell class="font-mono text-xs">{{ q.external_ref ?? '—' }}</TableCell>
                      <TableCell class="whitespace-normal text-xs text-destructive">
                        {{ (q.validation_errors ?? []).join('; ') }}
                      </TableCell>
                      <TableCell class="max-w-xs truncate font-mono text-[11px] text-muted-foreground">
                        {{ JSON.stringify(q.raw_payload) }}
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="mappings" class="flex flex-col gap-3">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Tambah / Perbarui Mapping Kode Lintas Sistem</CardTitle>
              <CardDescription class="text-xs">Menjembatani kode OPD atau nomenklatur eksternal SIPD/SP4N ke kode internal E-Wali Kota</CardDescription>
            </CardHeader>
            <CardContent>
              <form class="grid gap-2.5 md:grid-cols-5" @submit.prevent="addCodeMapping">
                <Field>
                  <FieldLabel>Sumber</FieldLabel>
                  <Input v-model="mappingForm.source_code" class="h-8 text-xs" placeholder="sipd / sp4n_lapor" required />
                </Field>
                <Field>
                  <FieldLabel>Tipe Entitas</FieldLabel>
                  <Input v-model="mappingForm.entity_type" class="h-8 text-xs" placeholder="agency / sub_activity" required />
                </Field>
                <Field>
                  <FieldLabel>Kode Eksternal</FieldLabel>
                  <Input v-model="mappingForm.external_code" class="h-8 text-xs" placeholder="Dinas PU Kota" required />
                </Field>
                <Field>
                  <FieldLabel>UUID Internal</FieldLabel>
                  <Input v-model="mappingForm.internal_id" class="h-8 text-xs" placeholder="UUID agency / sub_activity" required />
                </Field>
                <div class="flex items-end">
                  <Button type="submit" size="sm" class="w-full" :disabled="savingMapping">
                    <PlusIcon data-icon="inline-start" />
                    <span>Simpan</span>
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>

          <Card size="sm" class="py-3">
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Sumber</TableHead>
                      <TableHead>Entitas</TableHead>
                      <TableHead>Kode Eksternal</TableHead>
                      <TableHead>Internal ID / Kode</TableHead>
                      <TableHead class="text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-for="m in codeMappings ?? []" :key="m.id">
                      <TableCell><Badge variant="outline">{{ m.source_code }}</Badge></TableCell>
                      <TableCell class="text-xs">{{ m.entity_type }}</TableCell>
                      <TableCell class="font-mono text-xs">{{ m.external_code }}</TableCell>
                      <TableCell class="font-mono text-xs font-semibold">{{ m.internal_id }}</TableCell>
                      <TableCell class="text-right">
                        <Button size="xs" variant="ghost" @click="removeCodeMapping(m.id)">
                          <Trash2Icon class="size-3.5 text-destructive" />
                        </Button>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>

        <TabsContent value="public_audit" class="flex flex-col gap-3">
          <Alert>
            <ExternalLinkIcon />
            <AlertTitle class="text-sm">Endpoint Public Read-Only API untuk portal padang.go.id (M10)</AlertTitle>
            <AlertDescription class="flex flex-col gap-1 text-xs">
              <span><code>GET /api/public/v1/summary?fiscal_year=2026</code> · <code>GET /api/public/v1/progul</code> · <code>GET /api/public/v1/progul/{code}</code></span>
              <span>Dilindungi header <code>X-API-Key</code> + rate limit 60 req/menit. Hanya mengekspor Progul berstatus terverifikasi &amp; dipublikasikan tanpa data internal/pelapor.</span>
            </AlertDescription>
          </Alert>

          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Uji Live Public API (`/api/public/v1/summary`)</CardTitle>
              <CardDescription class="text-xs">Simulasikan pemanggilan portal publik padang.go.id dengan header X-API-Key</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-2.5">
              <FieldGroup>
                <div class="flex flex-wrap items-end gap-2.5">
                  <Field class="min-w-60 flex-1">
                    <FieldLabel for="pub-key">X-API-Key</FieldLabel>
                    <div class="relative">
                      <KeyRoundIcon class="pointer-events-none absolute top-2 left-2.5 size-3.5 text-muted-foreground" />
                      <Input id="pub-key" v-model="publicApiKey" class="h-8 pl-8 font-mono text-xs" />
                    </div>
                  </Field>
                  <Button size="sm" :disabled="publicTestLoading" @click="testPublicSummary">
                    <PlayIcon data-icon="inline-start" />
                    <span>{{ publicTestLoading ? 'Menguji...' : 'Uji Endpoint Publik' }}</span>
                  </Button>
                </div>
              </FieldGroup>
              <pre
                v-if="publicTestOutput"
                class="neu-inset max-h-60 overflow-auto rounded-lg p-3 font-mono text-xs"
              >{{ publicTestOutput }}</pre>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="text-sm font-semibold">Audit Log Aktivitas Sistem (Spatie ActivityLog)</CardTitle>
              <CardDescription class="text-xs">100 aktivitas perubahan data dan konfigurasi terbaru</CardDescription>
            </CardHeader>
            <CardContent>
              <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                <Table>
                  <TableHeader>
                    <TableRow>
                      <TableHead>Domain</TableHead>
                      <TableHead>Aktor</TableHead>
                      <TableHead>Aktivitas</TableHead>
                      <TableHead>Waktu</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    <TableRow v-for="log in auditLogs ?? []" :key="log.id">
                      <TableCell><Badge variant="outline">{{ log.log_name ?? 'default' }}</Badge></TableCell>
                      <TableCell class="text-xs font-medium">{{ log.causer?.name ?? 'System' }}</TableCell>
                      <TableCell class="whitespace-normal text-xs">{{ log.description }}</TableCell>
                      <TableCell class="text-xs text-muted-foreground">{{ formatDateId(log.created_at) }}</TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
              </div>
            </CardContent>
          </Card>
        </TabsContent>
      </Tabs>
    </div>
  </ExecutiveLayout>
</template>
