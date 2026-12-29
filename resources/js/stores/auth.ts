import { defineStore } from 'pinia';
import { computed, ref, shallowRef } from 'vue';
import { api, getStoredToken, setStoredToken } from '@/lib/api';
import type { ApiEnvelope, AuthUser } from '@/types/domain';

export const useAuthStore = defineStore('auth', () => {
  const user = ref<AuthUser | null>(null);
  const initialized = shallowRef(false);
  const loading = shallowRef(false);

  const isAuthenticated = computed(() => user.value !== null);
  const isDeveloper = computed(() => user.value?.roles.includes('developer') ?? false);
  const primaryRole = computed(() => user.value?.roles[0] ?? 'guest');

  function can(permission: string): boolean {
    if (isDeveloper.value) return true;
    return user.value?.permissions.includes(permission) ?? false;
  }

  function canAny(permissions: string[]): boolean {
    if (permissions.length === 0) return true;
    return permissions.some((perm) => can(perm));
  }

  async function fetchMe(): Promise<void> {
    const token = getStoredToken();
    if (!token) {
      user.value = null;
      initialized.value = true;
      return;
    }

    try {
      const { data } = await api.get<ApiEnvelope<AuthUser>>('/auth/me');
      user.value = data.data;
    } catch {
      setStoredToken(null);
      user.value = null;
    } finally {
      initialized.value = true;
    }
  }

  async function login(email: string, password: string): Promise<void> {
    loading.value = true;
    try {
      const { data } = await api.post<ApiEnvelope<{ token: string; user: AuthUser }>>('/auth/login', {
        email,
        password,
      });
      setStoredToken(data.data.token);
      user.value = data.data.user;
      initialized.value = true;
    } finally {
      loading.value = false;
    }
  }

  async function logout(): Promise<void> {
    try {
      await api.post('/auth/logout');
    } finally {
      setStoredToken(null);
      user.value = null;
    }
  }

  async function updateProfile(payload: { name: string; email: string }): Promise<void> {
    const { data } = await api.patch<ApiEnvelope<AuthUser>>('/auth/profile', payload);
    user.value = data.data;
  }

  async function changePassword(payload: {
    current_password: string;
    password: string;
    password_confirmation: string;
  }): Promise<void> {
    await api.patch('/auth/password', payload);
  }

  return {
    user,
    initialized,
    loading,
    isAuthenticated,
    isDeveloper,
    primaryRole,
    can,
    canAny,
    fetchMe,
    login,
    logout,
    updateProfile,
    changePassword,
  };
});
