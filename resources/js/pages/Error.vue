<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { GAMES } from '@/lib/games';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{ status: number }>();
const text = computed(
    () =>
        ({
            403: { title: 'Not yours to open', body: 'This page belongs to someone else: a game you have no seat in, or an account page.' },
            404: {
                title: 'Nothing here',
                body: 'No page, game or Champion by that name. It may have been a link from an older version of the site.',
            },
            500: { title: 'Something broke', body: 'The server tripped over this one. Try again in a moment; your games are saved.' },
            503: { title: 'Back shortly', body: 'The site is being updated. Your games are saved and will be here when it returns.' },
        })[props.status] ?? { title: 'Something went wrong', body: 'Try again in a moment.' },
);
</script>

<template>
    <Head :title="text.title" />
    <SiteLayout>
        <div class="mx-auto max-w-2xl px-4 py-20 text-center" data-testid="error-page">
            <p class="text-sm uppercase tracking-[0.3em] text-slate-400">Error {{ status }}</p>
            <h1 class="mt-2 text-4xl font-bold uppercase tracking-wide">{{ text.title }}</h1>
            <p class="mt-4 text-lg text-slate-300">{{ text.body }}</p>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                <Link
                    href="/"
                    class="min-h-11 rounded-sm border border-slate-200 bg-slate-100/10 px-5 py-2.5 font-semibold uppercase tracking-wide text-slate-50 hover:bg-slate-100/20"
                    >The front door</Link
                >
                <Link
                    v-for="g in GAMES"
                    :key="g.key"
                    :href="route(g.landing)"
                    class="min-h-11 rounded-sm border px-4 py-2.5 uppercase tracking-wide"
                    :class="g.accent.button"
                    >{{ g.name }}</Link
                >
            </div>
        </div>
    </SiteLayout>
</template>
