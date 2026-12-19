<script setup lang="ts">
import Pager from '@/components/admin/Pager.vue';
import Pill from '@/components/admin/Pill.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { ago } from '@/lib/admin';
import { Head, Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';

defineOptions({ layout: AdminLayout });
const props = defineProps<{
    users: {
        items: {
            id: number;
            name: string;
            email: string;
            is_admin: boolean;
            suspended_at: string | null;
            created_at: string;
            games: number;
            verified: boolean;
        }[];
        page: number;
        last_page: number;
        total: number;
    };
    filters: { q: string; show: string };
}>();
const f = reactive({ ...props.filters });
const apply = () => router.get(route('admin.users'), { q: f.q || undefined, show: f.show || undefined }, { preserveState: true });
const input = 'mt-1 block rounded-sm border border-slate-600 bg-slate-950 px-2 py-1.5 text-slate-100';
</script>

<template>
    <Head title="Accounts · Admin" />
    <PageMeta description="Administration: accounts." />
    <h1 class="text-2xl font-bold text-slate-100">Accounts</h1>
    <form class="mt-4 flex flex-wrap items-end gap-3" data-testid="user-filters" @submit.prevent="apply">
        <label class="text-sm text-slate-200"
            >Name or email
            <input v-model="f.q" type="search" maxlength="60" :class="input" data-testid="user-search" />
        </label>
        <label class="text-sm text-slate-200"
            >Show
            <select v-model="f.show" :class="input" @change="apply">
                <option value="">Everyone</option>
                <option value="admins">Administrators</option>
                <option value="suspended">Suspended</option>
            </select>
        </label>
        <button class="min-h-9 rounded-sm border border-cyan-400 bg-cyan-400/15 px-4 text-sm font-semibold text-cyan-100">Search</button>
    </form>
    <div class="mt-4 overflow-x-auto rounded-sm border border-slate-800">
        <table class="w-full text-left text-sm" data-testid="users">
            <thead class="bg-slate-900 text-slate-300">
                <tr>
                    <th scope="col" class="px-3 py-2">Account</th>
                    <th scope="col" class="px-3 py-2">Joined</th>
                    <th scope="col" class="px-3 py-2 text-right">Games</th>
                    <th scope="col" class="px-3 py-2">Flags</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="u in users.items" :key="u.id" class="border-t border-slate-800">
                    <th scope="row" class="px-3 py-2">
                        <Link :href="route('admin.users.show', u.id)" class="font-semibold text-cyan-200 hover:underline">{{ u.name }}</Link>
                        <span class="block text-xs font-normal text-slate-300">{{ u.email }}</span>
                    </th>
                    <td class="px-3 py-2 text-slate-200">{{ ago(u.created_at) }}</td>
                    <td class="px-3 py-2 text-right text-slate-200">{{ u.games }}</td>
                    <td class="px-3 py-2">
                        <Pill v-if="u.is_admin" tone="warn">admin</Pill>
                        <Pill v-if="u.suspended_at" tone="fail">suspended</Pill>
                        <Pill v-if="!u.verified">unverified</Pill>
                    </td>
                </tr>
                <tr v-if="!users.items.length">
                    <td colspan="4" class="px-3 py-4 text-slate-300">No accounts match.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <Pager :page="users.page" :last-page="users.last_page" :total="users.total" noun="accounts" />
</template>
