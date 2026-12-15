<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{ uuid: string; host: string; open: boolean; wave: number; name: string }>();
const name = ref(props.name);
const errors = computed(() => usePage().props.errors as Record<string, string>);
const submit = () => router.post(route('siege.join.store', { game: props.uuid }), { name: name.value });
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
                        You share one board, one purse and the same lives. A wave goes when you are both ready.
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
