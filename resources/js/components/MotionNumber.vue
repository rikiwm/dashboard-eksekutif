<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import gsap from 'gsap';
import { MOTION_DURATION, MOTION_EASE, prefersReducedMotion } from '@/lib/motion';

const props = withDefaults(
  defineProps<{
    value: number;
    decimals?: number;
    prefix?: string;
    suffix?: string;
    duration?: number;
  }>(),
  {
    decimals: 0,
    prefix: '',
    suffix: '',
    duration: MOTION_DURATION.counter,
  },
);

const rootRef = ref<HTMLElement | null>(null);
const displayValue = ref(0);
const proxy = { val: 0 };
let ctx: gsap.Context | null = null;

function sanitize(raw: number): number {
  return Number.isFinite(raw) ? raw : 0;
}

function animateTo(targetRaw: number, isInitial = false): void {
  const target = sanitize(targetRaw);
  if (prefersReducedMotion()) {
    proxy.val = target;
    displayValue.value = target;
    return;
  }

  if (isInitial) {
    proxy.val = 0;
    displayValue.value = 0;
  }

  ctx?.add(() => {
    gsap.to(proxy, {
      val: target,
      duration: props.duration,
      ease: MOTION_EASE.smooth,
      overwrite: true,
      onUpdate: () => {
        displayValue.value = proxy.val;
      },
    });
  });
}

onMounted(() => {
  ctx = gsap.context(() => {}, rootRef.value ?? undefined);
  animateTo(props.value, true);
});

watch(
  () => props.value,
  (nextVal) => {
    animateTo(nextVal, false);
  },
);

onUnmounted(() => {
  ctx?.revert();
});

const formatted = computed(() => {
  const num = sanitize(displayValue.value).toFixed(props.decimals);
  return `${props.prefix}${num}${props.suffix}`;
});
</script>

<template>
  <span ref="rootRef" class="tabular-nums">{{ formatted }}</span>
</template>
