<script setup lang="ts">
import { computed, reactive, shallowRef } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldGroup, FieldLabel } from '@/components/ui/field';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { api } from '@/lib/api';
import type { FlagshipProgram } from '@/types/domain';

const open = defineModel<boolean>('open', { required: true });

const { program } = defineProps<{
  program: FlagshipProgram;
}>();

const emit = defineEmits<{
  updated: [];
}>();

const saving = shallowRef(false);
const form = reactive({
  status: 'active',
  note: '',
});

const allowedTargets = computed(() => {
  switch (program.status) {
    case 'draft':
      return [
        { value: 'submitted', label: 'Ajukan Aktivasi (Submitted)' },
        { value: 'active', label: 'Aktivasi Langsung (Active & Kunci Baseline)' },
      ];
    case 'submitted':
      return [
        { value: 'active', label: 'Aktivasi (Active & Kunci Baseline)' },
        { value: 'draft', label: 'Kembalikan ke Draft' },
      ];
    case 'active':
      return [
        { value: 'suspended', label: 'Tangguhkan (Suspended)' },
        { value: 'completed', label: 'Tandai Selesai (Completed)' },
      ];
    case 'suspended':
      return [{ value: 'active', label: 'Aktifkan Kembali (Active)' }];
    default:
      return [];
  }
});

async function submitActivation(): Promise<void> {
  saving.value = true;
  try {
    await api.post(`/progul/${program.id}/activation`, form);
    toast.success(`Status Progul berhasil diubah ke '${form.status}'.`);
    open.value = false;
    emit('updated');
  } catch {
    toast.error('Gagal mengubah status aktivasi. Periksa izin progul.activate.');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <Dialog v-model:open="open">
    <DialogContent>
      <DialogHeader>
        <DialogTitle>Siklus Aktivasi Progul</DialogTitle>
        <DialogDescription>
          Saat Progul diaktivasi, seluruh target v1 dikunci sebagai baseline tahunan dan dicatat di audit log.
        </DialogDescription>
      </DialogHeader>
      <form class="flex flex-col gap-4" @submit.prevent="submitActivation">
        <FieldGroup>
          <Field>
            <FieldLabel for="act-status">Transisi Status Baru</FieldLabel>
            <Select v-model="form.status">
              <SelectTrigger id="act-status"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectGroup>
                  <SelectItem v-for="opt in allowedTargets" :key="opt.value" :value="opt.value">
                    {{ opt.label }}
                  </SelectItem>
                </SelectGroup>
              </SelectContent>
            </Select>
          </Field>
          <Field>
            <FieldLabel for="act-note">Catatan Aktivasi / Arahan</FieldLabel>
            <Textarea id="act-note" v-model="form.note" rows="3" placeholder="Catatan otoritas aktivasi..." />
          </Field>
        </FieldGroup>
        <DialogFooter>
          <Button type="submit" :disabled="saving || allowedTargets.length === 0">Simpan Status</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
