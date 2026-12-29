<script setup lang="ts">
import { computed, reactive, shallowRef } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import {
  AlertTriangleIcon,
  CheckCircle2Icon,
  FlameIcon,
  MapPinIcon,
  MessageSquareWarningIcon,
  PlayCircleIcon,
  PlusIcon,
  RotateCcwIcon,
  SearchIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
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
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import { formatDateId } from '@/lib/formatters';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope, PublicIssue } from '@/types/domain';

interface IssueHotspot {
  district: string;
  category: string;
  total: number;
}

interface IssuesResponse {
  success: boolean;
  data: PublicIssue[];
  meta?: {
    hotspots?: IssueHotspot[];
  };
}

const auth = useAuthStore();
const dialogOpen = shallowRef(false);
const saving = shallowRef(false);
const updatingId = shallowRef<string | null>(null);

const filters = reactive({
  search: '',
  source: 'all',
  status: 'all',
  sentiment: 'all',
});

const form = reactive({
  source: 'sp4n_lapor' as 'sp4n_lapor' | 'social_media' | 'opd_channel',
  title: '',
  description: '',
  category: 'auto',
  sentiment: 'auto',
  district: 'Padang Barat',
});

const { data: issuePayload, refetch } = useQuery({
  queryKey: ['issues-list'],
  queryFn: async () => {
    const { data } = await api.get<IssuesResponse>('/issues');
    return data;
  },
});

const issues = computed<PublicIssue[]>(() => issuePayload.value?.data ?? []);
const hotspots = computed<IssueHotspot[]>(() => issuePayload.value?.meta?.hotspots ?? []);

const filteredIssues = computed<PublicIssue[]>(() => {
  const term = filters.search.trim().toLowerCase();
  return issues.value.filter((item) => {
    if (filters.source !== 'all' && item.source !== filters.source) return false;
    if (filters.status !== 'all' && item.status !== filters.status) return false;
    if (filters.sentiment !== 'all' && item.sentiment !== filters.sentiment) return false;
    if (term.length > 0) {
      const hay = `${item.title} ${item.description} ${item.district ?? ''} ${item.category} ${item.agency?.short_name ?? ''}`.toLowerCase();
      if (!hay.includes(term)) return false;
    }
    return true;
  });
});

const stats = computed(() => {
  const list = issues.value;
  return {
    total: list.length,
    sp4n: list.filter((i) => i.source === 'sp4n_lapor').length,
    social: list.filter((i) => i.source === 'social_media').length,
    opd: list.filter((i) => i.source === 'opd_channel').length,
    openOrReopened: list.filter((i) => i.status === 'open' || i.status === 'reopened').length,
    negative: list.filter((i) => i.sentiment === 'negative').length,
  };
});

function sourceLabel(source: PublicIssue['source']): string {
  switch (source) {
    case 'sp4n_lapor':
      return 'SP4N-LAPOR';
    case 'social_media':
      return 'Media Sosial';
    case 'opd_channel':
      return 'Kanal OPD';
  }
}

function sentimentBadgeVariant(sentiment: PublicIssue['sentiment']): 'destructive' | 'secondary' | 'default' {
  if (sentiment === 'negative') return 'destructive';
  if (sentiment === 'positive') return 'default';
  return 'secondary';
}

function isSlaOverdue(issue: PublicIssue): boolean {
  if (!issue.sla_due_at || issue.status === 'resolved') return false;
  return new Date(issue.sla_due_at).getTime() < Date.now();
}

async function createIssue(): Promise<void> {
  saving.value = true;
  try {
    await api.post<ApiEnvelope<PublicIssue>>('/issues', {
      source: form.source,
      title: form.title,
      description: form.description,
      category: form.category === 'auto' ? undefined : form.category,
      sentiment: form.sentiment === 'auto' ? undefined : form.sentiment,
      district: form.district || undefined,
    });
    toast.success('Aduan berhasil dicatat & diklasifikasikan otomatis.');
    dialogOpen.value = false;
    form.title = '';
    form.description = '';
    form.category = 'auto';
    form.sentiment = 'auto';
    await refetch();
  } catch {
    toast.error('Gagal menyimpan aduan.');
  } finally {
    saving.value = false;
  }
}

async function transitionStatus(issue: PublicIssue, status: PublicIssue['status']): Promise<void> {
  updatingId.value = issue.id;
  try {
    await api.patch<ApiEnvelope<PublicIssue>>(`/issues/${issue.id}`, { status });
    toast.success(`Status aduan diperbarui menjadi "${status}".`);
    await refetch();
  } catch {
    toast.error('Gagal memperbarui status aduan atau di luar cakupan OPD.');
  } finally {
    updatingId.value = null;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-col gap-0.5">
        <h1 class="text-xl font-bold tracking-tight">Isu &amp; Pengaduan Masyarakat (3 Kanal)</h1>
        <p class="text-xs text-muted-foreground">
          Integrasi SP4N-LAPOR, Media Sosial Resmi, dan Kanal Pengaduan OPD dengan klasifikasi &amp; deteksi hotspot otomatis
        </p>
      </div>
      <Button v-if="auth.can('issue.manage')" size="sm" @click="dialogOpen = true">
        <PlusIcon data-icon="inline-start" />
        <span>Catat Aduan</span>
      </Button>
    </div>

    <!-- KPI Strip (Compact) -->
    <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
      <Card size="sm" class="py-2.5">
        <CardContent class="flex items-center justify-between">
          <div class="flex flex-col gap-0.5">
            <span class="text-[11px] font-medium text-muted-foreground">Total Aduan Masuk</span>
            <span class="font-mono text-lg font-bold tabular-nums">{{ stats.total }}</span>
            <span class="text-[11px] text-muted-foreground">
              SP4N {{ stats.sp4n }} · Medsos {{ stats.social }} · OPD {{ stats.opd }}
            </span>
          </div>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-muted-foreground">
            <MessageSquareWarningIcon class="size-3.5" />
          </div>
        </CardContent>
      </Card>
      <Card size="sm" class="py-2.5">
        <CardContent class="flex items-center justify-between">
          <div class="flex flex-col gap-0.5">
            <span class="text-[11px] font-medium text-muted-foreground">Belum Selesai (Open / Reopened)</span>
            <span class="font-mono text-lg font-bold text-amber-600 tabular-nums">{{ stats.openOrReopened }}</span>
            <span class="text-[11px] text-muted-foreground">Perlu tindak lanjut OPD</span>
          </div>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-amber-500">
            <AlertTriangleIcon class="size-3.5" />
          </div>
        </CardContent>
      </Card>
      <Card size="sm" class="py-2.5">
        <CardContent class="flex items-center justify-between">
          <div class="flex flex-col gap-0.5">
            <span class="text-[11px] font-medium text-muted-foreground">Sentimen Negatif</span>
            <span class="font-mono text-lg font-bold text-destructive tabular-nums">{{ stats.negative }}</span>
            <span class="text-[11px] text-muted-foreground">Diprioritaskan di Rule Engine</span>
          </div>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-destructive">
            <FlameIcon class="size-3.5" />
          </div>
        </CardContent>
      </Card>
      <Card size="sm" class="py-2.5">
        <CardContent class="flex items-center justify-between">
          <div class="flex flex-col gap-0.5">
            <span class="text-[11px] font-medium text-muted-foreground">Hotspot Kecamatan Aktif</span>
            <span class="font-mono text-lg font-bold tabular-nums">{{ hotspots.length }}</span>
            <span class="text-[11px] text-muted-foreground">Klaster wilayah berulang</span>
          </div>
          <div class="neu-inset-sm flex size-7 items-center justify-center rounded-lg text-primary">
            <MapPinIcon class="size-3.5" />
          </div>
        </CardContent>
      </Card>
    </div>

    <!-- Hotspot Badges + 3-Channel Proportion -->
    <Card v-if="stats.total > 0" size="sm" class="gap-2.5 py-3">
      <CardHeader class="pb-0">
        <CardTitle class="text-sm font-semibold">Distribusi 3 Kanal &amp; Hotspot Kecamatan</CardTitle>
        <CardDescription class="text-xs">Proporsi sumber pengaduan dan klaster wilayah berulang (R-ISU-01 / R-ISU-02)</CardDescription>
      </CardHeader>
      <CardContent class="flex flex-col gap-2">
        <div class="neu-inset-sm flex h-2.5 w-full overflow-hidden rounded-full p-[1px]">
          <div
            class="bg-primary transition-all"
            :style="{ width: `${(stats.sp4n / stats.total) * 100}%` }"
            :title="`SP4N-LAPOR: ${stats.sp4n}`"
          />
          <div
            class="bg-amber-500 transition-all"
            :style="{ width: `${(stats.social / stats.total) * 100}%` }"
            :title="`Media Sosial: ${stats.social}`"
          />
          <div
            class="bg-emerald-600 transition-all"
            :style="{ width: `${(stats.opd / stats.total) * 100}%` }"
            :title="`Kanal OPD: ${stats.opd}`"
          />
        </div>
        <div class="flex flex-wrap gap-3 text-[11px] text-muted-foreground">
          <span>SP4N-LAPOR: <strong>{{ stats.sp4n }}</strong></span>
          <span>Media Sosial: <strong>{{ stats.social }}</strong></span>
          <span>Kanal OPD: <strong>{{ stats.opd }}</strong></span>
        </div>
        <div v-if="hotspots.length > 0" class="flex flex-wrap gap-1.5">
          <Badge
            v-for="spot in hotspots"
            :key="`${spot.district}-${spot.category}`"
            variant="outline"
            class="neu-surface-sm gap-1.5 border-0 px-2 py-0.5 text-[11px]"
          >
            <MapPinIcon class="size-3 text-destructive" />
            <span class="font-semibold">{{ spot.district }}</span>
            <span class="text-muted-foreground">· {{ spot.category }}</span>
            <Badge variant="destructive" class="ml-0.5 px-1.5 py-0 text-[10px]">{{ spot.total }}</Badge>
          </Badge>
        </div>
      </CardContent>
    </Card>

    <!-- Table & Filters -->
    <Card size="sm" class="gap-3 py-3">
      <CardHeader class="gap-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <CardTitle class="text-base">Daftar Pengaduan Lintas Kanal</CardTitle>
            <CardDescription class="text-xs">Menampilkan {{ filteredIssues.length }} dari {{ issues.length }} aduan</CardDescription>
          </div>
        </div>
        <div class="grid gap-2 md:grid-cols-4">
          <div class="relative">
            <SearchIcon class="pointer-events-none absolute top-2.5 left-2.5 h-4 w-4 text-muted-foreground" />
            <Input
              v-model="filters.search"
              placeholder="Cari judul, kecamatan, OPD..."
              class="pl-8"
            />
          </div>
          <Select v-model="filters.source">
            <SelectTrigger>
              <SelectValue placeholder="Semua Kanal" />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="all">Semua Kanal</SelectItem>
                <SelectItem value="sp4n_lapor">SP4N-LAPOR</SelectItem>
                <SelectItem value="social_media">Media Sosial</SelectItem>
                <SelectItem value="opd_channel">Kanal OPD</SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>
          <Select v-model="filters.status">
            <SelectTrigger>
              <SelectValue placeholder="Semua Status" />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="all">Semua Status</SelectItem>
                <SelectItem value="open">Open</SelectItem>
                <SelectItem value="in_progress">In Progress</SelectItem>
                <SelectItem value="resolved">Resolved</SelectItem>
                <SelectItem value="reopened">Reopened</SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>
          <Select v-model="filters.sentiment">
            <SelectTrigger>
              <SelectValue placeholder="Semua Sentimen" />
            </SelectTrigger>
            <SelectContent>
              <SelectGroup>
                <SelectItem value="all">Semua Sentimen</SelectItem>
                <SelectItem value="negative">Negatif</SelectItem>
                <SelectItem value="neutral">Netral</SelectItem>
                <SelectItem value="positive">Positif</SelectItem>
              </SelectGroup>
            </SelectContent>
          </Select>
        </div>
      </CardHeader>
      <CardContent>
        <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
          <Table>
            <TableHeader>
              <TableRow class="border-border/40 hover:bg-transparent">
                <TableHead>Kanal</TableHead>
                <TableHead>Judul &amp; Konteks</TableHead>
                <TableHead>Kecamatan</TableHead>
                <TableHead>OPD / Progul</TableHead>
                <TableHead>Sentimen</TableHead>
                <TableHead>Status</TableHead>
                <TableHead>Tanggal</TableHead>
                <TableHead v-if="auth.can('issue.manage')" class="text-right">Tindak Lanjut</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="issue in filteredIssues" :key="issue.id" class="border-border/30 transition-colors hover:bg-foreground/[0.03]">
                <TableCell>
                  <Badge variant="outline" class="neu-surface-sm border-0 px-1.5 py-0 text-[10px]">{{ sourceLabel(issue.source) }}</Badge>
                </TableCell>
                <TableCell class="whitespace-normal">
                  <div class="flex flex-col gap-0.5">
                    <span class="text-xs font-semibold">{{ issue.title }}</span>
                    <span class="line-clamp-1 text-[11px] text-muted-foreground">{{ issue.description }}</span>
                    <Badge variant="secondary" class="mt-0.5 w-fit px-1.5 py-0 text-[10px]">{{ issue.category }}</Badge>
                  </div>
                </TableCell>
              <TableCell>{{ issue.district ?? '—' }}</TableCell>
              <TableCell>
                <div class="flex flex-col text-xs">
                  <span class="font-medium">{{ issue.agency?.short_name ?? 'Belum dipetakan' }}</span>
                  <span v-if="issue.flagship_program" class="text-muted-foreground">{{ issue.flagship_program.code }}</span>
                </div>
              </TableCell>
              <TableCell>
                <Badge :variant="sentimentBadgeVariant(issue.sentiment)">{{ issue.sentiment }}</Badge>
              </TableCell>
              <TableCell>
                <div class="flex flex-col items-start gap-1">
                  <StatusBadge :status="issue.status" />
                  <Badge v-if="isSlaOverdue(issue)" variant="destructive" class="text-[10px]">
                    Melewati SLA
                  </Badge>
                </div>
              </TableCell>
              <TableCell class="text-xs text-muted-foreground">{{ formatDateId(issue.reported_at) }}</TableCell>
              <TableCell v-if="auth.can('issue.manage')" class="text-right">
                <div class="flex justify-end gap-1">
                  <Button
                    v-if="issue.status === 'open' || issue.status === 'reopened'"
                    size="sm"
                    variant="outline"
                    :disabled="updatingId === issue.id"
                    @click="transitionStatus(issue, 'in_progress')"
                  >
                    <PlayCircleIcon class="h-3.5 w-3.5" />
                    <span>Proses</span>
                  </Button>
                  <Button
                    v-if="issue.status === 'open' || issue.status === 'in_progress' || issue.status === 'reopened'"
                    size="sm"
                    variant="secondary"
                    :disabled="updatingId === issue.id"
                    @click="transitionStatus(issue, 'resolved')"
                  >
                    <CheckCircle2Icon class="h-3.5 w-3.5" />
                    <span>Selesai</span>
                  </Button>
                  <Button
                    v-if="issue.status === 'resolved'"
                    size="sm"
                    variant="ghost"
                    :disabled="updatingId === issue.id"
                    @click="transitionStatus(issue, 'reopened')"
                  >
                    <RotateCcwIcon class="h-3.5 w-3.5" />
                    <span>Buka Ulang</span>
                  </Button>
                </div>
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
        </div>
      </CardContent>
    </Card>

    <Dialog v-model:open="dialogOpen">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Catat Pengaduan Baru</DialogTitle>
          <DialogDescription>
            Kategori, sentimen, OPD pengampu, dan Progul terkait akan diklasifikasikan otomatis oleh sistem bila dibiarkan otomatis.
          </DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-4" @submit.prevent="createIssue">
          <FieldGroup>
            <Field>
              <FieldLabel for="i-source">Kanal</FieldLabel>
              <Select v-model="form.source">
                <SelectTrigger id="i-source">
                  <SelectValue />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem value="sp4n_lapor">SP4N-LAPOR</SelectItem>
                    <SelectItem value="social_media">Media Sosial</SelectItem>
                    <SelectItem value="opd_channel">Kanal OPD</SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="i-title">Judul Aduan</FieldLabel>
              <Input id="i-title" v-model="form.title" required placeholder="Contoh: Genangan banjir drainase tersumbat di Siteba" />
            </Field>
            <Field>
              <FieldLabel for="i-desc">Deskripsi Lengkap</FieldLabel>
              <Textarea id="i-desc" v-model="form.description" rows="3" required />
            </Field>
            <div class="grid grid-cols-2 gap-3">
              <Field>
                <FieldLabel for="i-cat">Kategori (Opsional)</FieldLabel>
                <Select v-model="form.category">
                  <SelectTrigger id="i-cat">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="auto">Otomatis (Rule Classifier)</SelectItem>
                      <SelectItem value="infrastruktur_drainase">Infrastruktur &amp; Drainase</SelectItem>
                      <SelectItem value="transportasi_jalan">Transportasi &amp; Jalan</SelectItem>
                      <SelectItem value="sampah_kebersihan">Sampah &amp; Kebersihan</SelectItem>
                      <SelectItem value="kesehatan">Kesehatan</SelectItem>
                      <SelectItem value="pendidikan">Pendidikan</SelectItem>
                      <SelectItem value="umkm_ekonomi">UMKM &amp; Ekonomi</SelectItem>
                      <SelectItem value="layanan_publik">Layanan Publik</SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
              <Field>
                <FieldLabel for="i-sent">Sentimen (Opsional)</FieldLabel>
                <Select v-model="form.sentiment">
                  <SelectTrigger id="i-sent">
                    <SelectValue />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="auto">Otomatis (Deteksi Kata)</SelectItem>
                      <SelectItem value="negative">Negatif</SelectItem>
                      <SelectItem value="neutral">Netral</SelectItem>
                      <SelectItem value="positive">Positif</SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
            </div>
            <Field>
              <FieldLabel for="i-dist">Kecamatan</FieldLabel>
              <Input id="i-dist" v-model="form.district" />
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="submit" :disabled="saving">Simpan Aduan</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </ExecutiveLayout>
</template>
