<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

// a page's own description, for search results and link previews (app.blade.php has the site's default)
defineProps<{ description: string }>();
</script>

<template>
    <Head>
        <meta head-key="description" name="description" :content="description" />
        <meta head-key="og:description" property="og:description" :content="description" />
    </Head>
</template>
