<script setup lang="ts">
import ConfirmButton from '@/components/admin/ConfirmButton.vue';
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { ago, stamp } from '@/lib/admin';
import { Head, Link, router } from '@inertiajs/vue3';

defineOptions({ layout: AdminLayout });
const props = defineProps<{
    person: {
        id: number;
        name: string;
        email: string;
        is_admin: boolean;
        suspended_at: string | null;
        created_at: string;
        verified: boolean;
        rating: number;
        rated_games: number;
        rated_wins: number;
        games: number;
    };
    recent: { uuid: string; type: string; status: string; mode: string; as: string; updated_at: string }[];
    online: boolean;
    me: number;
}>();
const self = props.me === props.person.id;
const post = (name: string, data: Record<string, boolean> = {}) => router.post(route(name, props.person.id), data, { preserveScroll: true });
</script>

<template>
    <Head :title="`${person.name} · Admin`" />
    <PageMeta description="Administration: one account." />
    <p class="text-sm"><Link :href="route('admin.users')" class="text-cyan-300 hover:underline">← Accounts</Link></p>
    <h1 class="mt-1 text-2xl font-bold text-slate-100">
        {{ person.name }}
        <Pill v-if="person.is_admin" tone="warn">admin</Pill> <Pill v-if="person.suspended_at" tone="fail">suspended</Pill>
        <Pill v-if="online" tone="ok">online</Pill>
    </h1>
    <p class="text-sm text-slate-300">{{ person.email }}{{ person.verified ? '' : ' (not verified)' }}</p>

    <dl class="mt-4 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div>
            <dt class="mr-1 inline text-slate-300">Joined:</dt>
            <dd class="inline text-slate-100">{{ stamp(person.created_at) }}</dd>
        </div>
        <div>
            <dt class="mr-1 inline text-slate-300">Games played:</dt>
            <dd class="inline text-slate-100">{{ person.games }}</dd>
        </div>
        <div>
            <dt class="mr-1 inline text-slate-300">Rating:</dt>
            <dd class="inline text-slate-100">{{ person.rating }} ({{ person.rated_wins }} won of {{ person.rated_games }} rated)</dd>
        </div>
        <div v-if="person.suspended_at">
            <dt class="mr-1 inline text-slate-300">Suspended:</dt>
            <dd class="inline text-slate-100">{{ stamp(person.suspended_at) }}</dd>
        </div>
    </dl>

    <div class="mt-4 flex flex-wrap items-center gap-2" data-testid="user-actions">
        <template v-if="!self">
            <ConfirmButton
                v-if="!person.suspended_at"
                label="Suspend"
                title="Suspend this account?"
                body="They are signed out everywhere now and cannot sign in until you lift it. Games they are in stay as they are."
                danger
                testid="user-suspend"
                @confirm="post('admin.users.suspend')"
            />
            <ConfirmButton
                v-else
                label="Lift suspension"
                title="Lift the suspension?"
                body="They can sign in again."
                testid="user-restore"
                @confirm="post('admin.users.restore')"
            />
            <ConfirmButton
                v-if="!person.is_admin"
                label="Make administrator"
                title="Make an administrator?"
                body="They get every page and action of this section."
                testid="user-grant"
                @confirm="post('admin.users.admin', { admin: true })"
            />
            <ConfirmButton
                v-else
                label="Remove administrator"
                title="Remove admin access?"
                body="They lose this section straight away."
                danger
                testid="user-revoke"
                @confirm="post('admin.users.admin', { admin: false })"
            />
        </template>
        <p v-else class="text-sm text-slate-300">This is you: you cannot suspend yourself or change your own access.</p>
        <Link
            :href="route('players.show', person.id)"
            class="inline-flex min-h-9 items-center rounded-sm border border-slate-500 px-3 text-sm font-semibold text-slate-100 hover:bg-slate-800"
            >Public page</Link
        >
    </div>

    <section class="mt-6" aria-labelledby="recent">
        <h2 id="recent" class="text-sm font-bold uppercase tracking-wider text-slate-300">Recent games</h2>
        <ul class="mt-2 space-y-1 text-sm" data-testid="recent">
            <li v-for="g in recent" :key="g.uuid" class="flex flex-wrap items-center gap-2">
                <Link :href="route('admin.games.show', g.uuid)" class="text-cyan-200 hover:underline">{{ g.type }}</Link>
                <Pill>{{ g.status }}</Pill>
                <span class="text-slate-300">as {{ g.as }} · {{ ago(g.updated_at) }}</span>
            </li>
            <li v-if="!recent.length" class="text-slate-300">None.</li>
        </ul>
    </section>
</template>
