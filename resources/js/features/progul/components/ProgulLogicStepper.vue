<script setup lang="ts">
import { computed } from 'vue';
import { CheckCircle2Icon, ChevronRightIcon, CircleDashedIcon } from '@lucide/vue';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { FlagshipProgram } from '@/types/domain';

const { program } = defineProps<{
  program: FlagshipProgram;
}>();

const stages = computed(() => {
  const plans = program.action_plans ?? [];
  const indicators = program.indicators ?? [];
  const hasEvidences = plans.some((p) => (p.evidences?.length ?? 0) > 0);
  const hasOutputAch = indicators
    .filter((i) => i.level === 'output')
    .some((i) => (i.achievements?.length ?? 0) > 0);
  const hasOutcomeAch = indicators
    .filter((i) => i.level === 'outcome')
    .some((i) => (i.achievements?.length ?? 0) > 0);
  const hasImpactIkm = indicators
    .filter((i) => i.level === 'impact')
    .some((i) => (i.achievements?.length ?? 0) > 0);

  return [
    { step: 1, label: 'Nama Progul', done: Boolean(program.name) },
    { step: 2, label: 'Aktivasi', done: program.status === 'active' || program.status === 'completed' },
    { step: 3, label: 'Renaksi', done: plans.length > 0 },
    { step: 4, label: 'Eviden', done: hasEvidences },
    { step: 5, label: 'Output', done: hasOutputAch },
    { step: 6, label: 'Outcome', done: hasOutcomeAch },
    { step: 7, label: 'Dampak IKM', done: hasImpactIkm },
  ];
});

const completedCount = computed(() => stages.value.filter((s) => s.done).length);
const completionPct = computed(() => Math.round((completedCount.value / stages.value.length) * 100));
</script>

<template>
  <Card class="overflow-hidden border-slate-200/80 dark:border-slate-800">
    <CardHeader class="flex flex-row flex-wrap items-center justify-between gap-2 pb-3">
      <div>
        <CardTitle class="text-sm font-semibold">Pipeline Logic Model Monitoring Progul</CardTitle>
        <CardDescription>Rantai verifikasi hulu ke hilir dari pendaftaran hingga dampak yang dirasakan publik</CardDescription>
      </div>
      <Badge variant="outline" class="font-mono text-xs">
        {{ completedCount }} / {{ stages.length }} TAHAP ({{ completionPct }}%)
      </Badge>
    </CardHeader>

    <CardContent class="flex flex-col gap-3">
      <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
        <div
          class="h-full rounded-full bg-gradient-to-r from-cyan-500 via-emerald-500 to-teal-400 transition-all duration-500"
          :style="{ width: `${completionPct}%` }"
        />
      </div>

      <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
        <div
          v-for="(st, idx) in stages"
          :key="st.step"
          class="relative flex items-center justify-between gap-2 rounded-xl border px-3 py-2.5 text-xs transition-all"
          :class="
            st.done
              ? 'border-emerald-500/40 bg-emerald-500/8 font-medium text-foreground shadow-2xs'
              : 'border-dashed bg-muted/20 text-muted-foreground'
          "
        >
          <div class="flex min-w-0 items-center gap-2">
            <CheckCircle2Icon v-if="st.done" class="size-4 shrink-0 text-emerald-600" />
            <CircleDashedIcon v-else class="size-4 shrink-0 text-muted-foreground/60" />
            <div class="flex min-w-0 flex-col">
              <span class="font-mono text-[10px] opacity-70">STEP 0{{ st.step }}</span>
              <span class="truncate">{{ st.label }}</span>
            </div>
          </div>
          <ChevronRightIcon
            v-if="idx < stages.length - 1"
            class="hidden size-3.5 shrink-0 opacity-30 lg:block"
          />
        </div>
      </div>
    </CardContent>
  </Card>
</template>
