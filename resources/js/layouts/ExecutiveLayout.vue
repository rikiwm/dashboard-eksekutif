<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch, type Component } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import gsap from 'gsap';
import {
  AlertOctagonIcon,
  BarChart3Icon,
  Building2Icon,
  CheckIcon,
  ClipboardCheckIcon,
  DatabaseIcon,
  FileTextIcon,
  KeyRoundIcon,
  LayoutDashboardIcon,
  ListTreeIcon,
  LogOutIcon,
  MapIcon,
  MessageSquareWarningIcon,
  MonitorIcon,
  MoonIcon,
  SunIcon,
  TargetIcon,
  UserCogIcon,
} from '@lucide/vue';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbLink,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '@/components/ui/breadcrumb';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuGroup,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Separator } from '@/components/ui/separator';
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarInset,
  SidebarMenu,
  SidebarMenuBadge,
  SidebarMenuButton,
  SidebarMenuItem,
  SidebarProvider,
  SidebarRail,
  SidebarTrigger,
} from '@/components/ui/sidebar';
import { usePageMotion } from '@/composables/usePageMotion';
import { useTheme } from '@/composables/useTheme';
import { MOTION_EASE, prefersReducedMotion } from '@/lib/motion';
import { api } from '@/lib/api';
import { useAuthStore } from '@/stores/auth';
import type { ApiEnvelope, DashboardSummary } from '@/types/domain';

interface NavItem {
  title: string;
  to: string;
  icon: Component;
  permissions: string[];
  badgeCount?: number;
}

interface NavGroup {
  label: string;
  items: NavItem[];
}

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { themeMode, isDark, setTheme } = useTheme();

const { data: navSummary } = useQuery({
  queryKey: ['dashboard-summary', 2026],
  queryFn: async () => {
    const { data } = await api.get<ApiEnvelope<DashboardSummary>>('/dashboard/summary', {
      params: { fiscal_year: 2026 },
    });
    return data.data;
  },
  enabled: computed(() => auth.isAuthenticated),
  staleTime: 60_000,
});

const openFindingsCount = computed(() => navSummary.value?.city_kpis.open_findings_total ?? 0);
const activeIssuesCount = computed(() => {
  const s = navSummary.value?.public_issues_summary.by_status;
  if (!s) return 0;
  return (s.open ?? 0) + (s.reopened ?? 0);
});

const rawNavGroups = computed<NavGroup[]>(() => [
  {
    label: 'Pimpinan & Keputusan',
    items: [
      { title: 'Dashboard Eksekutif', to: '/', icon: LayoutDashboardIcon, permissions: ['dashboard.view'] },
      {
        title: 'Analisis & Rekomendasi',
        to: '/analisis',
        icon: AlertOctagonIcon,
        permissions: ['rule.view', 'finding.clarify'],
        badgeCount: openFindingsCount.value,
      },
      { title: 'Arahan & Kebijakan Wali Kota', to: '/kebijakan', icon: FileTextIcon, permissions: ['policy.view'] },
    ],
  },
  {
    label: 'Program & Kinerja',
    items: [
      { title: 'Monitoring Progul', to: '/progul', icon: TargetIcon, permissions: ['progul.view'] },
      { title: 'Kinerja OPD & Layanan', to: '/kinerja-opd', icon: BarChart3Icon, permissions: ['agency_performance.view'] },
      {
        title: 'Verifikasi Lapangan (Tim Khusus)',
        to: '/verifikasi',
        icon: ClipboardCheckIcon,
        permissions: ['verification.conduct', 'verification.sample', 'verification.request_dynamic', 'evidence.review'],
      },
    ],
  },
  {
    label: 'Spasial & Suara Publik',
    items: [
      { title: 'GIS / Peta Strategis', to: '/gis', icon: MapIcon, permissions: ['gis.view'] },
      {
        title: 'Isu & Pengaduan (3 Kanal)',
        to: '/isu',
        icon: MessageSquareWarningIcon,
        permissions: ['issue.view'],
        badgeCount: activeIssuesCount.value,
      },
    ],
  },
  {
    label: 'Tata Kelola & Sistem',
    items: [
      { title: 'Organisasi & Jabatan', to: '/organisasi', icon: Building2Icon, permissions: ['organization.view'] },
      { title: 'Nomenklatur SIPD', to: '/nomenklatur-sipd', icon: ListTreeIcon, permissions: ['agency_performance.view'] },
      { title: 'Integrasi Data, Audit & API Publik', to: '/integrasi', icon: DatabaseIcon, permissions: ['ingest.manage'] },
      { title: 'Manajemen Role & Akses', to: '/manajemen-role', icon: KeyRoundIcon, permissions: ['roles.manage', 'users.manage'] },
      { title: 'Pengaturan Profil', to: '/profil', icon: UserCogIcon, permissions: [] },
    ],
  },
]);

const visibleNavGroups = computed<NavGroup[]>(() =>
  rawNavGroups.value
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => auth.canAny(item.permissions)),
    }))
    .filter((group) => group.items.length > 0),
);

const currentTitle = computed(() => route.meta.title ?? 'E-Wali Kota');
const parentCrumb = computed(() => route.meta.parent);

const userInitials = computed(() => {
  const name = auth.user?.name ?? 'EW';
  return name
    .split(' ')
    .slice(0, 2)
    .map((part) => part[0])
    .join('')
    .toUpperCase();
});

async function handleLogout(): Promise<void> {
  await auth.logout();
  await router.push('/login');
}

const mainRef = ref<HTMLElement | null>(null);
const breadcrumbRef = ref<HTMLElement | null>(null);
const themeIconRef = ref<HTMLElement | null>(null);

usePageMotion(mainRef);

let layoutCtx: gsap.Context | null = null;

onMounted(() => {
  layoutCtx = gsap.context(() => {
    if (breadcrumbRef.value && !prefersReducedMotion()) {
      gsap.fromTo(
        breadcrumbRef.value,
        { x: -8, autoAlpha: 0 },
        {
          x: 0,
          autoAlpha: 1,
          duration: 0.3,
          ease: MOTION_EASE.out,
          clearProps: 'transform,opacity,visibility',
        },
      );
    }
  });
});

watch(isDark, () => {
  if (themeIconRef.value && !prefersReducedMotion()) {
    layoutCtx?.add(() => {
      gsap.fromTo(
        themeIconRef.value,
        { rotation: -40, scale: 0.8 },
        {
          rotation: 0,
          scale: 1,
          duration: 0.32,
          ease: 'back.out(1.7)',
          clearProps: 'transform',
        },
      );
    });
  }
});

onUnmounted(() => {
  layoutCtx?.revert();
});
</script>

<template>
  <SidebarProvider>
    <Sidebar variant="inset" collapsible="icon">
      <SidebarHeader>
        <SidebarMenu>
          <SidebarMenuItem>
            <SidebarMenuButton size="lg" as-child>
              <RouterLink to="/">
                <div class="neu-surface-sm flex size-8 shrink-0 items-center justify-center rounded-xl p-1">
                  <img src="/images/logo-padang.png" alt="Logo Kota Padang" class="size-full object-contain" />
                </div>
                <div class="grid flex-1 text-left text-sm leading-tight">
                  <span class="truncate font-semibold">Dashboard Eksekutif</span>
                  <span class="truncate text-xs text-muted-foreground">Kota Padang · Verifikasi Fakta</span>
                </div>
              </RouterLink>
            </SidebarMenuButton>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarHeader>

      <SidebarContent>
        <SidebarGroup v-for="group in visibleNavGroups" :key="group.label">
          <SidebarGroupLabel>{{ group.label }}</SidebarGroupLabel>
          <SidebarGroupContent>
            <SidebarMenu>
              <SidebarMenuItem v-for="item in group.items" :key="item.to">
                <SidebarMenuButton
                  as-child
                  :is-active="item.to === '/' ? route.path === '/' : route.path.startsWith(item.to)"
                  :tooltip="item.title"
                >
                  <RouterLink :to="item.to">
                    <component :is="item.icon" />
                    <span>{{ item.title }}</span>
                  </RouterLink>
                </SidebarMenuButton>
                <SidebarMenuBadge v-if="item.badgeCount && item.badgeCount > 0">
                  {{ item.badgeCount }}
                </SidebarMenuBadge>
              </SidebarMenuItem>
            </SidebarMenu>
          </SidebarGroupContent>
        </SidebarGroup>
      </SidebarContent>

      <SidebarFooter>
        <SidebarMenu>
          <SidebarMenuItem>
            <DropdownMenu>
              <DropdownMenuTrigger as-child>
                <SidebarMenuButton size="lg">
                  <Avatar class="size-8 rounded-lg">
                    <AvatarFallback class="rounded-lg">{{ userInitials }}</AvatarFallback>
                  </Avatar>
                  <div class="grid flex-1 text-left text-sm leading-tight">
                    <span class="truncate font-semibold">{{ auth.user?.name }}</span>
                    <span class="truncate text-xs text-muted-foreground">{{ auth.primaryRole }}</span>
                  </div>
                </SidebarMenuButton>
              </DropdownMenuTrigger>
              <DropdownMenuContent class="w-56" side="top" align="start">
                <DropdownMenuGroup>
                  <DropdownMenuLabel>{{ auth.user?.email }}</DropdownMenuLabel>
                </DropdownMenuGroup>
                <DropdownMenuSeparator />
                <DropdownMenuGroup>
                  <DropdownMenuItem @click="router.push('/profil')">
                    <UserCogIcon />
                    <span>Pengaturan Profil</span>
                  </DropdownMenuItem>
                  <DropdownMenuItem @click="handleLogout">
                    <LogOutIcon />
                    <span>Keluar</span>
                  </DropdownMenuItem>
                </DropdownMenuGroup>
              </DropdownMenuContent>
            </DropdownMenu>
          </SidebarMenuItem>
        </SidebarMenu>
      </SidebarFooter>
      <SidebarRail />
    </Sidebar>

    <SidebarInset>
      <header class="neu-surface-sm mx-4 mt-2.5 mb-0.5 flex h-12 shrink-0 items-center justify-between gap-2 rounded-xl px-3.5">
        <div class="flex items-center gap-2">
          <SidebarTrigger class="neu-btn -ml-1 rounded-xl" />
          <Separator orientation="vertical" class="mr-2 h-4" />
          <div ref="breadcrumbRef">
            <Breadcrumb>
            <BreadcrumbList>
              <template v-if="parentCrumb">
                <BreadcrumbItem>
                  <BreadcrumbLink as-child>
                    <RouterLink :to="parentCrumb.to">{{ parentCrumb.title }}</RouterLink>
                  </BreadcrumbLink>
                </BreadcrumbItem>
                <BreadcrumbSeparator />
              </template>
              <BreadcrumbItem>
                <BreadcrumbPage>{{ currentTitle }}</BreadcrumbPage>
              </BreadcrumbItem>
            </BreadcrumbList>
            </Breadcrumb>
          </div>
        </div>

        <div class="flex items-center gap-2">
          <Badge variant="outline" class="neu-inset-sm hidden border-0 sm:inline-flex">TA 2026</Badge>
          <Badge v-if="auth.user?.agency" variant="secondary" class="neu-inset-sm hidden border-0 md:inline-flex">
            {{ auth.user.agency.short_name }}
          </Badge>

          <!-- Top-Right Theme Setting (Light / Dark / System) -->
          <DropdownMenu>
            <DropdownMenuTrigger as-child>
              <Button
                type="button"
                variant="outline"
                size="icon-sm"
                aria-label="Pengaturan Mode Tampilan"
                title="Pengaturan Mode Gelap / Terang"
              >
                <span ref="themeIconRef" class="inline-flex items-center justify-center">
                  <MoonIcon v-if="isDark" class="size-4" />
                  <SunIcon v-else class="size-4" />
                </span>
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-44">
              <DropdownMenuLabel>Mode Tampilan</DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem @click="setTheme('light')">
                <SunIcon />
                <span class="flex-1">Terang</span>
                <CheckIcon v-if="themeMode === 'light'" class="size-3.5 text-primary" />
              </DropdownMenuItem>
              <DropdownMenuItem @click="setTheme('dark')">
                <MoonIcon />
                <span class="flex-1">Gelap (Dark)</span>
                <CheckIcon v-if="themeMode === 'dark'" class="size-3.5 text-primary" />
              </DropdownMenuItem>
              <DropdownMenuItem @click="setTheme('system')">
                <MonitorIcon />
                <span class="flex-1">Ikuti Sistem</span>
                <CheckIcon v-if="themeMode === 'system'" class="size-3.5 text-primary" />
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>

          <!-- Top-Right Profile Settings Menu -->
          <DropdownMenu>
            <DropdownMenuTrigger as-child>
              <Button type="button" variant="outline" size="sm" class="gap-2 pl-1.5 pr-2.5">
                <Avatar class="size-6 rounded-md">
                  <AvatarFallback class="rounded-md text-[10px] font-semibold">{{ userInitials }}</AvatarFallback>
                </Avatar>
                <span class="hidden max-w-28 truncate text-xs font-medium sm:inline">{{ auth.user?.name }}</span>
                <Badge variant="default" class="h-5 px-1.5 text-[10px]">{{ auth.primaryRole }}</Badge>
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
              <DropdownMenuGroup>
                <DropdownMenuLabel class="flex flex-col">
                  <span class="truncate text-sm font-medium">{{ auth.user?.name }}</span>
                  <span class="truncate text-xs font-normal text-muted-foreground">{{ auth.user?.email }}</span>
                </DropdownMenuLabel>
              </DropdownMenuGroup>
              <DropdownMenuSeparator />
              <DropdownMenuGroup>
                <DropdownMenuItem @click="router.push('/profil')">
                  <UserCogIcon />
                  <span>Pengaturan Profil</span>
                </DropdownMenuItem>
                <DropdownMenuItem @click="setTheme(isDark ? 'light' : 'dark')">
                  <MoonIcon v-if="!isDark" />
                  <SunIcon v-else />
                  <span>{{ isDark ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap' }}</span>
                </DropdownMenuItem>
              </DropdownMenuGroup>
              <DropdownMenuSeparator />
              <DropdownMenuItem @click="handleLogout">
                <LogOutIcon />
                <span>Keluar</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      <main ref="mainRef" class="flex flex-1 flex-col gap-4 px-4 py-4">
        <slot />
      </main>
    </SidebarInset>
  </SidebarProvider>
</template>
