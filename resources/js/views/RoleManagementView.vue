<script setup lang="ts">
import { computed, reactive, ref, shallowRef, watch } from 'vue';
import { useQuery, useQueryClient } from '@tanstack/vue-query';
import {
  CheckCircle2Icon,
  KeyRoundIcon,
  LockIcon,
  PlusIcon,
  RotateCcwIcon,
  SaveIcon,
  SearchIcon,
  ShieldAlertIcon,
  ShieldCheckIcon,
  Trash2Icon,
  UserCogIcon,
  UserPlusIcon,
  UsersIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Empty, EmptyDescription, EmptyHeader, EmptyMedia, EmptyTitle } from '@/components/ui/empty';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { InputGroup, InputGroupAddon, InputGroupInput } from '@/components/ui/input-group';
import { Progress } from '@/components/ui/progress';
import { ScrollArea } from '@/components/ui/scroll-area';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Skeleton } from '@/components/ui/skeleton';
import { Switch } from '@/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { api } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope } from '@/types/domain';

interface RoleRecord {
  id: number;
  name: string;
  permissions: string[];
  users_count: number;
  is_system: boolean;
  is_full_access: boolean;
}

interface PermissionGroup {
  group: string;
  label: string;
  permissions: string[];
}

interface UserRecord {
  id: number;
  name: string;
  email: string;
  agency_id: string | null;
  agency: { id: string; short_name: string; name: string } | null;
  roles: string[];
}

interface AgencyOption {
  id: string;
  short_name: string;
  name: string;
}

interface RbacPayload {
  roles: RoleRecord[];
  permission_groups: PermissionGroup[];
  all_permissions: string[];
  users: UserRecord[];
  agencies: AgencyOption[];
}

const NO_AGENCY_VALUE = '__none__';
const ALL_FILTER = '__all__';

const ROLE_META: Record<string, { title: string; summary: string }> = {
  developer: {
    title: 'Developer (Full Access)',
    summary: 'Superadmin sistem dengan bypass otomatis Gate::before & akses lintas seluruh OPD.',
  },
  wali_kota: {
    title: 'Wali Kota Padang',
    summary: 'Pimpinan daerah: pemantauan eksekutif, aktivasi Progul, uji petik dinamis, & arahan temuan.',
  },
  sekda: {
    title: 'Sekretaris Daerah',
    summary: 'Koordinator eksekutif lintas OPD, aktivasi Progul, & tindak lanjut temuan.',
  },
  admin_bappeda: {
    title: 'Admin Bappeda',
    summary: 'Pengampu perencanaan Progul, persetujuan revisi baseline target, kalibrasi rule, & ingest.',
  },
  tim_khusus: {
    title: 'Tim Khusus Verifikasi',
    summary: 'Desk review dokumen/foto eviden, generator sampling triwulanan, & uji petik lapangan.',
  },
  kepala_opd: {
    title: 'Kepala OPD',
    summary: 'Persetujuan capaian indikator tingkat OPD & klarifikasi temuan lingkup OPD.',
  },
  operator_opd: {
    title: 'Operator OPD',
    summary: 'Input Renaksi, tagging Sub Kegiatan SIPD, progres berkala, capaian indikator, & unggah bukti.',
  },
  admin_diskominfo: {
    title: 'Admin Diskominfo',
    summary: 'Administrator teknis integrasi data, API publik, manajemen pengguna, & role sistem.',
  },
};

const auth = useAuthStore();
const queryClient = useQueryClient();

const activeTab = shallowRef('roles');
const saving = shallowRef(false);

// Role workspace state
const selectedRoleId = shallowRef<number | null>(null);
const roleSearch = shallowRef('');
const permissionSearch = shallowRef('');
const onlyActivePermissions = shallowRef(false);
const draftPermissions = ref<string[]>([]);

// User workspace filters
const userSearch = shallowRef('');
const userRoleFilter = shallowRef(ALL_FILTER);
const userScopeFilter = shallowRef(ALL_FILTER);

// Delete role confirmation
const deleteTargetRole = ref<RoleRecord | null>(null);

const { data: rbac, isLoading } = useQuery({
  queryKey: ['rbac-roles'],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<RbacPayload>>('/roles');
    return data.data;
  },
});

const filteredRoles = computed(() => {
  const list = rbac.value?.roles ?? [];
  const q = roleSearch.value.trim().toLowerCase();
  if (!q) return list;
  return list.filter((r) => {
    const meta = ROLE_META[r.name];
    return (
      r.name.toLowerCase().includes(q)
      || (meta?.title.toLowerCase().includes(q) ?? false)
      || (meta?.summary.toLowerCase().includes(q) ?? false)
    );
  });
});

const selectedRole = computed<RoleRecord | null>(() => {
  const list = rbac.value?.roles ?? [];
  if (list.length === 0) return null;
  return list.find((r) => r.id === selectedRoleId.value) ?? list[0] ?? null;
});

watch(
  selectedRole,
  (role) => {
    if (!role) {
      draftPermissions.value = [];
      return;
    }
    if (selectedRoleId.value !== role.id) {
      selectedRoleId.value = role.id;
    }
    draftPermissions.value = role.is_full_access
      ? [...(rbac.value?.all_permissions ?? [])]
      : [...role.permissions];
  },
  { immediate: true },
);

function selectRole(role: RoleRecord): void {
  selectedRoleId.value = role.id;
  draftPermissions.value = role.is_full_access
    ? [...(rbac.value?.all_permissions ?? [])]
    : [...role.permissions];
}

const isDirty = computed(() => {
  const role = selectedRole.value;
  if (!role || role.is_full_access) return false;
  const orig = [...role.permissions].sort();
  const curr = [...draftPermissions.value].sort();
  if (orig.length !== curr.length) return true;
  return orig.some((val, idx) => val !== curr[idx]);
});

const filteredPermissionGroups = computed(() => {
  const groups = rbac.value?.permission_groups ?? [];
  const q = permissionSearch.value.trim().toLowerCase();
  const activeOnly = onlyActivePermissions.value;

  return groups
    .map((group) => {
      const perms = group.permissions.filter((perm) => {
        const matchesQuery = !q || perm.toLowerCase().includes(q) || group.label.toLowerCase().includes(q);
        const matchesActive = !activeOnly || draftPermissions.value.includes(perm);
        return matchesQuery && matchesActive;
      });
      return {
        ...group,
        filteredPermissions: perms,
        activeCount: group.permissions.filter((p) => draftPermissions.value.includes(p)).length,
      };
    })
    .filter((group) => group.filteredPermissions.length > 0);
});

const filteredUsers = computed(() => {
  const list = rbac.value?.users ?? [];
  const q = userSearch.value.trim().toLowerCase();
  return list.filter((u) => {
    const matchesSearch =
      !q
      || u.name.toLowerCase().includes(q)
      || u.email.toLowerCase().includes(q)
      || (u.agency?.short_name.toLowerCase().includes(q) ?? false)
      || (u.agency?.name.toLowerCase().includes(q) ?? false);
    const matchesRole = userRoleFilter.value === ALL_FILTER || u.roles.includes(userRoleFilter.value);
    const matchesScope =
      userScopeFilter.value === ALL_FILTER
      || (userScopeFilter.value === 'central' && u.agency_id === null)
      || (userScopeFilter.value === 'opd' && u.agency_id !== null);
    return matchesSearch && matchesRole && matchesScope;
  });
});

const centralUsersCount = computed(() => (rbac.value?.users ?? []).filter((u) => u.agency_id === null).length);

function getRoleDisplayName(roleName: string): string {
  return ROLE_META[roleName]?.title ?? roleName.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}

function getRoleSummary(role: RoleRecord): string {
  return ROLE_META[role.name]?.summary ?? 'Role kustom dengan matriks izin yang disesuaikan per modul.';
}

function getPermissionActionLabel(permission: string): string {
  const [, action] = permission.split('.');
  const labels: Record<string, string> = {
    view: 'Lihat data & halaman modul',
    create: 'Buat entri baru',
    update: 'Ubah / perbarui data',
    activate: 'Aktivasi Program Unggulan',
    manage: 'Kelola & konfigurasi penuh',
    approve_revision: 'Setujui revisi baseline target',
    submit: 'Ajukan capaian indikator',
    approve_opd: 'Setujui capaian tingkat OPD',
    upload: 'Unggah dokumentasi / eviden',
    review: 'Desk review validitas eviden',
    sample: 'Generate sampel triwulanan',
    conduct: 'Catat hasil kunjungan lapangan',
    request_dynamic: 'Minta uji petik lapangan dinamis',
    configure: 'Ubah parameter & bobot aturan',
    clarify: 'Kirim klarifikasi temuan',
    direct: 'Beri arahan / eskalasi temuan',
  };
  return labels[action ?? ''] ?? permission;
}

function getInitials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join('')
    .toUpperCase();
}

function setPermissionChecked(perm: string, checked: boolean): void {
  if (selectedRole.value?.is_full_access) return;
  if (checked) {
    if (!draftPermissions.value.includes(perm)) {
      draftPermissions.value.push(perm);
    }
  } else {
    draftPermissions.value = draftPermissions.value.filter((p) => p !== perm);
  }
}

function setGroupChecked(perms: string[], checked: boolean): void {
  if (selectedRole.value?.is_full_access) return;
  if (checked) {
    draftPermissions.value = Array.from(new Set([...draftPermissions.value, ...perms]));
  } else {
    draftPermissions.value = draftPermissions.value.filter((p) => !perms.includes(p));
  }
}

function selectAllPermissions(): void {
  if (selectedRole.value?.is_full_access) return;
  draftPermissions.value = [...(rbac.value?.all_permissions ?? [])];
}

function clearAllPermissions(): void {
  if (selectedRole.value?.is_full_access) return;
  draftPermissions.value = [];
}

function resetDraftPermissions(): void {
  if (!selectedRole.value) return;
  draftPermissions.value = [...selectedRole.value.permissions];
}

async function saveSelectedRolePermissions(): Promise<void> {
  const role = selectedRole.value;
  if (!role || role.is_full_access) return;

  saving.value = true;
  try {
    await api.patch(`/roles/${role.id}`, {
      permissions: draftPermissions.value,
    });
    toast.success(`Matriks izin untuk "${getRoleDisplayName(role.name)}" berhasil disimpan.`);
    await queryClient.invalidateQueries({ queryKey: ['rbac-roles'] });
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { error?: { message?: string }; message?: string } } })?.response?.data?.error
        ?.message
      ?? (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      ?? 'Gagal menyimpan perubahan izin.';
    toast.error(msg);
  } finally {
    saving.value = false;
  }
}

async function confirmDeleteRole(): Promise<void> {
  const role = deleteTargetRole.value;
  if (!role) return;

  saving.value = true;
  try {
    await api.delete(`/roles/${role.id}`);
    toast.success(`Role "${role.name}" berhasil dihapus.`);
    if (selectedRoleId.value === role.id) {
      selectedRoleId.value = null;
    }
    deleteTargetRole.value = null;
    await queryClient.invalidateQueries({ queryKey: ['rbac-roles'] });
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { error?: { message?: string } } } })?.response?.data?.error?.message
      ?? 'Gagal menghapus role.';
    toast.error(msg);
  } finally {
    saving.value = false;
  }
}

// Create Role Dialog
const createRoleOpen = ref(false);
const createRoleForm = reactive<{
  name: string;
  templateRoleName: string;
  permissions: string[];
}>({
  name: '',
  templateRoleName: '__minimal__',
  permissions: ['dashboard.view'],
});

function openCreateRole(): void {
  createRoleForm.name = '';
  createRoleForm.templateRoleName = '__minimal__';
  createRoleForm.permissions = ['dashboard.view'];
  createRoleOpen.value = true;
}

function applyRoleTemplate(val: unknown): void {
  if (typeof val !== 'string') return;
  createRoleForm.templateRoleName = val;
  if (val === '__minimal__') {
    createRoleForm.permissions = ['dashboard.view'];
    return;
  }
  const source = rbac.value?.roles.find((r) => r.name === val);
  if (source) {
    createRoleForm.permissions = source.is_full_access
      ? [...(rbac.value?.all_permissions ?? [])]
      : [...source.permissions];
  }
}

function toggleCreateRolePermission(perm: string, checked: boolean): void {
  if (checked) {
    if (!createRoleForm.permissions.includes(perm)) {
      createRoleForm.permissions.push(perm);
    }
  } else {
    createRoleForm.permissions = createRoleForm.permissions.filter((p) => p !== perm);
  }
}

async function submitCreateRole(): Promise<void> {
  saving.value = true;
  try {
    const normalizedName = createRoleForm.name.trim().toLowerCase().replace(/\s+/g, '_');
    const { data } = await api.post<ApiEnvelope<RoleRecord>>('/roles', {
      name: normalizedName,
      permissions: createRoleForm.permissions,
    });
    toast.success(`Role baru "${data.data.name}" berhasil dibuat.`);
    createRoleOpen.value = false;
    selectedRoleId.value = data.data.id;
    await queryClient.invalidateQueries({ queryKey: ['rbac-roles'] });
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      ?? 'Gagal membuat role baru (gunakan huruf kecil, angka, dan underscore).';
    toast.error(msg);
  } finally {
    saving.value = false;
  }
}

// Create User Dialog
const createUserOpen = ref(false);
const createUserForm = reactive<{
  name: string;
  email: string;
  password: string;
  agency_id: string;
  roles: string[];
}>({
  name: '',
  email: '',
  password: 'password',
  agency_id: NO_AGENCY_VALUE,
  roles: ['operator_opd'],
});

function openCreateUser(): void {
  createUserForm.name = '';
  createUserForm.email = '';
  createUserForm.password = 'password';
  createUserForm.agency_id = NO_AGENCY_VALUE;
  createUserForm.roles = ['operator_opd'];
  createUserOpen.value = true;
}

function setCreateUserRole(roleName: string, checked: boolean): void {
  if (checked) {
    if (!createUserForm.roles.includes(roleName)) {
      createUserForm.roles.push(roleName);
    }
  } else if (createUserForm.roles.length > 1) {
    createUserForm.roles = createUserForm.roles.filter((r) => r !== roleName);
  }
}

async function submitCreateUser(): Promise<void> {
  saving.value = true;
  try {
    await api.post('/users', {
      name: createUserForm.name,
      email: createUserForm.email,
      password: createUserForm.password,
      agency_id: createUserForm.agency_id === NO_AGENCY_VALUE ? null : createUserForm.agency_id,
      roles: createUserForm.roles,
    });
    toast.success(`Pengguna "${createUserForm.name}" berhasil ditambahkan.`);
    createUserOpen.value = false;
    await queryClient.invalidateQueries({ queryKey: ['rbac-roles'] });
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      ?? 'Gagal menambahkan pengguna.';
    toast.error(msg);
  } finally {
    saving.value = false;
  }
}

// Edit User Dialog
const editUserOpen = ref(false);
const editingUser = ref<UserRecord | null>(null);
const editUserForm = reactive<{ agency_id: string; roles: string[] }>({
  agency_id: NO_AGENCY_VALUE,
  roles: [],
});

function openEditUser(user: UserRecord): void {
  editingUser.value = user;
  editUserForm.agency_id = user.agency_id ?? NO_AGENCY_VALUE;
  editUserForm.roles = [...user.roles];
  editUserOpen.value = true;
}

function setEditUserRole(roleName: string, checked: boolean): void {
  if (checked) {
    if (!editUserForm.roles.includes(roleName)) {
      editUserForm.roles.push(roleName);
    }
  } else if (editUserForm.roles.length > 1) {
    editUserForm.roles = editUserForm.roles.filter((r) => r !== roleName);
  }
}

async function saveUserRole(): Promise<void> {
  if (!editingUser.value) return;
  saving.value = true;
  try {
    await api.patch(`/users/${editingUser.value.id}/role`, {
      agency_id: editUserForm.agency_id === NO_AGENCY_VALUE ? null : editUserForm.agency_id,
      roles: editUserForm.roles,
    });
    toast.success(`Role & OPD untuk "${editingUser.value.name}" diperbarui.`);
    editUserOpen.value = false;
    await queryClient.invalidateQueries({ queryKey: ['rbac-roles'] });
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      ?? 'Gagal memperbarui role pengguna.';
    toast.error(msg);
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <!-- Page Header -->
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-col gap-0.5">
          <h1 class="text-xl font-bold tracking-tight">Manajemen Role &amp; Akses (RBAC)</h1>
          <p class="text-xs text-muted-foreground">
            Atur matriks izin per modul untuk setiap role, buat role kustom, dan kelola penugasan OPD pengguna.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <Button size="sm" variant="outline" @click="openCreateUser">
            <UserPlusIcon data-icon="inline-start" />
            <span>Tambah Pengguna</span>
          </Button>
          <Button size="sm" @click="openCreateRole">
            <PlusIcon data-icon="inline-start" />
            <span>Tambah Role</span>
          </Button>
        </div>
      </div>

      <!-- Loading Skeleton -->
      <div v-if="isLoading" class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
        <Skeleton v-for="i in 4" :key="i" class="h-24 w-full rounded-xl" />
      </div>

      <template v-else-if="rbac">
        <!-- KPI Summary Cards -->
        <div class="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
          <Card size="sm" class="gap-1.5 py-2.5">
            <CardHeader class="flex flex-row items-center justify-between pb-1">
              <CardTitle class="text-xs font-medium text-muted-foreground">Total Role Aktif</CardTitle>
              <div class="neu-inset flex size-7 items-center justify-center rounded-lg text-primary">
                <KeyRoundIcon class="size-3.5" />
              </div>
            </CardHeader>
            <CardContent>
              <div class="text-lg font-bold tabular-nums">{{ rbac.roles.length }}</div>
              <p class="mt-0.5 text-[11px] text-muted-foreground">
                {{ rbac.roles.filter((r) => r.is_system).length }} sistem ·
                {{ rbac.roles.filter((r) => !r.is_system).length }} kustom
              </p>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-1.5 py-2.5">
            <CardHeader class="flex flex-row items-center justify-between pb-1">
              <CardTitle class="text-xs font-medium text-muted-foreground">Superadmin Role</CardTitle>
              <div class="neu-inset flex size-7 items-center justify-center rounded-lg text-emerald-600">
                <ShieldCheckIcon class="size-3.5" />
              </div>
            </CardHeader>
            <CardContent>
              <div class="flex items-center gap-2">
                <span class="text-lg font-bold">developer</span>
                <Badge class="bg-emerald-600 text-white hover:bg-emerald-600">Full</Badge>
              </div>
              <p class="mt-0.5 text-[11px] text-muted-foreground">Gate::before bypass &amp; lintas seluruh OPD</p>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-1.5 py-2.5">
            <CardHeader class="flex flex-row items-center justify-between pb-1">
              <CardTitle class="text-xs font-medium text-muted-foreground">Granular Permissions</CardTitle>
              <div class="neu-inset flex size-7 items-center justify-center rounded-lg text-blue-600">
                <CheckCircle2Icon class="size-3.5" />
              </div>
            </CardHeader>
            <CardContent>
              <div class="text-lg font-bold tabular-nums">{{ rbac.all_permissions.length }}</div>
              <p class="mt-0.5 text-[11px] text-muted-foreground">
                Tersebar di {{ rbac.permission_groups.length }} domain modul
              </p>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-1.5 py-2.5">
            <CardHeader class="flex flex-row items-center justify-between pb-1">
              <CardTitle class="text-xs font-medium text-muted-foreground">Pengguna Terdaftar</CardTitle>
              <div class="neu-inset flex size-7 items-center justify-center rounded-lg text-amber-600">
                <UsersIcon class="size-3.5" />
              </div>
            </CardHeader>
            <CardContent>
              <div class="text-lg font-bold tabular-nums">{{ rbac.users.length }}</div>
              <p class="mt-0.5 text-[11px] text-muted-foreground">
                {{ centralUsersCount }} lintas OPD · {{ rbac.users.length - centralUsersCount }} terikat OPD
              </p>
            </CardContent>
          </Card>
        </div>

        <!-- Tabs Workspace -->
        <Tabs v-model="activeTab" class="flex flex-col gap-3">
          <TabsList class="w-fit">
            <TabsTrigger value="roles">Role &amp; Matriks Izin ({{ rbac.roles.length }})</TabsTrigger>
            <TabsTrigger value="users">Pengguna &amp; Penugasan ({{ rbac.users.length }})</TabsTrigger>
          </TabsList>

          <!-- TAB 1: MASTER-DETAIL ROLE & PERMISSION MATRIX -->
          <TabsContent value="roles" class="mt-0">
            <div class="grid gap-4 lg:grid-cols-12">
              <!-- Left Column: Role List -->
              <Card size="sm" class="flex flex-col gap-2.5 py-3 lg:col-span-4">
                <CardHeader class="pb-1">
                  <CardTitle class="text-sm font-semibold">Daftar Role</CardTitle>
                  <CardDescription class="text-xs">Pilih role untuk meninjau atau mengubah izin aksesnya.</CardDescription>
                  <InputGroup class="mt-1.5">
                    <InputGroupAddon>
                      <SearchIcon class="size-3.5 text-muted-foreground" />
                    </InputGroupAddon>
                    <InputGroupInput v-model="roleSearch" class="h-8 text-xs" placeholder="Cari nama role..." />
                  </InputGroup>
                </CardHeader>
                <CardContent class="flex-1 p-0">
                  <ScrollArea class="h-[520px] px-3 pb-3">
                    <div class="flex flex-col gap-2">
                      <button
                        v-for="role in filteredRoles"
                        :key="role.id"
                        type="button"
                        class="group flex w-full flex-col gap-1.5 rounded-xl p-2.5 text-left transition-all"
                        :class="
                          selectedRole?.id === role.id
                            ? 'neu-inset ring-1 ring-primary/35'
                            : 'neu-surface hover:ring-1 hover:ring-primary/25'
                        "
                        @click="selectRole(role)"
                      >
                        <div class="flex items-start justify-between gap-2">
                          <div class="flex flex-col gap-0.5">
                            <span class="text-xs font-semibold leading-snug">
                              {{ getRoleDisplayName(role.name) }}
                            </span>
                            <code class="text-[11px] text-muted-foreground">{{ role.name }}</code>
                          </div>
                          <Badge
                            v-if="role.is_full_access"
                            class="shrink-0 bg-emerald-600 text-white hover:bg-emerald-600"
                          >
                            Full Access
                          </Badge>
                          <Badge v-else :variant="role.is_system ? 'secondary' : 'outline'" class="shrink-0">
                            {{ role.is_system ? 'Sistem' : 'Kustom' }}
                          </Badge>
                        </div>

                        <p class="line-clamp-2 text-[11px] text-muted-foreground">
                          {{ getRoleSummary(role) }}
                        </p>

                        <div class="flex items-center justify-between gap-2 pt-0.5">
                          <div class="flex flex-1 items-center gap-2">
                            <Progress
                              class="h-1.5"
                              :model-value="
                                role.is_full_access
                                  ? 100
                                  : Math.round((role.permissions.length / Math.max(1, rbac.all_permissions.length)) * 100)
                              "
                            />
                            <span class="shrink-0 text-[11px] font-medium tabular-nums text-muted-foreground">
                              {{ role.is_full_access ? rbac.all_permissions.length : role.permissions.length }}/{{
                                rbac.all_permissions.length
                              }}
                            </span>
                          </div>
                          <Badge variant="outline" class="shrink-0 text-[10px] tabular-nums">
                            {{ role.users_count }} akun
                          </Badge>
                        </div>
                      </button>
                    </div>
                  </ScrollArea>
                </CardContent>
              </Card>

              <!-- Right Column: Inline Permission Matrix Editor -->
              <Card size="sm" class="flex flex-col gap-2.5 py-3 lg:col-span-8">
                <template v-if="selectedRole">
                  <CardHeader class="border-b border-border/50 pb-3">
                    <div class="flex flex-wrap items-start justify-between gap-2.5 xl:flex-nowrap">
                      <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                          <CardTitle class="text-base font-semibold">{{ getRoleDisplayName(selectedRole.name) }}</CardTitle>
                          <code class="rounded bg-muted px-1.5 py-0.5 text-[11px]">{{ selectedRole.name }}</code>
                          <Badge
                            v-if="isDirty"
                            variant="outline"
                            class="border-amber-500/50 bg-amber-500/10 text-amber-700"
                          >
                            Belum disimpan
                          </Badge>
                        </div>
                        <CardDescription class="text-xs">{{ getRoleSummary(selectedRole) }}</CardDescription>
                      </div>

                      <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                        <template v-if="selectedRole.is_full_access">
                          <Badge variant="secondary" class="gap-1.5 py-1">
                            <LockIcon class="size-3" />
                            <span>Akses Penuh Permanen</span>
                          </Badge>
                        </template>
                        <template v-else>
                          <Button
                            v-if="!selectedRole.is_system"
                            size="xs"
                            variant="ghost"
                            class="text-destructive hover:text-destructive"
                            :disabled="selectedRole.users_count > 0 || saving"
                            @click="deleteTargetRole = selectedRole"
                          >
                            <Trash2Icon data-icon="inline-start" />
                            <span>Hapus</span>
                          </Button>
                          <Button v-if="isDirty" size="xs" variant="ghost" @click="resetDraftPermissions">
                            <RotateCcwIcon data-icon="inline-start" />
                            <span>Reset</span>
                          </Button>
                          <Button size="xs" variant="outline" @click="selectAllPermissions">Pilih Semua</Button>
                          <Button size="xs" variant="outline" @click="clearAllPermissions">Kosongkan</Button>
                          <Button size="xs" :disabled="!isDirty || saving" @click="saveSelectedRolePermissions">
                            <SaveIcon data-icon="inline-start" />
                            <span>Simpan Perubahan</span>
                          </Button>
                        </template>
                      </div>
                    </div>

                    <!-- Permission Search & Filter Bar -->
                    <div class="mt-2.5 flex flex-wrap items-center justify-between gap-2.5">
                      <InputGroup class="max-w-xs">
                        <InputGroupAddon>
                          <SearchIcon class="size-3.5 text-muted-foreground" />
                        </InputGroupAddon>
                        <InputGroupInput
                          v-model="permissionSearch"
                          class="h-8 text-xs"
                          placeholder="Filter izin (mis: progul, gis, role)..."
                        />
                      </InputGroup>

                      <div class="flex items-center gap-3">
                        <label class="flex cursor-pointer items-center gap-2 text-xs text-muted-foreground">
                          <Switch v-model="onlyActivePermissions" size="sm" />
                          <span>Hanya yang aktif</span>
                        </label>
                        <span class="text-xs font-medium tabular-nums text-muted-foreground">
                          {{ draftPermissions.length }} / {{ rbac.all_permissions.length }} aktif
                        </span>
                      </div>
                    </div>
                  </CardHeader>

                  <CardContent class="flex flex-col gap-3 pt-2">
                    <Alert v-if="selectedRole.is_full_access" class="border-emerald-500/40 bg-emerald-500/5 py-2.5">
                      <ShieldCheckIcon class="size-4 text-emerald-600" />
                      <AlertTitle class="text-xs font-semibold">Role Developer Superadmin (Gate::before Bypass)</AlertTitle>
                      <AlertDescription class="text-xs">
                        Role <code>developer</code> otomatis memiliki izin penuh ke seluruh modul, endpoint API, dan
                        seluruh OPD tanpa batasan <code>AgencyScopeGuard</code>. Matriks di bawah bersifat baca-saja.
                      </AlertDescription>
                    </Alert>

                    <div
                      v-if="filteredPermissionGroups.length === 0"
                      class="rounded-xl border border-dashed py-8 text-center text-xs text-muted-foreground"
                    >
                      Tidak ada permission yang cocok dengan filter pencarian.
                    </div>

                    <ScrollArea v-else class="h-[430px] pr-2.5">
                      <div class="grid gap-2.5 md:grid-cols-2">
                        <div
                          v-for="group in filteredPermissionGroups"
                          :key="group.group"
                          class="neu-inset flex flex-col gap-2 rounded-xl p-2.5"
                        >
                          <div class="flex items-center justify-between gap-2 border-b border-border/50 pb-1.5">
                            <div class="flex items-center gap-2">
                              <span class="text-xs font-semibold">{{ group.label }}</span>
                              <Badge variant="secondary" class="text-[10px] tabular-nums">
                                {{ group.activeCount }}/{{ group.permissions.length }}
                              </Badge>
                            </div>
                            <Switch
                              v-if="!selectedRole.is_full_access"
                              size="sm"
                              :model-value="group.activeCount === group.permissions.length"
                              @update:model-value="(val: boolean) => setGroupChecked(group.permissions, val)"
                            />
                          </div>

                          <div class="flex flex-col gap-1">
                            <div
                              v-for="perm in group.filteredPermissions"
                              :key="perm"
                              class="flex items-center justify-between gap-2 rounded-lg px-2 py-1 transition-colors hover:bg-muted/50"
                            >
                              <div class="flex min-w-0 flex-col">
                                <span class="truncate text-xs font-medium">
                                  {{ getPermissionActionLabel(perm) }}
                                </span>
                                <code class="truncate text-[10px] text-muted-foreground">{{ perm }}</code>
                              </div>
                              <Switch
                                size="sm"
                                :model-value="selectedRole.is_full_access || draftPermissions.includes(perm)"
                                :disabled="selectedRole.is_full_access"
                                @update:model-value="(val: boolean) => setPermissionChecked(perm, val)"
                              />
                            </div>
                          </div>
                        </div>
                      </div>
                    </ScrollArea>
                  </CardContent>
                </template>
              </Card>
            </div>
          </TabsContent>

          <!-- TAB 2: USERS & ROLE ASSIGNMENT -->
          <TabsContent value="users" class="mt-0">
            <Card size="sm" class="gap-2.5 py-3">
              <CardHeader class="border-b border-border/50 pb-3">
                <div class="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <CardTitle class="text-sm font-semibold">Pengguna &amp; Penugasan Role</CardTitle>
                    <CardDescription class="text-xs">
                      Tetapkan role dan OPD asal setiap akun untuk mengendalikan hak akses &amp; cakupan data.
                    </CardDescription>
                  </div>

                  <div class="flex flex-wrap items-center gap-2">
                    <InputGroup class="w-full sm:w-56">
                      <InputGroupAddon>
                        <SearchIcon class="size-3.5 text-muted-foreground" />
                      </InputGroupAddon>
                      <InputGroupInput v-model="userSearch" class="h-8 text-xs" placeholder="Cari nama, email, OPD..." />
                    </InputGroup>

                    <Select v-model="userRoleFilter">
                      <SelectTrigger class="h-8 w-40 text-xs">
                        <SelectValue placeholder="Filter Role" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectGroup>
                          <SelectItem :value="ALL_FILTER">Semua Role</SelectItem>
                          <SelectItem v-for="r in rbac.roles" :key="r.id" :value="r.name">
                            {{ getRoleDisplayName(r.name) }}
                          </SelectItem>
                        </SelectGroup>
                      </SelectContent>
                    </Select>

                    <Select v-model="userScopeFilter">
                      <SelectTrigger class="h-8 w-36 text-xs">
                        <SelectValue placeholder="Cakupan OPD" />
                      </SelectTrigger>
                      <SelectContent>
                        <SelectGroup>
                          <SelectItem :value="ALL_FILTER">Semua Cakupan</SelectItem>
                          <SelectItem value="central">Lintas OPD / Pusat</SelectItem>
                          <SelectItem value="opd">Terikat OPD</SelectItem>
                        </SelectGroup>
                      </SelectContent>
                    </Select>
                  </div>
                </div>
              </CardHeader>

              <CardContent class="pt-1">
                <Empty v-if="filteredUsers.length === 0" class="py-10">
                  <EmptyHeader>
                    <EmptyMedia variant="icon">
                      <UsersIcon />
                    </EmptyMedia>
                    <EmptyTitle>Pengguna Tidak Ditemukan</EmptyTitle>
                    <EmptyDescription>Ubah kata kunci pencarian atau filter role/OPD.</EmptyDescription>
                  </EmptyHeader>
                </Empty>

                <div v-else class="neu-inset overflow-x-auto rounded-xl p-1.5">
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>Pengguna</TableHead>
                        <TableHead>OPD Pengampu</TableHead>
                        <TableHead>Role Aktif</TableHead>
                        <TableHead class="text-right">Aksi</TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      <TableRow v-for="u in filteredUsers" :key="u.id">
                        <TableCell>
                          <div class="flex items-center gap-2.5">
                            <Avatar class="size-8 rounded-lg">
                              <AvatarFallback class="rounded-lg text-xs font-semibold">
                                {{ getInitials(u.name) }}
                              </AvatarFallback>
                            </Avatar>
                            <div class="flex flex-col">
                              <span class="font-medium">{{ u.name }}</span>
                              <span class="text-[11px] text-muted-foreground">{{ u.email }}</span>
                          </div>
                        </div>
                      </TableCell>
                      <TableCell>
                        <Badge v-if="u.agency" variant="outline" class="font-medium">
                          {{ u.agency.short_name }}
                        </Badge>
                        <Badge v-else variant="secondary">Lintas OPD / Pusat</Badge>
                      </TableCell>
                      <TableCell>
                        <div class="flex flex-wrap gap-1.5">
                          <Badge
                            v-for="r in u.roles"
                            :key="r"
                            :class="r === 'developer' ? 'bg-emerald-600 text-white hover:bg-emerald-600' : ''"
                            :variant="r === 'developer' ? 'default' : 'secondary'"
                          >
                            {{ getRoleDisplayName(r) }}
                          </Badge>
                        </div>
                      </TableCell>
                      <TableCell class="text-right">
                        <Button
                          size="sm"
                          variant="outline"
                          :disabled="u.roles.includes('developer') && !auth.isDeveloper"
                          @click="openEditUser(u)"
                        >
                          <UserCogIcon data-icon="inline-start" />
                          <span>Ubah Role &amp; OPD</span>
                        </Button>
                      </TableCell>
                    </TableRow>
                  </TableBody>
                </Table>
                </div>
              </CardContent>
            </Card>
          </TabsContent>
        </Tabs>
      </template>

      <!-- Dialog Tambah Role Baru -->
      <Dialog v-model:open="createRoleOpen">
        <DialogContent class="max-h-[85vh] max-w-2xl overflow-y-auto">
          <DialogHeader>
            <DialogTitle>Tambah Role Kustom Baru</DialogTitle>
            <DialogDescription>
              Tentukan kode role, pilih templat awal (opsional), lalu sesuaikan izin per domain.
            </DialogDescription>
          </DialogHeader>

          <FieldGroup class="flex flex-col gap-4 py-2">
            <div class="grid gap-4 sm:grid-cols-2">
              <Field>
                <FieldLabel>Kode Role</FieldLabel>
                <Input v-model="createRoleForm.name" placeholder="contoh: auditor_inspektorat" />
              </Field>
              <Field>
                <FieldLabel>Salin Izin dari Template</FieldLabel>
                <Select :model-value="createRoleForm.templateRoleName" @update:model-value="applyRoleTemplate">
                  <SelectTrigger>
                    <SelectValue placeholder="Pilih template awal" />
                  </SelectTrigger>
                  <SelectContent>
                    <SelectGroup>
                      <SelectItem value="__minimal__">Minimal (dashboard.view)</SelectItem>
                      <SelectItem v-for="r in rbac?.roles ?? []" :key="r.id" :value="r.name">
                        Salin dari {{ getRoleDisplayName(r.name) }}
                      </SelectItem>
                    </SelectGroup>
                  </SelectContent>
                </Select>
              </Field>
            </div>

            <div class="grid gap-3 md:grid-cols-2">
              <div
                v-for="group in rbac?.permission_groups ?? []"
                :key="group.group"
                class="flex flex-col gap-2 rounded-lg border p-3"
              >
                <span class="text-xs font-semibold">{{ group.label }}</span>
                <div class="flex flex-col gap-2">
                  <label
                    v-for="perm in group.permissions"
                    :key="perm"
                    class="flex cursor-pointer items-center gap-2 text-xs"
                  >
                    <Checkbox
                      :model-value="createRoleForm.permissions.includes(perm)"
                      @update:model-value="(val: boolean | 'indeterminate') => toggleCreateRolePermission(perm, val === true)"
                    />
                    <code class="text-[11px]">{{ perm }}</code>
                  </label>
                </div>
              </div>
            </div>
          </FieldGroup>

          <DialogFooter>
            <Button type="button" variant="outline" @click="createRoleOpen = false">Batal</Button>
            <Button :disabled="saving || !createRoleForm.name.trim()" @click="submitCreateRole">
              Buat Role
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <!-- Dialog Tambah Pengguna -->
      <Dialog v-model:open="createUserOpen">
        <DialogContent class="max-w-lg">
          <DialogHeader>
            <DialogTitle>Tambah Pengguna Baru</DialogTitle>
            <DialogDescription>Buat akun baru lalu tetapkan OPD pengampu dan role aksesnya.</DialogDescription>
          </DialogHeader>
          <FieldGroup class="flex flex-col gap-3 py-2">
            <Field>
              <FieldLabel>Nama Lengkap</FieldLabel>
              <Input v-model="createUserForm.name" placeholder="Nama lengkap / Jabatan" />
            </Field>
            <Field>
              <FieldLabel>Email</FieldLabel>
              <Input v-model="createUserForm.email" type="email" placeholder="nama@padang.go.id" />
            </Field>
            <Field>
              <FieldLabel>Kata Sandi Awal</FieldLabel>
              <Input v-model="createUserForm.password" type="password" />
            </Field>
            <Field>
              <FieldLabel>OPD Pengampu</FieldLabel>
              <Select v-model="createUserForm.agency_id">
                <SelectTrigger>
                  <SelectValue placeholder="Pilih OPD" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem :value="NO_AGENCY_VALUE">Lintas OPD / Pusat</SelectItem>
                    <SelectItem v-for="ag in rbac?.agencies ?? []" :key="ag.id" :value="ag.id">
                      {{ ag.short_name }} — {{ ag.name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel>Role Akses</FieldLabel>
              <div class="grid gap-2 sm:grid-cols-2">
                <label
                  v-for="role in (rbac?.roles ?? []).filter((r) => r.name !== 'developer' || auth.isDeveloper)"
                  :key="role.id"
                  class="flex cursor-pointer items-center gap-2.5 rounded-lg border p-2.5 text-xs transition-colors hover:bg-muted/40"
                >
                  <Checkbox
                    :model-value="createUserForm.roles.includes(role.name)"
                    @update:model-value="(val: boolean | 'indeterminate') => setCreateUserRole(role.name, val === true)"
                  />
                  <div class="flex flex-col">
                    <span class="font-medium">{{ getRoleDisplayName(role.name) }}</span>
                    <code class="text-[10px] text-muted-foreground">{{ role.name }}</code>
                  </div>
                </label>
              </div>
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="button" variant="outline" @click="createUserOpen = false">Batal</Button>
            <Button :disabled="saving" @click="submitCreateUser">Buat Pengguna</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <!-- Dialog Ubah Role Pengguna -->
      <Dialog v-model:open="editUserOpen">
        <DialogContent class="max-w-lg">
          <DialogHeader>
            <DialogTitle>Ubah Role &amp; OPD Pengguna</DialogTitle>
            <DialogDescription>{{ editingUser?.name }} ({{ editingUser?.email }})</DialogDescription>
          </DialogHeader>
          <FieldGroup class="flex flex-col gap-3 py-2">
            <Field>
              <FieldLabel>OPD Pengampu</FieldLabel>
              <Select v-model="editUserForm.agency_id">
                <SelectTrigger>
                  <SelectValue placeholder="Pilih OPD" />
                </SelectTrigger>
                <SelectContent>
                  <SelectGroup>
                    <SelectItem :value="NO_AGENCY_VALUE">Lintas OPD / Pusat</SelectItem>
                    <SelectItem v-for="ag in rbac?.agencies ?? []" :key="ag.id" :value="ag.id">
                      {{ ag.short_name }} — {{ ag.name }}
                    </SelectItem>
                  </SelectGroup>
                </SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel>Role Akses</FieldLabel>
              <div class="grid gap-2 sm:grid-cols-2">
                <label
                  v-for="role in (rbac?.roles ?? []).filter((r) => r.name !== 'developer' || auth.isDeveloper)"
                  :key="role.id"
                  class="flex cursor-pointer items-center gap-2.5 rounded-lg border p-2.5 text-xs transition-colors hover:bg-muted/40"
                >
                  <Checkbox
                    :model-value="editUserForm.roles.includes(role.name)"
                    @update:model-value="(val: boolean | 'indeterminate') => setEditUserRole(role.name, val === true)"
                  />
                  <div class="flex flex-col">
                    <span class="font-medium">{{ getRoleDisplayName(role.name) }}</span>
                    <code class="text-[10px] text-muted-foreground">{{ role.name }}</code>
                  </div>
                </label>
              </div>
            </Field>
          </FieldGroup>
          <DialogFooter>
            <Button type="button" variant="outline" @click="editUserOpen = false">Batal</Button>
            <Button :disabled="saving" @click="saveUserRole">Simpan Perubahan</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <!-- Konfirmasi Hapus Role -->
      <AlertDialog :open="deleteTargetRole !== null" @update:open="(val) => { if (!val) deleteTargetRole = null; }">
        <AlertDialogContent>
          <AlertDialogHeader>
            <AlertDialogTitle class="flex items-center gap-2">
              <ShieldAlertIcon class="size-5 text-destructive" />
              <span>Hapus Role "{{ deleteTargetRole?.name }}"?</span>
            </AlertDialogTitle>
            <AlertDialogDescription>
              Role kustom ini belum memiliki pengguna terdaftar dan akan dihapus permanen dari sistem RBAC.
            </AlertDialogDescription>
          </AlertDialogHeader>
          <AlertDialogFooter>
            <AlertDialogCancel>Batal</AlertDialogCancel>
            <AlertDialogAction class="bg-destructive text-white hover:bg-destructive/90" @click="confirmDeleteRole">
              Ya, Hapus Role
            </AlertDialogAction>
          </AlertDialogFooter>
        </AlertDialogContent>
      </AlertDialog>
    </div>
  </ExecutiveLayout>
</template>
