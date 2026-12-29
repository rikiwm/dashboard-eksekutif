export const MOTION_EASE = {
  out: 'power3.out',
  smooth: 'expo.out',
  inOut: 'power2.inOut',
  snappy: 'expo.out',
  spring: 'back.out(1.5)',
} as const;

export const MOTION_DURATION = {
  instant: 0.14,
  fast: 0.28,
  base: 0.62,
  card: 0.64,
  slow: 0.75,
  counter: 1.05,
} as const;

export const MOTION_STAGGER = {
  tight: 0.045,
  card: 0.06,
  section: 0.055,
} as const;

export function prefersReducedMotion(): boolean {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false;
  }
  return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}
