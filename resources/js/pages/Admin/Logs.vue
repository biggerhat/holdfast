<script setup lang="ts">
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{ entries: { at: string; level: string; message: string; detail: string }[]; level: string }>();
const level = ref(props.level);
const apply = () => router.get(route('admin.logs'), { level: level.value || undefined }, { preserveState: true });
const TONE: Record<string, string> = { error: 'fail', critical: 'fail', alert: 'fail', emergency: 'fail', warning: 'warn' };
</script>

<template>
    <Head title="Logs · Admin" />
    <PageMeta description="Administration: the application log." />
    <h1 class="text-2xl font-bold text-slate-100">Logs</h1>
    <p class="mt-1 text-sm text-slate-300">The newest entries of the latest Laravel log file, newest first.</p>
    <label class="mt-3 block text-sm text-slate-200"
        >Level
        <select
            v-model="level"
            class="ml-1 rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100"
            data-testid="log-level"
            @change="apply"
        >
            <option value="">All</option>
            <option v-for="l in ['critical', 'error', 'warning', 'info', 'debug']" :key="l" :value="l">{{ l }}</option>
        </select>
    </label>
    <ul class="mt-4 space-y-2" data-testid="log-entries">
        <li v-for="(e, i) in entries" :key="i" class="rounded-sm border border-slate-800 bg-slate-900/60 px-3 py-2 text-sm">
            <p class="flex flex-wrap items-center gap-2">
                <Pill :tone="TONE[e.level] ?? 'info'">{{ e.level }}</Pill>
                <span class="text-xs text-slate-300">{{ e.at }}</span>
            </p>
            <p class="mt-1 break-words text-slate-100">{{ e.message }}</p>
            <details v-if="e.detail" class="mt-1">
                <summary class="cursor-pointer text-xs text-cyan-300">Details</summary>
                <pre class="mt-1 max-h-64 overflow-auto whitespace-pre-wrap text-xs text-slate-300">{{ e.detail }}</pre>
            </details>
        </li>
        <li v-if="!entries.length" class="text-sm text-slate-300">Nothing logged{{ level ? ` at ${level}` : '' }}.</li>
    </ul>
</template>
