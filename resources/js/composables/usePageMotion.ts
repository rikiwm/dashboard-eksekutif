import { nextTick, onMounted, onUnmounted, type Ref } from 'vue';
import gsap from 'gsap';
import { MOTION_DURATION, MOTION_EASE, MOTION_STAGGER } from '@/lib/motion';

function resolveSectionContainer(el: HTMLElement): HTMLElement {
  if (
    el.children.length === 1 &&
    el.children[0] instanceof HTMLElement &&
    el.children[0].children.length > 1
  ) {
    return el.children[0];
  }
  return el;
}

function isEligibleCardGrid(el: HTMLElement): boolean {
  return (
    el.classList.contains('grid') &&
    el.children.length >= 2 &&
    el.children.length <= 8 &&
    !el.querySelector('.maplibregl-map, canvas')
  );
}

export function usePageMotion(containerRef: Ref<HTMLElement | null>): void {
  let mm: gsap.MatchMedia | null = null;
  let observer: MutationObserver | null = null;
  let rootObserver: MutationObserver | null = null;

  onMounted(async () => {
    const root = containerRef.value;
    if (!root) return;

    await nextTick();

    mm = gsap.matchMedia(root);

    mm.add(
      {
        all: '(min-width: 0px)',
        isReduced: '(prefers-reduced-motion: reduce)',
      },
      (context) => {
        const reduced = Boolean(context.conditions?.isReduced);

      const animateElements = (elements: HTMLElement[]): void => {
        const targets = elements.filter(
          (el) => el.dataset.gsapAnimated !== '1' && !el.hasAttribute('data-no-motion'),
        );
        if (targets.length === 0) return;

        for (const el of targets) {
          el.dataset.gsapAnimated = '1';
        }

        if (reduced) {
          gsap.fromTo(
            targets,
            { autoAlpha: 0 },
            {
              autoAlpha: 1,
              duration: MOTION_DURATION.instant,
              stagger: 0.02,
              clearProps: 'opacity,visibility',
            },
          );
          return;
        }

        const plainSections = targets.filter((el) => !isEligibleCardGrid(el));
        const cardGrids = targets.filter((el) => isEligibleCardGrid(el));

        if (plainSections.length > 0) {
          gsap.fromTo(
            plainSections,
            { autoAlpha: 0, y: 10, willChange: 'transform, opacity' },
            {
              autoAlpha: 1,
              y: 0,
              duration: MOTION_DURATION.base,
              stagger: MOTION_STAGGER.section,
              ease: MOTION_EASE.smooth,
              force3D: true,
              clearProps: 'transform,opacity,visibility,willChange',
            },
          );
        }

        for (const el of cardGrids) {
          const cardChildren = Array.from(el.children).filter(
            (child): child is HTMLElement =>
              child instanceof HTMLElement &&
              child.dataset.gsapAnimated !== '1' &&
              !child.hasAttribute('data-no-motion'),
          );
          if (cardChildren.length === 0) continue;

          for (const child of cardChildren) {
            child.dataset.gsapAnimated = '1';
          }

          gsap.fromTo(
            cardChildren,
            { autoAlpha: 0, y: 12, willChange: 'transform, opacity' },
            {
              autoAlpha: 1,
              y: 0,
              duration: MOTION_DURATION.card,
              stagger: MOTION_STAGGER.card,
              ease: MOTION_EASE.smooth,
              force3D: true,
              clearProps: 'transform,opacity,visibility,willChange',
            },
          );
        }
      };

      const attachSectionObserver = (target: HTMLElement): void => {
        observer?.disconnect();
        observer = new MutationObserver((mutations) => {
          const added: HTMLElement[] = [];
          for (const mutation of mutations) {
            for (const node of mutation.addedNodes) {
              if (node instanceof HTMLElement) {
                added.push(node);
              }
            }
          }
          if (added.length > 0) {
            animateElements(added);
          }
        });
        observer.observe(target, { childList: true });
      };

      const sectionContainer = resolveSectionContainer(root);
      const initialChildren = Array.from(sectionContainer.children).filter(
        (child): child is HTMLElement => child instanceof HTMLElement,
      );
      animateElements(initialChildren);
      attachSectionObserver(sectionContainer);

      if (sectionContainer === root) {
        rootObserver = new MutationObserver(() => {
          const resolved = resolveSectionContainer(root);
          if (resolved !== root) {
            const nested = Array.from(resolved.children).filter(
              (child): child is HTMLElement => child instanceof HTMLElement,
            );
            animateElements(nested);
            attachSectionObserver(resolved);
            rootObserver?.disconnect();
          }
        });
        rootObserver.observe(root, { childList: true });
      }
      },
      root,
    );
  });

  onUnmounted(() => {
    observer?.disconnect();
    rootObserver?.disconnect();
    mm?.revert();
  });
}
