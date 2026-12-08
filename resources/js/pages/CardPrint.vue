<script setup lang="ts">
import CardFace from '@/components/game/CardFace.vue';
import type { CardDef } from '@/types/game';
import { Head } from '@inertiajs/vue3';

// One card at a fixed 5:7 size on a plain background: what `npm run cards:images` photographs.
defineProps<{ card: CardDef }>();
</script>

<template>
    <Head :title="card.name" />
    <div class="flex min-h-screen items-center justify-center bg-slate-950 p-6">
        <div class="h-[420px] w-[300px]" data-card-print>
            <CardFace :card="card" as="div" size="print" />
        </div>
    </div>
</template>
