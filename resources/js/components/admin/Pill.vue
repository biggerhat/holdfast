<script setup lang="ts">
import { TONE } from '@/lib/admin';

defineProps<{ tone?: string }>();
</script>

<template>
    <span class="inline-block rounded-sm border px-1.5 py-0.5 text-xs font-semibold uppercase tracking-wide" :class="TONE[tone ?? 'info']"
        ><slot
    /></span>
</template>
