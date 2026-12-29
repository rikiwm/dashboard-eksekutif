import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

declare module 'vue-router' {
  interface RouteMeta {
    guestOnly?: boolean;
    requiresAuth?: boolean;
    title?: string;
    permissions?: string[];
    parent?: {
      title: string;
      to: string;
    };
  }
}

const router = createRouter({
  history: createWebHistory(),
  scrollBehavior() {
    return { top: 0, behavior: 'instant' };
  },
  routes: [
    {
      path: '/login',
      name: 'login',
      component: () => import('@/views/LoginView.vue'),
      meta: { guestOnly: true, title: 'Masuk — Dashboard Eksekutif' },
    },
    {
      path: '/',
      name: 'dashboard',
      component: () => import('@/views/DashboardView.vue'),
      meta: { requiresAuth: true, title: 'Dashboard Eksekutif Wali Kota', permissions: ['dashboard.view'] },
    },
    {
      path: '/progul',
      name: 'progul.index',
      component: () => import('@/views/ProgulListView.vue'),
      meta: { requiresAuth: true, title: 'Monitoring Progul (Program Unggulan)', permissions: ['progul.view'] },
    },
    {
      path: '/progul/:id',
      name: 'progul.show',
      component: () => import('@/views/ProgulDetailView.vue'),
      meta: {
        requiresAuth: true,
        title: 'Detail Progul, Renaksi, Indikator & Bukti',
        permissions: ['progul.view'],
        parent: { title: 'Monitoring Progul', to: '/progul' },
      },
    },
    {
      path: '/verifikasi',
      name: 'verification',
      component: () => import('@/views/VerificationView.vue'),
      meta: {
        requiresAuth: true,
        title: 'Verifikasi Lapangan — Tim Khusus',
        permissions: ['verification.conduct', 'verification.sample', 'verification.request_dynamic', 'evidence.review'],
      },
    },
    {
      path: '/kinerja-opd',
      name: 'agency-performance',
      component: () => import('@/views/AgencyPerformanceView.vue'),
      meta: { requiresAuth: true, title: 'Kinerja OPD & Layanan Publik', permissions: ['agency_performance.view'] },
    },
    {
      path: '/gis',
      name: 'gis',
      component: () => import('@/views/GisMapView.vue'),
      meta: { requiresAuth: true, title: 'GIS / Peta Strategis Kota Padang', permissions: ['gis.view'] },
    },
    {
      path: '/isu',
      name: 'issues',
      component: () => import('@/views/PublicIssuesView.vue'),
      meta: { requiresAuth: true, title: 'Isu & Pengaduan Masyarakat (3 Kanal)', permissions: ['issue.view'] },
    },
    {
      path: '/kebijakan',
      name: 'policies',
      component: () => import('@/views/PoliciesView.vue'),
      meta: { requiresAuth: true, title: 'Arahan & Kebijakan Wali Kota', permissions: ['policy.view'] },
    },
    {
      path: '/organisasi',
      name: 'organization',
      component: () => import('@/views/OrganizationView.vue'),
      meta: { requiresAuth: true, title: 'Organisasi & Pemetaan Jabatan', permissions: ['organization.view'] },
    },
    {
      path: '/nomenklatur-sipd',
      name: 'sipd-nomenclatures',
      component: () => import('@/views/SipdNomenclatureView.vue'),
      meta: { requiresAuth: true, title: 'Master Nomenklatur SIPD', permissions: ['agency_performance.view'] },
    },
    {
      path: '/analisis',
      name: 'rules',
      component: () => import('@/views/RuleEngineView.vue'),
      meta: { requiresAuth: true, title: 'Analisis & Rekomendasi (Rule-Based)', permissions: ['rule.view', 'finding.clarify'] },
    },
    {
      path: '/integrasi',
      name: 'ingest',
      component: () => import('@/views/IngestView.vue'),
      meta: { requiresAuth: true, title: 'Integrasi Data, Audit & API Publik', permissions: ['ingest.manage'] },
    },
    {
      path: '/manajemen-role',
      name: 'roles',
      component: () => import('@/views/RoleManagementView.vue'),
      meta: { requiresAuth: true, title: 'Manajemen Role & Akses', permissions: ['roles.manage', 'users.manage'] },
    },
    {
      path: '/profil',
      name: 'profile',
      component: () => import('@/views/ProfileView.vue'),
      meta: { requiresAuth: true, title: 'Pengaturan Profil & Tampilan' },
    },
    {
      path: '/:pathMatch(.*)*',
      redirect: '/',
    },
  ],
});

router.beforeEach(async (to) => {
  const auth = useAuthStore();
  if (!auth.initialized) {
    await auth.fetchMe();
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login' };
  }
  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { name: 'dashboard' };
  }
  if (to.meta.requiresAuth && to.meta.permissions && !auth.canAny(to.meta.permissions)) {
    return { name: 'dashboard' };
  }
  return true;
});

export default router;
