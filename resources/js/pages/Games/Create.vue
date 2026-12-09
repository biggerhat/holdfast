<script setup lang="ts">
import SiteLayout from '@/components/site/SiteLayout.vue';
import { Button } from '@/components/ui/button';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const name = ref('');
const maxPlayers = ref(2);
const map = ref('classic');
const mode = ref<'standard' | 'draft'>('standard');
const deployChoice = ref(false);
const turnHours = ref(0);
const teamMode = ref(false);
const maps: Record<string, string> = {
    classic: 'Classic hexagon',
    corridor: 'Corridor: a long strip, start to start',
    ring: 'Ring: a hole in the middle',
    ruins: 'Ruins: a hexagon pocked with holes',
    fortress: 'Fortress: a walled keep in the middle',
    random: 'Random: a new shape every game',
};
const errors = computed(() => usePage().props.errors as Record<string, string>);
const submit = () =>
    router.post(route('games.store'), {
        name: name.value,
        max_players: maxPlayers.value,
        map: map.value,
        mode: mode.value,
        deploy_choice: deployChoice.value,
        turn_hours: turnHours.value,
        team_mode: maxPlayers.value === 4 && teamMode.value,
    });
</script>

<template>
    <Head title="New game" />
    <SiteLayout>
        <div class="flex items-center justify-center p-6 py-10">
            <form class="w-full max-w-sm space-y-5 rounded-lg border border-slate-800 bg-slate-900 p-6" @submit.prevent="submit">
                <h1 class="text-xl font-bold">New game</h1>
                <label class="block text-sm">
                    <span class="text-slate-400">Your name</span>
                    <input v-model="name" maxlength="40" autofocus class="mt-1 w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2" />
                    <span v-if="errors.name" class="text-rose-400">{{ errors.name }}</span>
                </label>
                <fieldset class="text-sm">
                    <legend class="text-slate-400">Players (up to)</legend>
                    <div class="mt-1 flex gap-2">
                        <label v-for="n in [2, 3, 4, 5, 6]" :key="n" class="cursor-pointer">
                            <input v-model="maxPlayers" type="radio" :value="n" class="peer sr-only" />
                            <span
                                class="block rounded-md border border-slate-700 px-3 py-1.5 peer-checked:border-sky-500 peer-checked:bg-sky-600/30 peer-focus-visible:ring-2"
                                >{{ n }}</span
                            >
                        </label>
                    </div>
                    <span v-if="errors.max_players" class="text-rose-400">{{ errors.max_players }}</span>
                </fieldset>
                <fieldset class="text-sm">
                    <legend class="text-slate-400">Mode</legend>
                    <div class="mt-1 space-y-1">
                        <label class="flex cursor-pointer items-start gap-2">
                            <input v-model="mode" type="radio" value="standard" class="mt-1" />
                            <span
                                >Standard
                                <span class="block text-xs text-slate-400">Everyone picks any Champion, Coach and Sponsor they like.</span></span
                            >
                        </label>
                        <label class="flex cursor-pointer items-start gap-2">
                            <input v-model="mode" type="radio" value="draft" class="mt-1" />
                            <span
                                >Draft
                                <span class="block text-xs text-slate-400"
                                    >Take turns in random order: Champions first, then Coaches and Sponsors working backwards. No duplicates, all
                                    picks public.</span
                                ></span
                            >
                        </label>
                    </div>
                </fieldset>
                <label class="flex cursor-pointer items-start gap-2 text-sm">
                    <input v-model="deployChoice" type="checkbox" class="mt-1" data-testid="deploy-choice" />
                    <span
                        >Choose deployment spots
                        <span class="block text-xs text-slate-400"
                            >Instead of fixed corners, each player in turn picks a start tile on the edge of the board, at least 3 tiles from every
                            other Champion. The turn order is drawn afterwards, so picking first or last does not decide who moves first.</span
                        ></span
                    >
                </label>
                <label v-if="maxPlayers === 4" class="flex cursor-pointer items-start gap-2 text-sm">
                    <input v-model="teamMode" type="checkbox" class="mt-1" data-testid="team-mode" />
                    <span
                        >Teams (2 against 2)
                        <span class="block text-xs text-slate-400"
                            >Seats 1 and 3 play together against seats 2 and 4. Teammates add their tiles together, take turns in turn with the other
                            team, and cannot hurt each other. Team games are not rated.</span
                        ></span
                    >
                </label>
                <label class="block text-sm">
                    <span class="text-slate-400">Pace</span>
                    <select
                        v-model.number="turnHours"
                        class="mt-1 w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2"
                        data-testid="pace"
                    >
                        <option :value="0">Live: everyone is here now</option>
                        <option :value="24">Daily: up to 24 hours per decision</option>
                        <option :value="72">Relaxed: up to 3 days per decision</option>
                    </select>
                    <span class="mt-1 block text-xs text-slate-400"
                        >Slower games wait for people to come back: signed-in players get an email when it is their move, and a bot plays on for
                        anyone who runs out of time.</span
                    >
                </label>
                <label class="block text-sm">
                    <span class="text-slate-400">Board</span>
                    <select v-model="map" class="mt-1 w-full rounded-md border border-slate-700 bg-slate-950 px-3 py-2">
                        <option v-for="(label, id) in maps" :key="id" :value="id">{{ label }}</option>
                    </select>
                    <span class="mt-1 block text-xs text-slate-400">Special shapes are for two players; bigger games use the classic hexagon.</span>
                </label>
                <div class="flex items-center gap-3">
                    <Button type="submit" :disabled="!name.trim()">Create game</Button>
                    <span v-if="!name.trim()" class="text-xs text-slate-400">Enter your name to start</span>
                    <Link href="/" class="text-sm text-slate-400 hover:underline">Back</Link>
                </div>
            </form>
        </div>
    </SiteLayout>
</template>
