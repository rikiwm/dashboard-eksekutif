<script setup lang="ts">
import 'vue-sonner/style.css';
import RouteProgressBar from '@/components/RouteProgressBar.vue';
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
  <RouteProgressBar />
  <RouterView />
  <Toaster position="top-right" rich-colors />
</template>
