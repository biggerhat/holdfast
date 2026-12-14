<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { BreadcrumbItemType } from '@/types';

// the signed-in pages (dashboard, settings) wear the site's own header and footer, like every other page
withDefaults(defineProps<{ breadcrumbs?: BreadcrumbItemType[] }>(), { breadcrumbs: () => [] });
</script>

<template>
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-8">
            <slot />
        </div>
    </SiteLayout>
</template>
