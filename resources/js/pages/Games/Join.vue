<script setup lang="ts">
import PlayerName from '@/components/site/PlayerName.vue';
import SiteLayout from '@/components/site/SiteLayout.vue';
import { useAccountName } from '@/composables/useAccountName';
import { Button } from '@/components/ui/button';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

defineOptions({ layout: SiteLayout });

const props = defineProps<{ uuid: string; status: string; full: boolean; players: string[] }>();
const name = ref('');
const { named } = useAccountName();
const errors = computed(() => usePage().props.errors as Record<string, string>);
const closed = computed(() => props.full || props.status !== 'lobby');
const submit = () => router.post(route('games.join.store', { game: props.uuid }), { name: name.value });
</script>

<template>
    <Head title="Join game" />
    <div class="flex items-center justify-center p-6 py-10">
        <form class="w-full max-w-sm space-y-5 rounded-lg border border-slate-800 bg-slate-900 p-6" @submit.prevent="submit">
            <h1 class="text-xl font-bold">Join game</h1>
            <p class="text-sm text-slate-400">Already here: {{ players.join(', ') }}</p>
            <p v-if="closed" class="text-sm text-amber-400">
                This game is {{ full ? 'full' : 'already under way' }}. If you were playing, use the rejoin link you saved.
            </p>
            <template v-else>
                <PlayerName v-model="name" :error="errors.name" autofocus />
                <Button type="submit" :disabled="!named(name)">Take a seat</Button>
            </template>
        </form>
    </div>
</template>
