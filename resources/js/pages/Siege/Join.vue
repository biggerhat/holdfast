<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    uuid: string;
    host: string;
    open: boolean;
    wave: number;
    name: string;
    champions: { id: string; name: string; text: string }[];
    taken: string;
}>();
const name = ref(props.name);
const champion = ref(props.champions.find((c) => c.id !== props.taken)?.id ?? props.champions[0]?.id ?? '');
const errors = computed(() => usePage().props.errors as Record<string, string>);
const submit = () => router.post(route('siege.join.store', { game: props.uuid }), { name: name.value, champion: champion.value });
</script>

<template>
    <Head title="Join a co-op siege" />
    <SiteLayout>
        <div class="flex items-center justify-center p-6 py-10">
            <form
                class="w-full max-w-sm space-y-5 rounded-lg border border-slate-800 bg-slate-900 p-6"
                data-testid="siege-join"
                @submit.prevent="submit"
            >
                <h1 class="text-xl font-bold">Defend the core with {{ host }}</h1>
                <p v-if="!open" class="text-sm text-amber-300">This siege already has two defenders, or is over.</p>
                <template v-else>
                    <p class="text-sm text-slate-300">
                        You share one board and the same lives, but have your own Champion and your own gold. A wave goes when you are both ready.
                        <template v-if="wave > 0">They are at wave {{ wave + 1 }}.</template>
                    </p>
                    <label class="block text-sm">
                        <span class="text-slate-300">Your name</span>
                        <input
                            v-model="name"
                            maxlength="30"
                            autofocus
                            class="mt-1 w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2"
                        />
                        <span v-if="errors.name" class="text-rose-300">{{ errors.name }}</span>
                    </label>
                    <fieldset>
                        <legend class="text-sm text-slate-300">Your Champion</legend>
                        <div class="mt-1 grid gap-1">
                            <label
                                v-for="c in champions"
                                :key="c.id"
                                class="flex cursor-pointer items-start gap-2 rounded-sm border px-2 py-1 text-sm"
                                :class="champion === c.id ? 'border-amber-400 bg-amber-400/10' : 'border-slate-700'"
                            >
                                <input
                                    v-model="champion"
                                    type="radio"
                                    name="champion"
                                    :value="c.id"
                                    class="mt-1"
                                    :data-testid="`siege-join-champion-${c.id}`"
                                />
                                <span
                                    ><span class="font-semibold">{{ c.name }}</span> <span class="text-slate-300">{{ c.text }}</span></span
                                >
                            </label>
                        </div>
                    </fieldset>
                    <button
                        type="submit"
                        class="min-h-11 rounded-sm border border-amber-400 bg-amber-400/15 px-5 font-semibold text-amber-100 disabled:opacity-50"
                        :disabled="!name.trim()"
                        data-testid="siege-join-go"
                    >
                        Take the second seat
                    </button>
                </template>
            </form>
        </div>
    </SiteLayout>
</template>
