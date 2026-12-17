<script setup lang="ts">
import DraftBoard from '@/components/game/DraftBoard.vue';
import LoadoutPicker from '@/components/game/LoadoutPicker.vue';
import { Button } from '@/components/ui/button';
import { seatColour, type Catalogue, type GameView, type Preview, type SeatInfo } from '@/types/game';
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps<{
    game: GameView;
    catalogue: Catalogue;
    links: { invite: string; rejoin: string | null; watch?: string };
    preview?: Preview | null;
}>();

const errors = computed(() => usePage().props.errors as Record<string, string>);
const me = computed(() => props.game.seats.find((s) => s.number === props.game.you));
const isHost = computed(() => me.value?.is_host ?? false);
/** everyone but the host: have they said they are ready? (a bot always is) */
const guests = computed(() => props.game.seats.filter((s) => !s.is_host));
const waitingFor = computed(() => guests.value.filter((s) => !s.ready).map((s) => s.name));
const canStart = computed(() => props.game.seats.length >= 2 && waitingFor.value.length === 0);
const readyCount = computed(() => guests.value.filter((s) => s.ready).length);
const setReady = (ready: boolean) => router.put(route('games.ready', { game: props.game.uuid }), { ready }, { preserveScroll: true });
const copied = ref<string | null>(null);

async function copy(label: string, text: string) {
    await navigator.clipboard?.writeText(text);
    copied.value = label;
    setTimeout(() => (copied.value = null), 1500);
}

// 'coach' + 's' is not 'coaches', so spell the catalogue keys out
const PLURAL = { champion: 'champions', coach: 'coaches', sponsor: 'sponsors' } as const satisfies Record<string, keyof Catalogue>;

function setLoadout(seat: SeatInfo, part: 'champion' | 'coach' | 'sponsor' | 'style' | 'level', value: string) {
    router.put(
        route('games.loadout', { game: props.game.uuid }),
        // a bot is edited by the host, so say which seat; your own seat is implied
        {
            champion: seat.champion,
            coach: seat.coach,
            sponsor: seat.sponsor,
            ...(seat.is_bot ? { seat: seat.number, style: seat.bot_style, level: seat.bot_level } : {}),
            [part]: value,
        },
        { preserveScroll: true },
    );
}

const STYLES = [
    { id: 'expand', label: 'Expander', text: 'Claims ground fast and fights when it meets you. The most reliable all-rounder.' },
    { id: 'rush', label: 'Rusher', text: 'Heads straight for your Champion and claims tiles on the way.' },
    { id: 'adaptive', label: 'Tactician', text: 'Expands, then hunts you once a fight is close and it is not losing.' },
    { id: 'objective', label: 'Objective hunter', text: 'Goes for the Reactor Core, Energy Wells and Comms Arrays first, then expands.' },
    { id: 'hold', label: 'Defender', text: 'Guards its own half and spreads slowly, but hits anything that comes close.' },
];
const LEVELS = [
    { id: 'easy', label: 'Easy', text: 'Plays a random sensible card and sometimes skips its plays.' },
    { id: 'normal', label: 'Normal', text: 'Weighs every card it can play and picks the one that improves the table most.' },
    { id: 'hard', label: 'Hard', text: 'Plays like Normal with weights tuned by self-play: it beats Normal a little over half the time.' },
];
const newBotStyle = ref('');
const newBotLevel = ref('normal');
const styleText = computed(() => STYLES.find((s) => s.id === newBotStyle.value)?.text ?? 'A random style: Expander, Rusher or Tactician.');
const levelText = computed(() => LEVELS.find((l) => l.id === newBotLevel.value)?.text ?? '');
const canAddBot = computed(() => isHost.value && props.game.seats.length < props.game.max_players);
const addBot = () =>
    router.post(
        route('games.bots.store', { game: props.game.uuid }),
        { style: newBotStyle.value || undefined, level: newBotLevel.value },
        { preserveScroll: true },
    );
const removeBot = (n: number) => router.delete(route('games.bots.destroy', { game: props.game.uuid, number: n }), { preserveScroll: true });

/** "Sharpshooter · 9 HP · Speed 3 · Range 2" for a Champion, the archetype for the others. */
function describe(kind: keyof Catalogue, id: string): string {
    const c = props.catalogue[kind].find((o) => o.id === id);
    if (!c) return id;
    return c.stats ? `${c.archetype} · ${c.stats.health} HP · Speed ${c.stats.speed} · Range ${c.stats.range}` : (c.archetype ?? '');
}
const nameOf = (kind: keyof Catalogue, id: string) => props.catalogue[kind].find((o) => o.id === id)?.name ?? id;

const start = () => router.post(route('games.start', { game: props.game.uuid }));
</script>

<template>
    <DraftBoard v-if="game.status === 'drafting' && game.draft" :game="game" :catalogue="catalogue" :preview="preview ?? null" />
    <div v-else class="mx-auto flex max-w-4xl flex-col gap-6 p-6">
        <div>
            <h1 class="text-2xl font-bold">Waiting for players</h1>
            <p class="text-sm text-slate-400">{{ game.seats.length }} of {{ game.max_players }} seats filled. The host can start with two or more.</p>
            <p v-if="game.mode === 'draft'" class="text-xs text-sky-300">
                Draft mode: when the host starts, everyone takes turns picking a Champion, then Coach, then Sponsor.
            </p>
            <p v-if="game.map !== 'classic'" class="text-xs text-slate-400">Board: {{ game.map_label }} (two players only).</p>
        </div>

        <section class="rounded-lg border border-slate-700 bg-slate-900 p-4">
            <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-400">Invite players</h2>
            <div class="flex gap-2">
                <input
                    readonly
                    :value="links.invite"
                    class="flex-1 rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-sm"
                    @focus="($event.target as HTMLInputElement).select()"
                />
                <Button variant="secondary" @click="copy('invite', links.invite)">{{ copied === 'invite' ? 'Copied' : 'Copy' }}</Button>
            </div>
        </section>

        <section class="rounded-lg border border-slate-700 bg-slate-900 p-4">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-400">Players</h2>
            <ul class="space-y-3">
                <li v-for="s in game.seats" :key="s.number" class="flex flex-wrap items-center gap-3">
                    <span class="h-3 w-3 rounded-full" :style="{ background: seatColour(s.number) }" />
                    <span class="w-32 font-medium"
                        >{{ s.name }}<span v-if="s.number === game.you" class="text-slate-400"> (you)</span
                        ><span v-if="s.team != null" class="ml-2 rounded bg-slate-800 px-1.5 text-xs text-cyan-200"
                            >Team {{ s.team === 1 ? 'A' : 'B' }}</span
                        ></span
                    >
                    <span
                        v-if="!s.is_host && !s.is_bot"
                        class="rounded px-1.5 text-xs font-semibold"
                        :class="s.ready ? 'bg-emerald-900 text-emerald-200' : 'bg-slate-800 text-slate-400'"
                        :data-testid="`ready-${s.number}`"
                        >{{ s.ready ? '✓ Ready' : 'Not ready' }}</span
                    >
                    <span
                        v-if="s.is_bot"
                        class="rounded bg-slate-700 px-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-200"
                        data-testid="bot-badge"
                        >Bot</span
                    >
                    <template v-if="s.number === game.you || (isHost && s.is_bot)">
                        <label
                            v-for="part in game.mode === 'standard' && s.is_bot ? (['champion', 'coach', 'sponsor'] as const) : []"
                            :key="part"
                            class="text-xs text-slate-400"
                        >
                            {{ part }}
                            <select
                                :value="s[part]"
                                class="ml-1 rounded-md border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100"
                                @change="setLoadout(s, part, ($event.target as HTMLSelectElement).value)"
                            >
                                <option v-for="o in catalogue[PLURAL[part]]" :key="o.id" :value="o.id">{{ o.name }}</option>
                            </select>
                        </label>
                        <label v-if="s.is_bot" class="text-xs text-slate-400">
                            style
                            <select
                                :value="s.bot_style ?? 'expand'"
                                class="ml-1 rounded-md border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100"
                                @change="setLoadout(s, 'style', ($event.target as HTMLSelectElement).value)"
                            >
                                <option v-for="o in STYLES" :key="o.id" :value="o.id">{{ o.label }}</option>
                            </select>
                        </label>
                        <label v-if="s.is_bot" class="text-xs text-slate-400">
                            skill
                            <select
                                :value="s.bot_level ?? 'normal'"
                                class="ml-1 rounded-md border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100"
                                @change="setLoadout(s, 'level', ($event.target as HTMLSelectElement).value)"
                            >
                                <option v-for="o in LEVELS" :key="o.id" :value="o.id">{{ o.label }}</option>
                            </select>
                        </label>
                        <Button
                            v-if="s.is_bot"
                            size="sm"
                            variant="outline"
                            class="border-slate-600 bg-transparent text-slate-100 hover:bg-slate-800 hover:text-white"
                            @click="removeBot(s.number)"
                            >Remove</Button
                        >
                    </template>
                    <span v-else-if="game.mode === 'draft'" class="text-xs text-slate-400">chooses in the draft</span>
                    <span v-else class="text-xs text-slate-400">
                        {{ nameOf('champions', s.champion) }} · {{ nameOf('coaches', s.coach) }} · {{ nameOf('sponsors', s.sponsor) }}
                    </span>
                    <span
                        v-if="game.mode === 'standard' && (s.number === game.you || (isHost && s.is_bot))"
                        class="basis-full pl-5 text-xs text-slate-400"
                        data-testid="loadout-summary"
                    >
                        {{ describe('champions', s.champion) }} · Coach: {{ describe('coaches', s.coach) }} · Sponsor:
                        {{ describe('sponsors', s.sponsor) }}
                    </span>
                </li>
            </ul>
            <p v-if="errors.loadout" class="mt-2 text-sm text-rose-400">{{ errors.loadout }}</p>
            <div v-if="isHost" class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-800 pt-3">
                <Button variant="secondary" :disabled="!canAddBot" data-testid="add-bot" @click="addBot">Add a bot</Button>
                <label class="text-xs text-slate-400">
                    style
                    <select
                        v-model="newBotStyle"
                        class="ml-1 rounded-md border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100"
                        aria-label="New bot style"
                    >
                        <option value="">Surprise me</option>
                        <option v-for="o in STYLES" :key="o.id" :value="o.id">{{ o.label }}</option>
                    </select>
                </label>
                <label class="text-xs text-slate-400">
                    skill
                    <select
                        v-model="newBotLevel"
                        class="ml-1 rounded-md border border-slate-700 bg-slate-950 px-2 py-1 text-sm text-slate-100"
                        aria-label="New bot skill"
                    >
                        <option v-for="o in LEVELS" :key="o.id" :value="o.id">{{ o.label }}</option>
                    </select>
                </label>
                <p class="basis-full text-xs text-slate-400" data-testid="bot-help">{{ styleText }} {{ levelText }}</p>
                <span v-if="errors.bots" class="text-sm text-rose-400">{{ errors.bots }}</span>
            </div>
        </section>

        <section v-if="game.mode === 'standard' && me && !me.is_bot" class="rounded-lg border border-slate-700 bg-slate-900 p-4">
            <h2 class="mb-1 text-sm font-semibold uppercase tracking-wide text-slate-400">Choose your team</h2>
            <p class="mb-4 text-xs text-slate-400">
                A Champion, a Coach and a Sponsor each add 20 cards to your deck. "Cards" opens the full list in a new tab.
            </p>
            <LoadoutPicker :catalogue="catalogue" :seat="me" @pick="(part, id) => setLoadout(me!, part, id)" />
        </section>

        <section class="rounded-lg border border-slate-700 bg-slate-900 p-4">
            <h2 class="mb-1 text-sm font-semibold uppercase tracking-wide text-slate-400">Your rejoin link</h2>
            <p class="mb-2 text-xs text-slate-400">
                Bookmark this. If you clear your cookies or switch device, it puts you back in your seat. Anyone with it can play as you, so don't
                share it.
            </p>
            <div class="flex gap-2">
                <input
                    readonly
                    :value="links.rejoin ?? ''"
                    class="flex-1 rounded-md border border-slate-700 bg-slate-950 px-3 py-2 text-sm"
                    @focus="($event.target as HTMLInputElement).select()"
                />
                <Button variant="secondary" @click="copy('rejoin', links.rejoin ?? '')">{{ copied === 'rejoin' ? 'Copied' : 'Copy' }}</Button>
            </div>
        </section>

        <div v-if="!isHost && me" class="flex items-center gap-3">
            <Button :variant="me.ready ? 'secondary' : 'default'" size="lg" data-testid="ready-toggle" @click="setReady(!me.ready)">{{
                me.ready ? 'Not ready after all' : 'I am ready'
            }}</Button>
            <span class="text-sm text-slate-400">Tell the host you have picked and are set to go.</span>
        </div>
        <div v-if="isHost" class="flex items-center gap-3">
            <Button :disabled="!canStart" size="lg" @click="start">{{ game.mode === 'draft' ? 'Start draft' : 'Start match' }}</Button>
            <span
                v-if="guests.some((s) => !s.is_bot)"
                class="text-sm"
                :class="readyCount === guests.length ? 'text-emerald-300' : 'text-slate-300'"
                data-testid="ready-count"
                >{{ readyCount }} of {{ guests.length }} ready</span
            >
            <span v-if="game.seats.length < 2" class="text-sm text-slate-400">Waiting for a second player. Add a bot to test on your own.</span>
            <span v-else-if="waitingFor.length" class="text-sm text-slate-400" data-testid="waiting-for"
                >Waiting for {{ waitingFor.join(', ') }} to be ready.</span
            >
            <span v-if="errors.start" class="text-sm text-rose-400">{{ errors.start }}</span>
        </div>
        <p v-else class="text-sm text-slate-400">Waiting for the host to start.</p>
    </div>
</template>
