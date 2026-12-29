<script setup lang="ts">
import { computed } from 'vue';
import {
  AlertTriangleIcon,
  CheckCircle2Icon,
  ClockIcon,
  FileCheck2Icon,
  ShieldAlertIcon,
} from '@lucide/vue';
import { Badge } from '@/components/ui/badge';

const { status, kind = 'verification' } = defineProps<{
  status: string;
  kind?: 'verification' | 'severity' | 'program';
}>();

const config = computed(() => {
  if (kind === 'severity') {
    switch (status) {
      case 'critical':
        return { label: 'Kritis', variant: 'destructive' as const, icon: ShieldAlertIcon };
      case 'high':
        return { label: 'Tinggi', variant: 'destructive' as const, icon: AlertTriangleIcon };
      case 'medium':
        return { label: 'Sedang', variant: 'secondary' as const, icon: ClockIcon };
      default:
        return { label: 'Rendah', variant: 'outline' as const, icon: ClockIcon };
    }
  }

  if (kind === 'program') {
    switch (status) {
      case 'active':
        return { label: 'Aktif', variant: 'default' as const, icon: CheckCircle2Icon };
      case 'submitted':
        return { label: 'Diajukan', variant: 'secondary' as const, icon: ClockIcon };
      case 'completed':
        return { label: 'Selesai', variant: 'default' as const, icon: CheckCircle2Icon };
      case 'suspended':
        return { label: 'Ditangguhkan', variant: 'destructive' as const, icon: AlertTriangleIcon };
      default:
        return { label: 'Draft', variant: 'outline' as const, icon: ClockIcon };
    }
  }

  switch (status) {
    case 'verified_field':
    case 'sesuai':
    case 'valid':
      return { label: status === 'sesuai' ? 'Sesuai Fakta' : 'Terverifikasi Lapangan', variant: 'default' as const, icon: CheckCircle2Icon };
    case 'verified_doc':
      return { label: 'Terverifikasi Dokumen', variant: 'secondary' as const, icon: FileCheck2Icon };
    case 'needs_clarification':
    case 'sebagian':
      return { label: 'Perlu Klarifikasi', variant: 'outline' as const, icon: AlertTriangleIcon };
    case 'mismatch':
    case 'tidak_sesuai':
    case 'rejected':
      return { label: 'Tidak Sesuai', variant: 'destructive' as const, icon: ShieldAlertIcon };
    default:
      return { label: 'Dilaporkan', variant: 'secondary' as const, icon: ClockIcon };
  }
});
</script>

<template>
  <Badge :variant="config.variant" class="gap-1.5 font-medium">
    <component :is="config.icon" class="size-3.5 shrink-0" />
    <span>{{ config.label }}</span>
  </Badge>
</template>
