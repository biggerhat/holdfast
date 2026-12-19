<script setup lang="ts">
import ConfirmButton from '@/components/admin/ConfirmButton.vue';
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { ago } from '@/lib/admin';
import { Head, router, useForm } from '@inertiajs/vue3';

defineOptions({ layout: AdminLayout });
const props = defineProps<{
    health: { id: string; label: string; status: string; detail: string }[];
    live: {
        rooms: number;
        connections: number;
        arena_rooms: number;
        delve_rooms: number;
        tick_avg_ms: number;
        tick_p99_ms: number;
        tick_max_ms: number;
        budget_ms: number;
        kb_sent: number;
        started: number;
    } | null;
    failed: { uuid: string; queue: string; job: string; failed_at: string; error: string }[];
    failed_total: number;
    announcement: { message: string; level: string; enabled: boolean };
}>();
const form = useForm({ ...props.announcement });
const save = () => form.post(route('admin.system.announce'), { preserveScroll: true });
const retry = (uuid: string) => router.post(route('admin.system.retry', uuid), {}, { preserveScroll: true });
const forget = (uuid: string) => router.delete(route('admin.system.forget', uuid), { preserveScroll: true });
const retryAll = () => router.post(route('admin.system.retry-all'), {}, { preserveScroll: true });
const input = 'mt-1 block w-full rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100';
</script>

<template>
    <Head title="System · Admin" />
    <PageMeta description="Administration: system health." />
    <h1 class="text-2xl font-bold text-slate-100">System</h1>

    <section class="mt-4" aria-labelledby="health">
        <h2 id="health" class="text-sm font-bold uppercase tracking-wider text-slate-300">Health</h2>
        <ul class="mt-2 divide-y divide-slate-800 rounded-sm border border-slate-800" data-testid="health">
            <li v-for="c in health" :key="c.id" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2 text-sm" :data-check="c.id">
                <Pill :tone="c.status">{{ c.status }}</Pill>
                <span class="font-semibold text-slate-100 sm:w-56">{{ c.label }}</span>
                <span class="min-w-0 flex-1 text-slate-300">{{ c.detail }}</span>
            </li>
        </ul>
    </section>

    <section v-if="live" class="mt-6" aria-labelledby="live">
        <h2 id="live" class="text-sm font-bold uppercase tracking-wider text-slate-300">Live game server</h2>
        <dl class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3" data-testid="live">
            <div>
                <dt class="mr-1 inline text-slate-300">Up for:</dt>
                <dd class="inline text-slate-100">{{ ago(new Date(live.started * 1000).toISOString()).replace(' ago', '') }}</dd>
            </div>
            <div>
                <dt class="mr-1 inline text-slate-300">Connections:</dt>
                <dd class="inline text-slate-100">{{ live.connections }}</dd>
            </div>
            <div>
                <dt class="mr-1 inline text-slate-300">Rooms:</dt>
                <dd class="inline text-slate-100">{{ live.rooms }} ({{ live.arena_rooms }} arena, {{ live.delve_rooms }} Delve)</dd>
            </div>
            <div>
                <dt class="mr-1 inline text-slate-300">Tick:</dt>
                <dd class="inline text-slate-100">
                    avg {{ live.tick_avg_ms }} · p99 {{ live.tick_p99_ms }} · max {{ live.tick_max_ms }} ms of {{ live.budget_ms }}
                </dd>
            </div>
            <div>
                <dt class="mr-1 inline text-slate-300">Sent, last window:</dt>
                <dd class="inline text-slate-100">{{ live.kb_sent }} kB</dd>
            </div>
        </dl>
    </section>

    <section class="mt-6" aria-labelledby="banner">
        <h2 id="banner" class="text-sm font-bold uppercase tracking-wider text-slate-300">Site banner</h2>
        <p class="mt-1 text-sm text-slate-300">Shown to every visitor under the header (planned downtime, a known problem).</p>
        <form class="mt-2 max-w-xl space-y-3" data-testid="banner-form" @submit.prevent="save">
            <label class="block text-sm text-slate-200"
                >Message
                <textarea v-model="form.message" rows="2" maxlength="280" :class="input" data-testid="banner-message"></textarea>
                <span v-if="form.errors.message" class="text-rose-300">{{ form.errors.message }}</span>
            </label>
            <div class="flex flex-wrap items-center gap-4 text-sm text-slate-200">
                <label
                    >Tone
                    <select v-model="form.level" class="ml-1 rounded-sm border border-slate-600 bg-slate-950 px-2 py-1">
                        <option value="info">Information</option>
                        <option value="warning">Warning</option>
                    </select>
                </label>
                <label class="flex items-center gap-2"><input v-model="form.enabled" type="checkbox" data-testid="banner-enabled" /> Show it</label>
                <button
                    class="min-h-9 rounded-sm border border-cyan-400 bg-cyan-400/15 px-4 font-semibold text-cyan-100"
                    :disabled="form.processing"
                    data-testid="banner-save"
                >
                    Save
                </button>
            </div>
        </form>
    </section>

    <section class="mt-6" aria-labelledby="failed">
        <div class="flex items-center justify-between">
            <h2 id="failed" class="text-sm font-bold uppercase tracking-wider text-slate-300">Failed jobs ({{ failed_total }})</h2>
            <ConfirmButton
                v-if="failed_total"
                label="Retry all"
                title="Retry every failed job?"
                body="They go back on the queue and run again."
                testid="retry-all"
                @confirm="retryAll"
            />
        </div>
        <ul class="mt-2 space-y-2" data-testid="failed">
            <li v-for="j in failed" :key="j.uuid" class="rounded-sm border border-slate-800 bg-slate-900/60 px-3 py-2 text-sm">
                <p class="font-semibold text-slate-100">
                    {{ j.job }} <span class="font-normal text-slate-300">· {{ j.queue }} · {{ ago(j.failed_at.replace(' ', 'T')) }}</span>
                </p>
                <p class="break-words text-slate-300">{{ j.error }}</p>
                <div class="mt-2 flex gap-2">
                    <button
                        class="min-h-8 rounded-sm border border-slate-500 px-3 text-xs font-semibold text-slate-100 hover:bg-slate-800"
                        @click="retry(j.uuid)"
                    >
                        Retry
                    </button>
                    <ConfirmButton label="Delete" title="Delete this failed job?" body="It will not run again." danger @confirm="forget(j.uuid)" />
                </div>
            </li>
            <li v-if="!failed.length" class="text-sm text-slate-300">None.</li>
        </ul>
    </section>
</template>
