<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

interface Entry {
    id: string;
    title: string;
    unlocked: boolean;
    text: string | null;
    hint: string;
}
defineProps<{
    archive: { intro: string; signedIn: boolean; unlocked: number; total: number; sections: { id: string; title: string; entries: Entry[] }[] };
}>();
</script>

<template>
    <Head title="The Archive" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-10 px-4 py-10">
            <header class="space-y-4">
                <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">The world of Holdfast</p>
                <h1 class="text-4xl font-bold uppercase tracking-wider">The Archive</h1>
                <p class="text-lg text-slate-200">{{ archive.intro }}</p>
                <p v-if="archive.signedIn" class="text-slate-300" data-testid="archive-count">
                    <span class="hud-num text-cyan-300">{{ archive.unlocked }}</span> of {{ archive.total }} documents found.
                </p>
                <p v-else class="text-slate-300" data-testid="archive-guest">
                    <Link :href="route('login')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200">Log in</Link>
                    or
                    <Link :href="route('register')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200">register</Link>
                    to keep an archive: what you play unlocks it.
                </p>
                <p class="text-sm text-slate-300">
                    New to Moor?
                    <Link :href="route('lore')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200">Start with the story</Link>
                </p>
            </header>

            <section v-for="s in archive.sections" :id="s.id" :key="s.id" class="space-y-3" data-testid="archive-section">
                <h2 class="text-2xl font-bold text-cyan-300">{{ s.title }}</h2>
                <article
                    v-for="e in s.entries"
                    :key="e.id"
                    class="rounded-md border p-4"
                    :class="e.unlocked ? 'border-slate-600 bg-slate-900' : 'border-dashed border-slate-700'"
                    :data-entry="e.id"
                    :data-unlocked="e.unlocked"
                >
                    <h3 class="flex items-center gap-2 font-bold" :class="e.unlocked ? 'text-slate-50' : 'text-slate-300'">
                        <svg v-if="e.unlocked" viewBox="0 0 16 16" class="h-4 w-4 shrink-0 text-cyan-300" aria-hidden="true">
                            <path fill="currentColor" d="M3 1h7l3 3v11H3zm1.5 1.5v11h7V5H9V2.5zM6 7h4v1H6zm0 2h4v1H6zm0 2h3v1H6z" />
                        </svg>
                        <svg v-else viewBox="0 0 16 16" class="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true">
                            <path fill="currentColor" d="M5 7V5a3 3 0 0 1 6 0v2h1v8H4V7zm1.5 0h3V5a1.5 1.5 0 0 0-3 0z" />
                        </svg>
                        {{ e.title }}
                        <span v-if="!e.unlocked" class="sr-only">(locked)</span>
                    </h3>
                    <p v-if="e.unlocked" class="mt-2 text-slate-200">{{ e.text }}</p>
                    <p v-else class="mt-1 text-sm text-slate-400">{{ e.hint }}</p>
                </article>
            </section>
        </div>
    </SiteLayout>
</template>
