<script setup lang="ts">
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{ entries: { date: string; title: string; summary?: string; items: { tag: string; text: string }[] }[] }>();

const TAGS: Record<string, string> = {
    Rules: 'border-cyan-400/40 text-cyan-300',
    Cards: 'border-fuchsia-400/40 text-fuchsia-300',
    Champions: 'border-amber-400/40 text-amber-300',
    Balance: 'border-emerald-400/40 text-emerald-300',
    Screen: 'border-sky-400/40 text-sky-300',
    Art: 'border-rose-400/40 text-rose-300',
};
const pretty = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString(undefined, { year: 'numeric', month: 'long', day: 'numeric' });
</script>

<template>
    <Head title="Updates" />
    <PageMeta :description="'What changed lately in the games of Moor.'" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-10 px-4 py-10">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">Updates</h1>
                <p class="mt-3 text-lg text-slate-300">What has changed in Holdfast lately, newest first.</p>
            </header>

            <article v-for="e in entries" :key="e.date + e.title" class="space-y-3" data-testid="update">
                <p class="hud-num text-sm text-slate-400">{{ pretty(e.date) }}</p>
                <h2 class="text-2xl font-bold text-cyan-300">{{ e.title }}</h2>
                <p v-if="e.summary" class="text-slate-300">{{ e.summary }}</p>
                <ul class="space-y-2">
                    <li v-for="(i, n) in e.items" :key="n" class="flex gap-3 text-slate-200">
                        <span
                            class="mt-0.5 h-fit w-24 shrink-0 rounded-sm border px-2 py-0.5 text-center text-xs uppercase tracking-wide"
                            :class="TAGS[i.tag] ?? 'border-slate-600 text-slate-300'"
                            >{{ i.tag }}</span
                        >
                        <span>{{ i.text }}</span>
                    </li>
                </ul>
            </article>
        </div>
    </SiteLayout>
</template>
