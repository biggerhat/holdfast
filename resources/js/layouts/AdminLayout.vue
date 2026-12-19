<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import type { SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// every admin page wears the site's header and footer, plus this strip of admin sections
const page = usePage<SharedData>();
const flash = computed(() => page.props.flash?.status ?? null);
const here = (name: string) => page.url !== null && !!route().current(name);
const SECTIONS = [
    { name: 'admin.index', label: 'Overview' },
    { name: 'admin.games', label: 'Games' },
    { name: 'admin.users', label: 'Accounts' },
    { name: 'admin.system', label: 'System' },
    { name: 'admin.logs', label: 'Logs' },
    { name: 'admin.audit', label: 'Audit' },
];
const active = (name: string) => (name === 'admin.index' ? here(name) : here(name) || here(`${name}.*`));
</script>

<template>
    <SiteLayout>
        <div class="mx-auto max-w-6xl px-4 py-6">
            <nav class="mb-5 flex flex-wrap gap-1 border-b border-slate-800 pb-2" aria-label="Admin sections" data-testid="admin-nav">
                <Link
                    v-for="s in SECTIONS"
                    :key="s.name"
                    :href="route(s.name)"
                    class="rounded-sm px-3 py-1.5 text-sm font-semibold uppercase tracking-wide"
                    :class="active(s.name) ? 'bg-amber-400/15 text-amber-200' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                    :aria-current="active(s.name) ? 'page' : undefined"
                    >{{ s.label }}</Link
                >
            </nav>
            <p
                v-if="flash"
                class="mb-4 rounded-sm border border-emerald-500/50 bg-emerald-950/50 px-3 py-2 text-sm text-emerald-100"
                role="status"
                data-testid="admin-flash"
            >
                {{ flash }}
            </p>
            <slot />
        </div>
    </SiteLayout>
</template>
