<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <SiteLayout>
        <div class="flex justify-center px-4 py-12 sm:py-16">
            <div class="w-full max-w-sm rounded-sm border border-slate-800 bg-slate-900/60 p-6 sm:p-8">
                <div class="mb-6 space-y-2 text-center">
                    <p class="text-xs uppercase tracking-[0.3em] text-slate-400">Holdfast</p>
                    <h1 class="text-2xl font-bold uppercase tracking-wide">{{ title }}</h1>
                    <p class="text-sm text-slate-300">{{ description }}</p>
                </div>
                <slot />
            </div>
        </div>
    </SiteLayout>
</template>
