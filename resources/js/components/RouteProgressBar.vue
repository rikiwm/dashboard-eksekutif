<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import gsap from 'gsap';
import { MOTION_DURATION, MOTION_EASE, prefersReducedMotion } from '@/lib/motion';

const router = useRouter();
const barRef = ref<HTMLElement | null>(null);

let removeBeforeEach: (() => void) | null = null;
let removeAfterEach: (() => void) | null = null;
let removeOnError: (() => void) | null = null;

function startProgress(): void {
  const bar = barRef.value;
  if (!bar) return;

  gsap.killTweensOf(bar);
  if (prefersReducedMotion()) {
    gsap.set(bar, { autoAlpha: 1, scaleX: 0.85 });
    return;
  }

  gsap.fromTo(
    bar,
    { autoAlpha: 1, scaleX: 0 },
    {
      autoAlpha: 1,
      scaleX: 0.82,
      duration: 0.45,
      ease: MOTION_EASE.smooth,
    },
  );
}

function finishProgress(): void {
  const bar = barRef.value;
  if (!bar) return;

  gsap.killTweensOf(bar);
  if (prefersReducedMotion()) {
    gsap.set(bar, { autoAlpha: 0, scaleX: 0 });
    return;
  }

  gsap
    .timeline()
    .to(bar, {
      scaleX: 1,
      duration: 0.18,
      ease: MOTION_EASE.smooth,
    })
    .to(bar, {
      autoAlpha: 0,
      duration: MOTION_DURATION.fast,
      ease: MOTION_EASE.smooth,
    })
    .set(bar, { scaleX: 0 });
}

onMounted(() => {
  if (barRef.value) {
    gsap.set(barRef.value, { autoAlpha: 0, scaleX: 0 });
  }

  removeBeforeEach = router.beforeEach((to, from) => {
    if (to.fullPath !== from.fullPath) {
      startProgress();
    }
    return true;
  });
  removeAfterEach = router.afterEach(() => {
    finishProgress();
  });
  removeOnError = router.onError(() => {
    finishProgress();
  });
});

onUnmounted(() => {
  removeBeforeEach?.();
  removeAfterEach?.();
  removeOnError?.();
  if (barRef.value) {
    gsap.killTweensOf(barRef.value);
  }
});
</script>

<template>
  <div class="pointer-events-none fixed inset-x-0 top-0 z-50 h-[2.5px] w-full overflow-hidden">
    <div
      ref="barRef"
      class="h-full w-full origin-left bg-gradient-to-r from-primary/50 via-primary to-primary/70 shadow-[0_0_8px_color-mix(in_oklab,var(--primary)_45%,transparent)] opacity-0"
    />
  </div>
</template>
