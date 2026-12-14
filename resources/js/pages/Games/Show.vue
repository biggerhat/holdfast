<script setup lang="ts">
import DeployBoard from '@/components/game/DeployBoard.vue';
import GameLobby from '@/components/game/GameLobby.vue';
import MatchPanel from '@/components/game/MatchPanel.vue';
import SiteLinks from '@/components/SiteLinks.vue';
import { useGameSync } from '@/composables/useGameSync';
import type { Catalogue, GameView, Preview } from '@/types/game';
import { Head } from '@inertiajs/vue3';

const props = defineProps<{
    game: GameView;
    catalogue: Catalogue;
    links: { invite: string; rejoin: string | null; watch?: string };
    preview: Preview | null;
}>();

useGameSync(props.game.uuid, () => props.game.version);
</script>

<template>
    <Head :title="game.status === 'lobby' ? 'Lobby' : game.status === 'deploying' ? 'Deployment' : 'Match'" />
    <div class="min-h-screen bg-slate-950 text-slate-100">
        <h1 class="sr-only">Holdfast {{ game.status === 'lobby' ? 'lobby' : 'match' }}</h1>
        <div v-if="game.status === 'lobby' || game.status === 'deploying' || !game.match" class="border-b border-slate-800 px-4 py-2">
            <SiteLinks />
        </div>
        <DeployBoard v-if="game.status === 'deploying' && game.deploy" :game="game" />
        <GameLobby v-else-if="game.status === 'lobby' || !game.match" :game="game" :catalogue="catalogue" :links="links" :preview="preview" />
        <MatchPanel v-else :game="game" :watch-link="links.watch" />
    </div>
</template>
