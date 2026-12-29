<script setup lang="ts">
import { computed, reactive, shallowRef, watch } from 'vue';
import {
  CheckCircle2Icon,
  KeyRoundIcon,
  LockIcon,
  MonitorIcon,
  MoonIcon,
  SaveIcon,
  ShieldCheckIcon,
  SunIcon,
  UserIcon,
} from '@lucide/vue';
import { toast } from 'vue-sonner';
import ExecutiveLayout from '@/layouts/ExecutiveLayout.vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useTheme, type ThemeMode } from '@/composables/useTheme';
import { useAuthStore } from '@/stores/auth';

const auth = useAuthStore();
const { themeMode, setTheme } = useTheme();

const savingProfile = shallowRef(false);
const savingPassword = shallowRef(false);

const profileForm = reactive({
  name: auth.user?.name ?? '',
  email: auth.user?.email ?? '',
});

watch(
  () => auth.user,
  (u) => {
    if (u) {
      profileForm.name = u.name;
      profileForm.email = u.email;
    }
  },
  { immediate: true },
);

const passwordForm = reactive({
  current_password: '',
  password: '',
  password_confirmation: '',
});

const userInitials = computed(() => {
  const name = auth.user?.name ?? 'EW';
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join('')
    .toUpperCase();
});

const themeOptions: Array<{ value: ThemeMode; label: string; desc: string; icon: typeof SunIcon }> = [
  { value: 'light', label: 'Mode Terang', desc: 'Tampilan bersih & cerah untuk siang hari', icon: SunIcon },
  { value: 'dark', label: 'Mode Gelap', desc: 'Kontras nyaman untuk pengawasan malam', icon: MoonIcon },
  { value: 'system', label: 'Ikuti Sistem', desc: 'Otomatis selaras dengan pengaturan OS', icon: MonitorIcon },
];

async function submitProfile(): Promise<void> {
  savingProfile.value = true;
  try {
    await auth.updateProfile({
      name: profileForm.name.trim(),
      email: profileForm.email.trim(),
    });
    toast.success('Informasi profil berhasil diperbarui.');
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      ?? 'Gagal memperbarui informasi profil.';
    toast.error(msg);
  } finally {
    savingProfile.value = false;
  }
}

async function submitPassword(): Promise<void> {
  savingPassword.value = true;
  try {
    await auth.changePassword({
      current_password: passwordForm.current_password,
      password: passwordForm.password,
      password_confirmation: passwordForm.password_confirmation,
    });
    toast.success('Kata sandi berhasil diperbarui.');
    passwordForm.current_password = '';
    passwordForm.password = '';
    passwordForm.password_confirmation = '';
  } catch (err: unknown) {
    const msg =
      (err as { response?: { data?: { message?: string } } })?.response?.data?.message
      ?? 'Gagal memperbarui kata sandi. Periksa kata sandi saat ini.';
    toast.error(msg);
  } finally {
    savingPassword.value = false;
  }
}
</script>

<template>
  <ExecutiveLayout>
    <div class="flex min-w-0 flex-col gap-4">
      <!-- Page Title -->
      <div>
        <h1 class="text-xl font-bold tracking-tight">Pengaturan Profil &amp; Tampilan</h1>
        <p class="text-xs text-muted-foreground">
          Kelola identitas akun, keamanan kata sandi, serta preferensi mode gelap/terang Dashboard Eksekutif.
        </p>
      </div>

      <!-- Profile Hero Banner -->
      <Card size="sm" class="py-3">
        <CardContent class="flex flex-wrap items-center justify-between gap-3 px-4">
          <div class="flex items-center gap-3">
            <Avatar class="size-12 rounded-xl border">
              <AvatarFallback class="rounded-xl text-sm font-bold">{{ userInitials }}</AvatarFallback>
            </Avatar>
            <div class="flex flex-col gap-0.5">
              <div class="flex flex-wrap items-center gap-1.5">
                <h2 class="text-base font-semibold">{{ auth.user?.name }}</h2>
                <Badge
                  v-for="role in auth.user?.roles ?? []"
                  :key="role"
                  :class="role === 'developer' ? 'bg-emerald-600 text-white hover:bg-emerald-600' : ''"
                  :variant="role === 'developer' ? 'default' : 'secondary'"
                >
                  {{ role }}
                </Badge>
                <Badge v-if="auth.isDeveloper" variant="outline" class="border-emerald-500/40 text-emerald-600">
                  Full Access
                </Badge>
              </div>
              <p class="text-xs text-muted-foreground">{{ auth.user?.email }}</p>
              <div class="text-[11px] text-muted-foreground">
                Lingkup Kerja:
                <strong class="text-foreground">
                  {{ auth.user?.agency ? `${auth.user.agency.short_name} — ${auth.user.agency.name}` : 'Lintas OPD / Pusat' }}
                </strong>
              </div>
            </div>
          </div>

          <div class="flex items-center gap-2">
            <Badge variant="outline" class="font-mono text-[11px]">
              {{ auth.user?.permissions.length ?? 0 }} Izin Aktif
            </Badge>
          </div>
        </CardContent>
      </Card>

      <!-- Settings Grid -->
      <div class="grid gap-4 lg:grid-cols-12">
        <!-- Left 7 Cols: Identity + Password -->
        <div class="flex flex-col gap-4 lg:col-span-7">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="flex items-center gap-2 text-sm font-semibold">
                <UserIcon class="size-4 text-muted-foreground" />
                <span>Informasi Akun</span>
              </CardTitle>
              <CardDescription class="text-xs">Perbarui nama tampilan dan alamat email akun Anda.</CardDescription>
            </CardHeader>
            <CardContent>
              <form class="flex flex-col gap-3" @submit.prevent="submitProfile">
                <FieldGroup>
                  <Field>
                    <FieldLabel for="prof-name">Nama Lengkap</FieldLabel>
                    <Input id="prof-name" v-model="profileForm.name" class="h-8 text-xs" required />
                  </Field>
                  <Field>
                    <FieldLabel for="prof-email">Alamat Email</FieldLabel>
                    <Input id="prof-email" v-model="profileForm.email" class="h-8 text-xs" type="email" required />
                  </Field>
                </FieldGroup>
                <div class="flex justify-end">
                  <Button type="submit" size="sm" :disabled="savingProfile">
                    <SaveIcon data-icon="inline-start" />
                    <span>Simpan Profil</span>
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="flex items-center gap-2 text-sm font-semibold">
                <LockIcon class="size-4 text-muted-foreground" />
                <span>Keamanan &amp; Kata Sandi</span>
              </CardTitle>
              <CardDescription class="text-xs">Ubah kata sandi secara berkala untuk menjaga keamanan akun.</CardDescription>
            </CardHeader>
            <CardContent>
              <form class="flex flex-col gap-3" @submit.prevent="submitPassword">
                <FieldGroup>
                  <Field>
                    <FieldLabel for="pw-curr">Kata Sandi Saat Ini</FieldLabel>
                    <Input id="pw-curr" v-model="passwordForm.current_password" class="h-8 text-xs" type="password" required />
                  </Field>
                  <div class="grid gap-3 sm:grid-cols-2">
                    <Field>
                      <FieldLabel for="pw-new">Kata Sandi Baru</FieldLabel>
                      <Input id="pw-new" v-model="passwordForm.password" class="h-8 text-xs" type="password" minlength="6" required />
                    </Field>
                    <Field>
                      <FieldLabel for="pw-conf">Konfirmasi Kata Sandi</FieldLabel>
                      <Input
                        id="pw-conf"
                        v-model="passwordForm.password_confirmation"
                        class="h-8 text-xs"
                        type="password"
                        minlength="6"
                        required
                      />
                    </Field>
                  </div>
                </FieldGroup>
                <div class="flex justify-end">
                  <Button type="submit" size="sm" variant="outline" :disabled="savingPassword">
                    <KeyRoundIcon data-icon="inline-start" />
                    <span>Perbarui Kata Sandi</span>
                  </Button>
                </div>
              </form>
            </CardContent>
          </Card>
        </div>

        <!-- Right 5 Cols: Theme Mode + Permissions Summary -->
        <div class="flex flex-col gap-4 lg:col-span-5">
          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="flex items-center gap-2 text-sm font-semibold">
                <SunIcon class="size-4 text-muted-foreground" />
                <span>Preferensi Tampilan (Theme)</span>
              </CardTitle>
              <CardDescription class="text-xs">Pilih tema warna antarmuka aplikasi. Disimpan otomatis di browser Anda.</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-col gap-2">
              <button
                v-for="opt in themeOptions"
                :key="opt.value"
                type="button"
                class="flex items-center justify-between gap-2.5 rounded-xl p-2.5 text-left transition-all"
                :class="
                  themeMode === opt.value
                    ? 'neu-inset ring-1 ring-primary/35'
                    : 'neu-surface hover:ring-1 hover:ring-primary/25'
                "
                @click="setTheme(opt.value)"
              >
                <div class="flex items-center gap-2.5">
                  <div class="neu-inset flex size-8 items-center justify-center rounded-lg">
                    <component :is="opt.icon" class="size-3.5" />
                  </div>
                  <div class="flex flex-col">
                    <span class="text-xs font-semibold">{{ opt.label }}</span>
                    <span class="text-[11px] text-muted-foreground">{{ opt.desc }}</span>
                  </div>
                </div>
                <CheckCircle2Icon v-if="themeMode === opt.value" class="size-4 shrink-0 text-primary" />
              </button>
            </CardContent>
          </Card>

          <Card size="sm" class="gap-2.5 py-3">
            <CardHeader>
              <CardTitle class="flex items-center gap-2 text-sm font-semibold">
                <ShieldCheckIcon class="size-4 text-muted-foreground" />
                <span>Hak Akses Akun</span>
              </CardTitle>
              <CardDescription class="text-xs">Daftar izin aktif berdasarkan role Anda saat ini.</CardDescription>
            </CardHeader>
            <CardContent>
              <div class="flex max-h-48 flex-wrap gap-1.5 overflow-y-auto">
                <Badge
                  v-for="perm in auth.user?.permissions ?? []"
                  :key="perm"
                  variant="outline"
                  class="font-mono text-[10px]"
                >
                  {{ perm }}
                </Badge>
              </div>
            </CardContent>
          </Card>
        </div>
      </div>
    </div>
  </ExecutiveLayout>
</template>
