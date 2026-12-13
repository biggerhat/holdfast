<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

interface Section {
    id: string;
    title: string;
    paragraphs?: string[];
    entries?: { name: string; text: string }[];
}
defineProps<{ lore: { intro: string; sections: Section[] } }>();
</script>

<template>
    <Head title="Lore" />
    <SiteLayout>
        <div class="mx-auto max-w-3xl space-y-12 px-4 py-10">
            <header class="space-y-4">
                <p class="text-sm uppercase tracking-[0.3em] text-cyan-300">The world of Holdfast</p>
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
                <h2 class="text-2xl font-bold text-cyan-300">{{ s.title }}</h2>
                <p v-for="(p, i) in s.paragraphs ?? []" :key="i" class="text-slate-200">{{ p }}</p>
                <dl v-if="s.entries?.length" class="space-y-3">
                    <div v-for="e in s.entries" :key="e.name" class="border-l-2 border-slate-700 pl-4">
                        <dt class="font-bold text-slate-50">{{ e.name }}</dt>
                        <dd class="text-slate-300">{{ e.text }}</dd>
                    </div>
                </dl>
                <p v-if="s.id === 'powers'">
                    <Link :href="route('characters')" class="text-cyan-300 underline underline-offset-4 hover:text-cyan-200"
                        >Meet the Champions, Coaches and Sponsors</Link
                    >
                </p>
            </section>
        </div>
    </SiteLayout>
</template>
