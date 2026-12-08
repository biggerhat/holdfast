<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Button } from '@/components/ui/button';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ uuid: string; status: string; full: boolean; players: string[] }>();
const name = ref('');
const errors = computed(() => usePage().props.errors as Record<string, string>);
const closed = computed(() => props.full || props.status !== 'lobby');
const submit = () => router.post(route('games.join.store', { game: props.uuid }), { name: name.value });
</script>

<template>
    <Head title="Join game" />
    <SiteLayout>
        <div class="flex items-center justify-center p-6 py-10">
            <form class="w-full max-w-sm space-y-5 rounded-lg border border-slate-800 bg-slate-900 p-6" @submit.prevent="submit">
                <h1 class="text-xl font-bold">Join game</h1>
                <p class="text-sm text-slate-400">Already here: {{ players.join(', ') }}</p>
                <p v-if="closed" class="text-sm text-amber-400">
                    This game is {{ full ? 'full' : 'already under way' }}. If you were playing, use the rejoin link you saved.
                </p>
                <template v-else>
                    <label class="block text-sm">
                        <span class="text-slate-400">Your name</span>
                        <input
                            v-model="name"
                            maxlength="40"
                            autofocus
                            class="mt-1 w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2"
                        />
                        <span v-if="errors.name" class="text-rose-400">{{ errors.name }}</span>
                    </label>
                    <Button type="submit" :disabled="!name.trim()">Take a seat</Button>
                </template>
            </form>
        </div>
    </SiteLayout>
</template>
