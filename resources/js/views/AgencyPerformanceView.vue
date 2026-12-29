<script setup lang="ts">
import { computed, onMounted, reactive, ref, shallowRef } from 'vue';
import { RouterLink } from 'vue-router';
import {
    AlertTriangle,
    Eye,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    ShieldAlert,
    UploadCloud,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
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
    InputGroup,
    InputGroupAddon,
    InputGroupInput,
} from '@/components/ui/input-group';
import { Progress } from '@/components/ui/progress';
import {
    Select,
    SelectContent,
    SelectGroup,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AgencyKpiStrip from '@/features/agency-performance/components/AgencyKpiStrip.vue';
import AgencyRankingChart from '@/features/agency-performance/components/AgencyRankingChart.vue';
import PerformanceDialogs from '@/features/agency-performance/components/PerformanceDialogs.vue';
import PerformanceInspectorSheet from '@/features/agency-performance/components/PerformanceInspectorSheet.vue';
import type {
    AgencyIndicatorItem,
    AgencyPerformancePayload,
    InspectorSelection,
    PublicServiceItem,
    SubActivityItem,
} from '@/features/agency-performance/types';
import { api } from '@/lib/api';

const loading = shallowRef(false);
const activeTab = shallowRef('overview');
const searchQuery = shallowRef('');
const selectedAgencyId = shallowRef('all');
const statusFilter = shallowRef('all');

const payload = ref<AgencyPerformancePayload>({
    summary: {
        total_agencies: 0,
        total_sub_activities: 0,
        total_budget_ceiling: 0,
        total_budget_realized: 0,
        overall_financial_pct: 0,
        avg_physical_pct: 0,
        avg_verified_physical_pct: null,
        avg_planned_pct: 0,
        fin_phys_anomaly_count: 0,
        r_opd_01_count: 0,
        total_ekinerja_indicators: 0,
        avg_ekinerja_pct: null,
        r_opd_03_count: 0,
        total_services: 0,
        sla_compliant_count: 0,
        sla_breached_count: 0,
        avg_satisfaction_score: null,
        verified_samples_count: 0,
        total_sampleable_count: 0,
        open_findings_count: 0,
        avg_confidence_score: null,
    },
    agencies: [],
    agency_scorecards: [],
    sub_activities: [],
    public_services: [],
    agency_indicators: [],
    s_curve: [],
    findings: [],
});

const inspectorSelection = ref<InspectorSelection>(null);
const editingSubActivity = ref<SubActivityItem | null>(null);
const editingPublicService = ref<PublicServiceItem | null>(null);
const editingAgencyIndicator = ref<AgencyIndicatorItem | null>(null);

function formatCompactIdr(amount: number): string {
    if (amount >= 1_000_000_000) {
        return `Rp ${(amount / 1_000_000_000).toFixed(1)} M`;
    }
    if (amount >= 1_000_000) {
        return `Rp ${(amount / 1_000_000).toFixed(0)} Jt`;
    }
    return `Rp ${amount.toLocaleString('id-ID')}`;
}

function verificationBadgeVariant(status: string): 'default' | 'secondary' | 'destructive' | 'outline' {
    if (status === 'verified' || status === 'sesuai') return 'default';
    if (status === 'tidak_sesuai' || status === 'discrepancy') return 'destructive';
    if (status === 'sebagian') return 'secondary';
    return 'outline';
}

function verificationLabel(status: string): string {
    switch (status) {
        case 'verified':
        case 'sesuai':
            return 'Terverifikasi';
        case 'sebagian':
            return 'Sebagian';
        case 'tidak_sesuai':
        case 'discrepancy':
            return 'Tidak Sesuai';
        default:
            return 'Belum Diuji';
    }
}

const filteredSubActivities = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return payload.value.sub_activities.filter((item) => {
        if (selectedAgencyId.value !== 'all' && item.agency_id !== selectedAgencyId.value) {
            return false;
        }
        if (statusFilter.value === 'verified' && item.verification_status === 'unverified') {
            return false;
        }
        if (statusFilter.value === 'anomaly' && !item.is_fin_phys_anomaly) {
            return false;
        }
        if (statusFilter.value === 'unverified' && item.verification_status !== 'unverified') {
            return false;
        }
        if (!q) return true;
        return (
            item.name.toLowerCase().includes(q) ||
            item.code.toLowerCase().includes(q) ||
            (item.agency?.short_name?.toLowerCase().includes(q) ?? false) ||
            (item.activity?.agency_program?.name?.toLowerCase().includes(q) ?? false)
        );
    });
});

const filteredPublicServices = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return payload.value.public_services.filter((item) => {
        if (selectedAgencyId.value !== 'all' && item.agency_id !== selectedAgencyId.value) {
            return false;
        }
        if (statusFilter.value === 'verified' && item.verification_status === 'unverified') {
            return false;
        }
        if (statusFilter.value === 'anomaly' && !item.sla_breached) {
            return false;
        }
        if (statusFilter.value === 'unverified' && item.verification_status !== 'unverified') {
            return false;
        }
        if (!q) return true;
        return (
            item.name.toLowerCase().includes(q) ||
            item.code.toLowerCase().includes(q) ||
            (item.agency?.short_name?.toLowerCase().includes(q) ?? false)
        );
    });
});

const filteredIndicators = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return payload.value.agency_indicators.filter((item) => {
        if (selectedAgencyId.value !== 'all' && item.agency_id !== selectedAgencyId.value) {
            return false;
        }
        if (statusFilter.value === 'anomaly' && !item.is_r_opd_03_anomaly) {
            return false;
        }
        if (!q) return true;
        return (
            item.name.toLowerCase().includes(q) ||
            item.code.toLowerCase().includes(q) ||
            (item.agency?.short_name?.toLowerCase().includes(q) ?? false)
        );
    });
});

async function loadData(): Promise<void> {
    loading.value = true;
    try {
        const res = await api.get<{ data: AgencyPerformancePayload }>('/agency-performance');
        payload.value = res.data.data;

        if (inspectorSelection.value) {
            if (inspectorSelection.value.kind === 'sub_activity') {
                const fresh = payload.value.sub_activities.find(
                    (s) => s.id === inspectorSelection.value?.item.id,
                );
                inspectorSelection.value = fresh ? { kind: 'sub_activity', item: fresh } : null;
            } else {
                const fresh = payload.value.public_services.find(
                    (s) => s.id === inspectorSelection.value?.item.id,
                );
                inspectorSelection.value = fresh ? { kind: 'public_service', item: fresh } : null;
            }
        }
    } finally {
        loading.value = false;
    }
}

function handleSelectAgencyFromChart(agencyId: string): void {
    selectedAgencyId.value = selectedAgencyId.value === agencyId ? 'all' : agencyId;
}

function handleEditFromSheet(selection: NonNullable<InspectorSelection>): void {
    inspectorSelection.value = null;
    if (selection.kind === 'sub_activity') {
        editingSubActivity.value = selection.item;
    } else {
        editingPublicService.value = selection.item;
    }
}

interface SipdNomOption {
    id: string;
    code: string;
    name: string;
}

const createSubOpen = shallowRef(false);
const savingSub = shallowRef(false);
const searchingNom = shallowRef(false);
const nomSearch = shallowRef('');
const nomOptions = ref<SipdNomOption[]>([]);
const selectedNomLabel = shallowRef('');
const createSubForm = reactive({
    agency_id: '',
    sipd_nomenclature_id: '',
    budget_ceiling: 1000000000,
    budget_realized: 0,
    physical_pct: 0,
    planned_pct: 25,
});

async function searchNomenclatures(): Promise<void> {
    searchingNom.value = true;
    try {
        const res = await api.get<{ success: boolean; data: SipdNomOption[] }>('/sipd-nomenclatures', {
            params: { level: 'sub_kegiatan', per_page: 15, search: nomSearch.value || undefined },
        });
        nomOptions.value = res.data.data;
    } finally {
        searchingNom.value = false;
    }
}

function openCreateSubDialog(): void {
    if (!createSubForm.agency_id && payload.value.agencies.length > 0) {
        createSubForm.agency_id = payload.value.agencies[0].id;
    }
    createSubOpen.value = true;
    void searchNomenclatures();
}

function pickNomenclature(nom: SipdNomOption): void {
    createSubForm.sipd_nomenclature_id = nom.id;
    selectedNomLabel.value = `${nom.code} — ${nom.name}`;
}

async function submitCreateSubActivity(): Promise<void> {
    if (!createSubForm.agency_id || !createSubForm.sipd_nomenclature_id) {
        toast.error('Pilih OPD dan Nomenklatur Sub Kegiatan SIPD terlebih dahulu.');
        return;
    }
    savingSub.value = true;
    try {
        await api.post('/agency-performance/sub-activities', createSubForm);
        toast.success('Sub Kegiatan SIPD berhasil ditambahkan.');
        createSubOpen.value = false;
        await loadData();
    } catch {
        toast.error('Gagal menambahkan Sub Kegiatan (periksa hak akses OPD Anda).');
    } finally {
        savingSub.value = false;
    }
}

onMounted(loadData);
</script>

<template>
    <ExecutiveLayout>
        <div class="flex min-w-0 flex-col gap-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex flex-col gap-0.5">
                    <h1 class="text-xl font-bold tracking-tight">Kinerja OPD &amp; Layanan Publik</h1>
                    <p class="text-xs text-muted-foreground">
                        Realisasi Program/Kegiatan/Sub Kegiatan (SIPD), deteksi gap keuangan–fisik (R-OPD-02), e-Kinerja, dan uji petik SLA layanan
                    </p>
                </div>
            </div>

            <AgencyKpiStrip :summary="payload.summary" />

            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex flex-1 flex-wrap items-center gap-2">
                    <div class="w-full sm:w-64">
                        <InputGroup>
                            <InputGroupAddon>
                                <Search class="size-3.5" />
                            </InputGroupAddon>
                            <InputGroupInput
                                v-model="searchQuery"
                                class="h-8 text-xs"
                                placeholder="Cari sub kegiatan, program, atau layanan..."
                            />
                        </InputGroup>
                    </div>

                    <Select v-model="selectedAgencyId">
                        <SelectTrigger class="h-8 w-full text-xs sm:w-48">
                            <SelectValue placeholder="Filter OPD" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectGroup>
                                <SelectItem value="all">Semua OPD</SelectItem>
                                <SelectItem
                                    v-for="agency in payload.agencies"
                                    :key="agency.id"
                                    :value="agency.id"
                                >
                                    {{ agency.short_name }}
                                </SelectItem>
                            </SelectGroup>
                        </SelectContent>
                    </Select>

                    <ToggleGroup
                        v-model="statusFilter"
                        type="single"
                        variant="outline"
                        size="sm"
                    >
                        <ToggleGroupItem value="all">Semua</ToggleGroupItem>
                        <ToggleGroupItem value="verified">Terverifikasi</ToggleGroupItem>
                        <ToggleGroupItem value="anomaly">Anomali / Breach</ToggleGroupItem>
                        <ToggleGroupItem value="unverified">Belum Diuji</ToggleGroupItem>
                    </ToggleGroup>
                </div>

                <div class="flex items-center gap-2">
                    <Button size="sm" @click="openCreateSubDialog">
                        <Plus data-icon="inline-start" />
                        Tambah Sub Kegiatan (SIPD)
                    </Button>
                    <Button as-child variant="outline" size="sm">
                        <RouterLink to="/integrasi">
                            <UploadCloud data-icon="inline-start" />
                            Import SIPD / e-Kinerja
                        </RouterLink>
                    </Button>
                    <Button variant="outline" size="sm" :disabled="loading" @click="loadData">
                        <RefreshCw data-icon="inline-start" :class="loading ? 'animate-spin' : ''" />
                        Muat Ulang
                    </Button>
                </div>
            </div>

            <Tabs v-model="activeTab" class="flex flex-col gap-3">
                <TabsList class="w-fit">
                    <TabsTrigger value="overview">Ranking, Kurva-S &amp; Grafik OPD</TabsTrigger>
                    <TabsTrigger value="sub-activities">
                        Program &amp; Sub Kegiatan ({{ filteredSubActivities.length }})
                    </TabsTrigger>
                    <TabsTrigger value="ekinerja">
                        e-Kinerja / SAKIP ({{ filteredIndicators.length }})
                    </TabsTrigger>
                    <TabsTrigger value="services">
                        Layanan Publik &amp; SLA ({{ filteredPublicServices.length }})
                    </TabsTrigger>
                </TabsList>

                <TabsContent value="overview" class="flex flex-col gap-3">
                    <AgencyRankingChart
                        :scorecards="payload.agency_scorecards"
                        :s-curve="payload.s_curve"
                        :selected-agency-id="selectedAgencyId"
                        @select-agency="handleSelectAgencyFromChart"
                    />

                    <Card v-if="payload.findings.length > 0" size="sm" class="gap-2.5 py-3">
                        <CardHeader>
                            <CardTitle class="flex items-center gap-2 text-sm font-semibold">
                                <ShieldAlert class="size-4 text-destructive" />
                                Temuan Rule Engine Terkait OPD ({{ payload.findings.length }})
                            </CardTitle>
                            <CardDescription class="text-xs">
                                Indikator anomali yang perlu klarifikasi kepala OPD atau uji petik Tim Khusus.
                            </CardDescription>
                        </CardHeader>
                        <CardContent class="grid gap-2 md:grid-cols-2">
                            <div
                                v-for="finding in payload.findings"
                                :key="finding.id"
                                class="neu-inset-sm flex flex-col justify-between gap-1 rounded-xl border-l-3 px-3 py-2 text-xs"
                                :class="
                                    finding.severity === 'critical' || finding.severity === 'high'
                                        ? 'border-l-rose-500'
                                        : 'border-l-amber-500'
                                "
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <Badge variant="outline" class="neu-surface-sm border-0 px-1.5 py-0 font-mono text-[10px]">
                                            {{ finding.rule_definition?.code ?? 'RULE' }}
                                        </Badge>
                                        <span class="font-mono text-[11px] font-medium text-muted-foreground">
                                            {{ finding.agency?.short_name ?? 'Lintas OPD' }}
                                        </span>
                                    </div>
                                    <Badge
                                        :variant="
                                            finding.severity === 'critical' || finding.severity === 'high'
                                                ? 'destructive'
                                                : 'secondary'
                                        "
                                        class="px-1.5 py-0 text-[10px]"
                                    >
                                        {{ finding.severity.toUpperCase() }}
                                    </Badge>
                                </div>
                                <span class="text-xs font-semibold leading-snug text-foreground">{{ finding.title }}</span>
                                <span class="text-[11px] leading-snug text-muted-foreground">
                                    {{ finding.recommendation ?? 'Perlu tindak lanjut OPD' }}
                                </span>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="sub-activities">
                    <Card size="sm" class="gap-2.5 py-3">
                        <CardHeader>
                            <CardTitle class="text-sm font-semibold">Program / Kegiatan / Sub Kegiatan OPD</CardTitle>
                            <CardDescription class="text-xs">
                                Membandingkan Pagu &amp; Serapan Keuangan terhadap Rencana S-Curve, Fisik Klaim OPD, dan Fisik Fakta Tim Khusus.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Sub Kegiatan & Hierarki</TableHead>
                                        <TableHead>OPD</TableHead>
                                        <TableHead class="text-right">Pagu & Serapan</TableHead>
                                        <TableHead class="w-48">Keuangan vs Fisik</TableHead>
                                        <TableHead>Keterkaitan Progul</TableHead>
                                        <TableHead>Verifikasi</TableHead>
                                        <TableHead class="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-if="filteredSubActivities.length === 0">
                                        <TableCell colspan="7" class="py-8 text-center text-muted-foreground">
                                            Tidak ada sub kegiatan yang sesuai dengan filter.
                                        </TableCell>
                                    </TableRow>
                                    <TableRow v-for="sub in filteredSubActivities" :key="sub.id">
                                        <TableCell class="max-w-xs whitespace-normal">
                                            <div class="font-medium">{{ sub.name }}</div>
                                            <div class="text-xs text-muted-foreground">
                                                {{ sub.code }} • {{ sub.activity?.agency_program?.name ?? 'Program OPD' }}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">{{ sub.agency?.short_name }}</Badge>
                                        </TableCell>
                                        <TableCell class="text-right tabular-nums">
                                            <div class="font-medium">{{ formatCompactIdr(sub.budget_realized) }}</div>
                                            <div class="text-xs text-muted-foreground">
                                                dari {{ formatCompactIdr(sub.budget_ceiling) }}
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div class="flex flex-col gap-1.5 text-xs tabular-nums">
                                                <div class="flex items-center justify-between">
                                                    <span class="text-muted-foreground">Keu {{ sub.financial_pct.toFixed(0) }}%</span>
                                                    <span class="font-medium">
                                                        Fisik {{ sub.physical_pct.toFixed(0) }}%
                                                        <template v-if="sub.verified_physical_pct !== null">
                                                            / Fakta {{ sub.verified_physical_pct.toFixed(0) }}%
                                                        </template>
                                                    </span>
                                                </div>
                                                <Progress :model-value="sub.verified_physical_pct ?? sub.physical_pct" class="h-1.5" />
                                                <Badge
                                                    v-if="sub.is_fin_phys_anomaly"
                                                    variant="destructive"
                                                    class="w-fit text-[10px]"
                                                >
                                                    <AlertTriangle class="size-3" />
                                                    Gap +{{ sub.fin_phys_gap.toFixed(1) }}% (R-OPD-02)
                                                </Badge>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <div v-if="sub.linked_action_plans?.length" class="flex flex-col gap-1">
                                                <div class="flex flex-wrap gap-1">
                                                    <Badge
                                                        v-for="ap in sub.linked_action_plans"
                                                        :key="ap.id"
                                                        variant="secondary"
                                                        class="text-[11px]"
                                                    >
                                                        {{ ap.flagship_program?.code ?? 'PROGUL' }}
                                                    </Badge>
                                                </div>
                                                <span class="text-[11px] text-muted-foreground tabular-nums">
                                                    Fakta Progul: {{ sub.linked_progul_verified_pct ?? 0 }}%
                                                </span>
                                            </div>
                                            <div v-else class="flex flex-col gap-1">
                                                <Badge variant="outline" class="w-fit text-[11px]">Kurva-S Non-Progul</Badge>
                                                <Badge v-if="sub.is_curve_lag_anomaly" variant="destructive" class="w-fit text-[10px]">
                                                    Lag -{{ sub.curve_lag_pct.toFixed(1) }}% (R-OPD-01)
                                                </Badge>
                                            </div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge :variant="verificationBadgeVariant(sub.verification_status)">
                                                {{ verificationLabel(sub.verification_status) }}
                                            </Badge>
                                        </TableCell>
                                        <TableCell class="text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="xs"
                                                    @click="inspectorSelection = { kind: 'sub_activity', item: sub }"
                                                >
                                                    <Eye data-icon="inline-start" />
                                                    Detail
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="xs"
                                                    @click="editingSubActivity = sub"
                                                >
                                                    <Pencil data-icon="inline-start" />
                                                    Edit
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="ekinerja">
                    <Card size="sm" class="gap-2.5 py-3">
                        <CardHeader>
                            <CardTitle class="text-sm font-semibold">Indikator e-Kinerja / SAKIP OPD</CardTitle>
                            <CardDescription class="text-xs">
                                Konsolidasi capaian indikator kinerja OPD yang dibandingkan terhadap verifikasi sub kegiatan pendukung (aturan R-OPD-03).
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Indikator e-Kinerja</TableHead>
                                        <TableHead>OPD</TableHead>
                                        <TableHead class="text-right">Target / Realisasi</TableHead>
                                        <TableHead class="text-right">Capaian</TableHead>
                                        <TableHead>Sub Kegiatan Pendukung</TableHead>
                                        <TableHead>Konsistensi R-OPD-03</TableHead>
                                        <TableHead class="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-if="filteredIndicators.length === 0">
                                        <TableCell colspan="7" class="py-8 text-center text-muted-foreground">
                                            Tidak ada indikator e-Kinerja yang sesuai dengan filter.
                                        </TableCell>
                                    </TableRow>
                                    <TableRow v-for="ind in filteredIndicators" :key="ind.id">
                                        <TableCell class="max-w-xs whitespace-normal">
                                            <div class="font-medium">{{ ind.name }}</div>
                                            <div class="text-xs text-muted-foreground">{{ ind.code }} · {{ ind.input_channel }}</div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">{{ ind.agency?.short_name }}</Badge>
                                        </TableCell>
                                        <TableCell class="text-right tabular-nums">
                                            <div>{{ ind.realized_value }} / {{ ind.target_value }} {{ ind.unit }}</div>
                                        </TableCell>
                                        <TableCell class="text-right font-semibold tabular-nums">
                                            {{ ind.achievement_pct.toFixed(1) }}%
                                        </TableCell>
                                        <TableCell class="max-w-xs whitespace-normal text-xs">
                                            <div v-if="ind.sub_activity">
                                                <div class="font-medium">{{ ind.sub_activity.code }}</div>
                                                <div class="text-muted-foreground">
                                                    Status: {{ ind.sub_activity.verification_status }}
                                                </div>
                                            </div>
                                            <span v-else class="text-muted-foreground">—</span>
                                        </TableCell>
                                        <TableCell>
                                            <Badge v-if="ind.is_r_opd_03_anomaly" variant="destructive">
                                                <AlertTriangle class="size-3" />
                                                Anomali R-OPD-03
                                            </Badge>
                                            <Badge v-else variant="secondary">Konsisten</Badge>
                                        </TableCell>
                                        <TableCell class="text-right">
                                            <Button
                                                variant="outline"
                                                size="xs"
                                                @click="editingAgencyIndicator = ind"
                                            >
                                                <Pencil data-icon="inline-start" />
                                                Edit
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>

                <TabsContent value="services">
                    <Card size="sm" class="gap-2.5 py-3">
                        <CardHeader>
                            <CardTitle class="text-sm font-semibold">Layanan Publik &amp; Uji Petik SLA</CardTitle>
                            <CardDescription class="text-xs">
                                Pemantauan waktu layanan terhadap standar SLA, pengaduan masyarakat, skor IKM, dan hasil uji petik Tim Khusus.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div class="neu-inset overflow-x-auto rounded-xl p-1.5">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Layanan Publik</TableHead>
                                        <TableHead>OPD</TableHead>
                                        <TableHead class="text-right">Standar SLA</TableHead>
                                        <TableHead class="text-right">Klaim / Uji Petik</TableHead>
                                        <TableHead class="text-right">Volume & Aduan</TableHead>
                                        <TableHead class="text-right">IKM</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead class="text-right">Aksi</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-if="filteredPublicServices.length === 0">
                                        <TableCell colspan="8" class="py-8 text-center text-muted-foreground">
                                            Tidak ada layanan publik yang sesuai dengan filter.
                                        </TableCell>
                                    </TableRow>
                                    <TableRow v-for="svc in filteredPublicServices" :key="svc.id">
                                        <TableCell class="whitespace-normal">
                                            <div class="font-medium">{{ svc.name }}</div>
                                            <div class="text-xs text-muted-foreground">{{ svc.code }}</div>
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant="outline">{{ svc.agency?.short_name }}</Badge>
                                        </TableCell>
                                        <TableCell class="text-right tabular-nums">
                                            {{ svc.sla_minutes }} mnt
                                        </TableCell>
                                        <TableCell class="text-right tabular-nums">
                                            <div
                                                class="font-semibold"
                                                :class="svc.sla_breached ? 'text-destructive' : 'text-foreground'"
                                            >
                                                {{ svc.avg_completion_minutes }} mnt
                                            </div>
                                            <div v-if="svc.verified_sla_minutes !== null" class="text-xs text-muted-foreground">
                                                Uji Petik: {{ svc.verified_sla_minutes }} mnt
                                            </div>
                                        </TableCell>
                                        <TableCell class="text-right tabular-nums">
                                            <div>{{ svc.monthly_volume.toLocaleString('id-ID') }} / bln</div>
                                            <div class="text-xs text-muted-foreground">
                                                {{ svc.complaint_count }} aduan
                                            </div>
                                        </TableCell>
                                        <TableCell class="text-right tabular-nums">
                                            {{ svc.satisfaction_score !== null ? svc.satisfaction_score.toFixed(1) : '—' }}
                                        </TableCell>
                                        <TableCell>
                                            <Badge v-if="svc.sla_breached" variant="destructive">
                                                Melebihi SLA (+{{ svc.sla_gap_minutes }} mnt)
                                            </Badge>
                                            <Badge v-else :variant="verificationBadgeVariant(svc.verification_status)">
                                                {{ verificationLabel(svc.verification_status) }}
                                            </Badge>
                                        </TableCell>
                                        <TableCell class="text-right">
                                            <div class="flex items-center justify-end gap-1">
                                                <Button
                                                    variant="ghost"
                                                    size="xs"
                                                    @click="inspectorSelection = { kind: 'public_service', item: svc }"
                                                >
                                                    <Eye data-icon="inline-start" />
                                                    Detail
                                                </Button>
                                                <Button
                                                    variant="outline"
                                                    size="xs"
                                                    @click="editingPublicService = svc"
                                                >
                                                    <Pencil data-icon="inline-start" />
                                                    Edit
                                                </Button>
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                            </div>
                        </CardContent>
                    </Card>
                </TabsContent>
            </Tabs>
        </div>

        <PerformanceDialogs
            v-model:sub-activity="editingSubActivity"
            v-model:public-service="editingPublicService"
            v-model:agency-indicator="editingAgencyIndicator"
            @updated="loadData"
        />

        <PerformanceInspectorSheet
            :selection="inspectorSelection"
            @close="inspectorSelection = null"
            @edit="handleEditFromSheet"
            @updated="loadData"
        />

        <Dialog v-model:open="createSubOpen">
            <DialogContent class="max-w-xl">
                <DialogHeader>
                    <DialogTitle>Tambah Sub Kegiatan dari Nomenklatur SIPD</DialogTitle>
                    <DialogDescription>
                        Cari nomenklatur Sub Kegiatan resmi (Kepmendagri 900.1.15.5) untuk membuat hierarki Program → Kegiatan → Sub Kegiatan OPD.
                    </DialogDescription>
                </DialogHeader>
                <form class="flex flex-col gap-4" @submit.prevent="submitCreateSubActivity">
                    <FieldGroup>
                        <Field>
                            <FieldLabel for="sub-agency">OPD Pelaksana</FieldLabel>
                            <Select v-model="createSubForm.agency_id">
                                <SelectTrigger id="sub-agency">
                                    <SelectValue placeholder="Pilih OPD" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectGroup>
                                        <SelectItem v-for="ag in payload.agencies" :key="ag.id" :value="ag.id">
                                            {{ ag.short_name }} — {{ ag.name }}
                                        </SelectItem>
                                    </SelectGroup>
                                </SelectContent>
                            </Select>
                        </Field>
                        <Field>
                            <FieldLabel for="sub-nom-search">Cari Nomenklatur Sub Kegiatan</FieldLabel>
                            <div class="flex gap-2">
                                <Input
                                    id="sub-nom-search"
                                    v-model="nomSearch"
                                    placeholder="Ketik kode atau nama sub kegiatan (mis. drainase, jalan, puskesmas)..."
                                    @keyup.enter.prevent="searchNomenclatures"
                                />
                                <Button type="button" variant="secondary" :disabled="searchingNom" @click="searchNomenclatures">
                                    Cari
                                </Button>
                            </div>
                            <div v-if="selectedNomLabel" class="mt-1 text-xs font-medium text-emerald-600">
                                Terpilih: {{ selectedNomLabel }}
                            </div>
                            <div class="mt-2 max-h-36 overflow-y-auto rounded-md border">
                                <button
                                    v-for="nom in nomOptions"
                                    :key="nom.id"
                                    type="button"
                                    class="flex w-full items-start gap-2 border-b px-3 py-2 text-left text-xs hover:bg-muted/60"
                                    :class="createSubForm.sipd_nomenclature_id === nom.id ? 'bg-muted font-semibold' : ''"
                                    @click="pickNomenclature(nom)"
                                >
                                    <span class="font-mono text-muted-foreground">{{ nom.code }}</span>
                                    <span>{{ nom.name }}</span>
                                </button>
                            </div>
                        </Field>
                        <div class="grid grid-cols-2 gap-3">
                            <Field>
                                <FieldLabel for="sub-ceil">Pagu Anggaran (Rp)</FieldLabel>
                                <Input id="sub-ceil" v-model.number="createSubForm.budget_ceiling" type="number" min="0" required />
                            </Field>
                            <Field>
                                <FieldLabel for="sub-real">Realisasi (Rp)</FieldLabel>
                                <Input id="sub-real" v-model.number="createSubForm.budget_realized" type="number" min="0" />
                            </Field>
                            <Field>
                                <FieldLabel for="sub-phys">Progres Fisik (%)</FieldLabel>
                                <Input id="sub-phys" v-model.number="createSubForm.physical_pct" type="number" min="0" max="100" step="0.1" />
                            </Field>
                            <Field>
                                <FieldLabel for="sub-plan">Target Rencana (%)</FieldLabel>
                                <Input id="sub-plan" v-model.number="createSubForm.planned_pct" type="number" min="0" max="100" step="0.1" />
                            </Field>
                        </div>
                    </FieldGroup>
                    <DialogFooter>
                        <Button type="submit" :disabled="savingSub">Simpan Sub Kegiatan</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </ExecutiveLayout>
</template>
