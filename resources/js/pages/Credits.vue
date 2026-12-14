<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head } from '@inertiajs/vue3';

defineProps<{
    source: string;
    license: string;
    cardCount: number;
    unitCount: number;
    traitCount: number;
    itemCount: number;
    authors: { id: string; name: string; url: string; license: string; icons: number }[];
}>();
</script>

<template>
    <Head title="Credits" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-8 px-4 py-10">
            <header>
                <h1 class="text-4xl font-bold uppercase tracking-wider">Credits</h1>
                <p class="mt-3 text-lg text-slate-300">Holdfast is built on other people's generous work. Thank you.</p>
            </header>

            <section class="space-y-3">
                <h2 class="text-2xl font-bold text-cyan-300">Card, unit, trait and item icons</h2>
                <p class="leading-relaxed text-slate-300">
                    The picture on each of the {{ cardCount }} cards and each of the {{ unitCount }} Gauntlet units, and the mark of each of the
                    {{ traitCount }} traits and {{ itemCount }} items, is an icon from
                    <a :href="source" class="text-cyan-300 underline" rel="noopener" target="_blank">game-icons.net</a>, shown in the card's or the
                    team's colour. They are released under the
                    <a :href="license" class="text-cyan-300 underline" rel="noopener" target="_blank">Creative Commons Attribution 3.0</a>
                    licence (a few under CC0), and we have only recoloured them. Icons made by:
                </p>
                <ul class="grid gap-x-6 gap-y-1 sm:grid-cols-2">
                    <li v-for="a in authors" :key="a.id" class="text-slate-300">
                        <a :href="a.url" class="font-semibold text-slate-100 underline" rel="noopener" target="_blank">{{ a.name }}</a>
                        <span class="text-sm text-slate-400"> · {{ a.icons }} {{ a.icons === 1 ? 'icon' : 'icons' }} · {{ a.license }}</span>
                    </li>
                </ul>
            </section>
        </div>
    </SiteLayout>
</template>
