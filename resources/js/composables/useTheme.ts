import { computed, onMounted, shallowRef } from 'vue';

export type ThemeMode = 'light' | 'dark' | 'system';

const STORAGE_KEY = 'ewalikota_theme';

const themeMode = shallowRef<ThemeMode>(loadStoredTheme());
const systemPrefersDark = shallowRef<boolean>(
  typeof window !== 'undefined' ? window.matchMedia('(prefers-color-scheme: dark)').matches : false,
);
let listenerBound = false;

function loadStoredTheme(): ThemeMode {
  if (typeof window === 'undefined') return 'light';
  const saved = window.localStorage.getItem(STORAGE_KEY);
  if (saved === 'light' || saved === 'dark' || saved === 'system') {
    return saved;
  }
  return 'light';
}

function applyDomTheme(mode: ThemeMode): void {
  if (typeof document === 'undefined') return;
  const shouldBeDark = mode === 'dark' || (mode === 'system' && systemPrefersDark.value);
  document.documentElement.classList.toggle('dark', shouldBeDark);
}

export function useTheme() {
  const resolvedTheme = computed<'light' | 'dark'>(() =>
    themeMode.value === 'dark' || (themeMode.value === 'system' && systemPrefersDark.value)
      ? 'dark'
      : 'light',
  );
  const isDark = computed(() => resolvedTheme.value === 'dark');

  function setTheme(mode: ThemeMode): void {
    themeMode.value = mode;
    if (typeof window !== 'undefined') {
      window.localStorage.setItem(STORAGE_KEY, mode);
    }
    applyDomTheme(mode);
  }

  function toggleTheme(): void {
    setTheme(isDark.value ? 'light' : 'dark');
  }

  onMounted(() => {
    applyDomTheme(themeMode.value);
    if (!listenerBound && typeof window !== 'undefined') {
      listenerBound = true;
      const mq = window.matchMedia('(prefers-color-scheme: dark)');
      mq.addEventListener('change', (ev) => {
        systemPrefersDark.value = ev.matches;
        applyDomTheme(themeMode.value);
      });
    }
  });

  return {
    themeMode,
    resolvedTheme,
    isDark,
    setTheme,
    toggleTheme,
  };
}
