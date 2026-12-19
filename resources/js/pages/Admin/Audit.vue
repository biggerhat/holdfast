<script setup lang="ts">
import Pager from '@/components/admin/Pager.vue';
import PageMeta from '@/components/site/PageMeta.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { stamp } from '@/lib/admin';
import { Head } from '@inertiajs/vue3';

defineOptions({ layout: AdminLayout });
defineProps<{
    actions: {
        items: { id: number; action: string; summary: string; by: string; ip: string | null; at: string }[];
        page: number;
        last_page: number;
        total: number;
    };
}>();
</script>

<template>
    <Head title="Audit · Admin" />
    <PageMeta description="Administration: the audit trail." />
    <h1 class="text-2xl font-bold text-slate-100">Audit trail</h1>
    <p class="mt-1 text-sm text-slate-300">Every change an administrator made, and who made it.</p>
    <div class="mt-4 overflow-x-auto rounded-sm border border-slate-800">
        <table class="w-full text-left text-sm" data-testid="audit">
            <thead class="bg-slate-900 text-slate-300">
                <tr>
                    <th scope="col" class="px-3 py-2">When</th>
                    <th scope="col" class="px-3 py-2">Who</th>
                    <th scope="col" class="px-3 py-2">What</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="a in actions.items" :key="a.id" class="border-t border-slate-800 align-top">
                    <td class="whitespace-nowrap px-3 py-2 text-slate-200">{{ stamp(a.at) }}</td>
                    <td class="px-3 py-2 text-slate-100">
                        {{ a.by }}<span v-if="a.ip" class="block text-xs text-slate-300">{{ a.ip }}</span>
                    </td>
                    <td class="px-3 py-2 text-slate-100">
                        {{ a.summary }} <span class="font-mono text-xs text-slate-300">{{ a.action }}</span>
                    </td>
                </tr>
                <tr v-if="!actions.items.length">
                    <td colspan="3" class="px-3 py-4 text-slate-300">Nothing yet.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <Pager :page="actions.page" :last-page="actions.last_page" :total="actions.total" noun="entries" />
</template>
