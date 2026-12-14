<script setup lang="ts">
import ChampionPortrait from '@/components/game/ChampionPortrait.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

interface Section {
    id: string;
    title: string;
    paragraphs?: string[];
    entries?: { name: string; text: string }[];
}
defineProps<{ lore: { intro: string; sections: Section[] }; champions: { id: string; name: string; archetype: string | null }[] }>();
</script>

<template>
    <Head title="The story of Moor" />
    <PageMeta :description="lore.intro" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-12 px-4 py-10">
            <header class="space-y-4">
                <p class="text-sm uppercase tracking-[0.3em] text-slate-400">The world of the games</p>
                <h1 class="text-4xl font-bold uppercase tracking-wider">Moor</h1>
                <p class="text-lg text-slate-200" data-testid="lore-intro">{{ lore.intro }}</p>
                <p class="text-slate-300">
                    Play to find more:
                    <Link :href="route('archive')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200">the Archive</Link>
                    unlocks documents from the Claims Office, the sponsors and GEN's vaults.
                </p>
                <nav aria-label="On this page" class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <a
                        v-for="s in lore.sections"
                        :key="s.id"
                        :href="`#${s.id}`"
                        class="text-slate-300 underline-offset-4 hover:text-cyan-300 hover:underline"
                        >{{ s.title }}</a
                    >
                </nav>
            </header>

            <section v-for="s in lore.sections" :id="s.id" :key="s.id" class="scroll-mt-20 space-y-4" data-testid="lore-section">
                <h2 class="text-2xl font-bold text-slate-50">{{ s.title }}</h2>
                <p v-for="(p, i) in s.paragraphs ?? []" :key="i" class="text-slate-200">{{ p }}</p>
                <dl v-if="s.entries?.length" class="space-y-3">
                    <div v-for="e in s.entries" :key="e.name" class="border-l-2 border-slate-700 pl-4">
                        <dt class="font-bold text-slate-50">{{ e.name }}</dt>
                        <dd class="text-slate-300">{{ e.text }}</dd>
                    </div>
                </dl>
                <div v-if="s.id === 'powers'" class="rounded-sm border border-slate-800 bg-slate-900/60 p-4" data-testid="lore-cast">
                    <p class="text-xs uppercase tracking-widest text-slate-400">The Champions</p>
                    <ul class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <li v-for="c in champions" :key="c.id">
                            <Link :href="route('characters.show', c.id)" class="group flex flex-col items-center gap-1 text-center">
                                <ChampionPortrait :id="c.id" :size="64" class="rounded-sm" />
                                <span class="text-sm font-semibold group-hover:underline">{{ c.name }}</span>
                                <span class="text-xs text-slate-400">{{ c.archetype }}</span>
                            </Link>
                        </li>
                    </ul>
                    <Link :href="route('characters')" class="mt-3 inline-block text-sm text-slate-200 underline underline-offset-4"
                        >All characters, with the Coaches and Sponsors</Link
                    >
                </div>
            </section>
        </div>
    </SiteLayout>
</template>
