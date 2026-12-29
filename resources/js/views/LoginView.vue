<script setup lang="ts">
import { onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import { useRouter } from 'vue-router';
import gsap from 'gsap';
import { ShieldCheckIcon } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card';
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { MOTION_DURATION, MOTION_EASE, MOTION_STAGGER, prefersReducedMotion } from '@/lib/motion';
import { useAuthStore } from '@/stores/auth';

const router = useRouter();
const auth = useAuthStore();

const loginPageRef = ref<HTMLElement | null>(null);
const loginCardRef = ref<HTMLElement | null>(null);
let loginMm: gsap.MatchMedia | null = null;

onMounted(() => {
  const root = loginPageRef.value;
  if (!root) return;

  loginMm = gsap.matchMedia(root);
  loginMm.add(
    {
      all: '(min-width: 0px)',
      isReduced: '(prefers-reduced-motion: reduce)',
    },
    (context) => {
      if (context.conditions?.isReduced) {
        gsap.fromTo(
          '.login-card',
          { autoAlpha: 0 },
          { autoAlpha: 1, duration: MOTION_DURATION.instant, clearProps: 'opacity,visibility' },
        );
        return;
      }

    const tl = gsap.timeline();
    tl.fromTo(
      '.login-card',
      { y: 20, autoAlpha: 0 },
      {
        y: 0,
        autoAlpha: 1,
        duration: 0.5,
        ease: MOTION_EASE.out,
        clearProps: 'transform,opacity,visibility',
      },
    )
      .fromTo(
        '.login-emblem',
        { scale: 0.72, rotation: -8, autoAlpha: 0 },
        {
          scale: 1,
          rotation: 0,
          autoAlpha: 1,
          duration: 0.48,
          ease: 'back.out(1.7)',
          clearProps: 'transform,opacity,visibility',
        },
        '-=0.3',
      )
      .fromTo(
        '.login-stagger',
        { y: 10, autoAlpha: 0 },
        {
          y: 0,
          autoAlpha: 1,
          duration: 0.34,
          stagger: MOTION_STAGGER.tight,
          ease: MOTION_EASE.out,
          clearProps: 'transform,opacity,visibility',
        },
        '-=0.28',
      );
    },
    root,
  );
});

onUnmounted(() => {
  loginMm?.revert();
});

const appEnv = (document.querySelector('meta[name="app-env"]')?.getAttribute('content') ?? '').toLowerCase();
const showDemoAccounts = ['local', 'development', 'dev'].includes(appEnv);

const email = shallowRef(showDemoAccounts ? 'walikota@padang.go.id' : '');
const password = shallowRef(showDemoAccounts ? 'password' : '');
const errorMessage = shallowRef<string | null>(null);

watch(errorMessage, (msg) => {
  if (msg && loginCardRef.value && !prefersReducedMotion()) {
    gsap
      .timeline()
      .to(loginCardRef.value, { x: -7, duration: 0.06, ease: 'power1.inOut' })
      .to(loginCardRef.value, { x: 7, duration: 0.06, ease: 'power1.inOut' })
      .to(loginCardRef.value, { x: -5, duration: 0.06, ease: 'power1.inOut' })
      .to(loginCardRef.value, { x: 5, duration: 0.06, ease: 'power1.inOut' })
      .to(loginCardRef.value, { x: 0, duration: 0.06, ease: 'power1.out', clearProps: 'transform' });
  }
});

const demoAccounts = [
  { label: 'Developer (Full)', email: 'developer@padang.go.id' },
  { label: 'Wali Kota', email: 'walikota@padang.go.id' },
  { label: 'Admin Bappeda', email: 'bappeda@padang.go.id' },
  { label: 'Tim Khusus', email: 'timkhusus@padang.go.id' },
  { label: 'Operator PUPR', email: 'pupr@padang.go.id' },
];

async function submitLogin(): Promise<void> {
  errorMessage.value = null;
  try {
    await auth.login(email.value, password.value);
    toast.success(`Selamat datang, ${auth.user?.name}`);
    await router.push('/');
  } catch {
    errorMessage.value = 'Email atau kata sandi tidak sesuai.';
    toast.error('Gagal masuk ke sistem.');
  }
}

function selectDemo(demoEmail: string): void {
  email.value = demoEmail;
  password.value = 'password';
}
</script>

<template>
  <div ref="loginPageRef" class="neu-canvas flex min-h-svh flex-col items-center justify-center p-6">
    <div ref="loginCardRef" class="login-card w-full max-w-md">
      <Card class="w-full">
        <CardHeader class="text-center">
          <div class="login-emblem mx-auto mb-2 flex size-12 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-md">
            <ShieldCheckIcon class="size-6" />
          </div>
          <CardTitle class="login-stagger text-xl">Dashboard Eksekutif</CardTitle>
          <CardDescription class="login-stagger">
            Kota Padang · Sistem Monitoring &amp; Verifikasi Fakta Lapangan
          </CardDescription>
        </CardHeader>

        <CardContent>
          <form class="flex flex-col gap-5" @submit.prevent="submitLogin">
            <FieldGroup>
              <Field class="login-stagger" :data-invalid="!!errorMessage">
              <FieldLabel for="email">Email Instansi</FieldLabel>
              <Input
                id="email"
                v-model="email"
                type="email"
                placeholder="walikota@padang.go.id"
                :aria-invalid="!!errorMessage"
                required
              />
            </Field>

            <Field class="login-stagger" :data-invalid="!!errorMessage">
              <FieldLabel for="password">Kata Sandi</FieldLabel>
              <Input
                id="password"
                v-model="password"
                type="password"
                :aria-invalid="!!errorMessage"
                required
              />
              <FieldError v-if="errorMessage">{{ errorMessage }}</FieldError>
            </Field>
          </FieldGroup>

          <Button type="submit" class="login-stagger w-full" :disabled="auth.loading">
            <Spinner v-if="auth.loading" data-icon="inline-start" />
            <span>{{ auth.loading ? 'Memverifikasi...' : 'Masuk ke Dashboard' }}</span>
          </Button>
        </form>
      </CardContent>

      <CardFooter v-if="showDemoAccounts" class="login-stagger flex flex-col gap-3">
        <Separator />
        <p class="text-xs text-muted-foreground">Akses cepat akun demo (password: <code>password</code>):</p>
        <div class="grid w-full grid-cols-2 gap-2">
          <Button
            v-for="acc in demoAccounts"
            :key="acc.email"
            type="button"
            variant="outline"
            size="sm"
            @click="selectDemo(acc.email)"
          >
            {{ acc.label }}
          </Button>
        </div>
      </CardFooter>
      </Card>
    </div>
  </div>
</template>
