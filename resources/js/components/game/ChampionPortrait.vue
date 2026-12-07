<script setup lang="ts">
import { portraitArt } from '@/lib/art';
import { PORTRAITS } from '@/lib/portraits';
import { computed } from 'vue';

const props = defineProps<{ id: string; colour?: string; size?: number }>();
const art = computed(() => portraitArt(props.id));
const markup = computed(() => PORTRAITS[props.id] ?? '');
const uid = computed(() => `pg-${props.id}-${Math.random().toString(36).slice(2, 7)}`);
const body = computed(() => markup.value.replaceAll('url(#pglow)', `url(#${uid.value})`));
</script>

<template>
    <img
        v-if="art"
        :src="art"
        :alt="`${id} portrait`"
        :width="size ?? 120"
        :height="((size ?? 120) * 140) / 120"
        class="object-cover"
        :style="{ width: `${size ?? 120}px`, height: `${((size ?? 120) * 140) / 120}px`, boxShadow: `inset 0 0 0 1px ${colour ?? '#22d3ee'}55` }"
        loading="lazy"
    />
    <svg
        v-else-if="markup"
        :width="size ?? 120"
        :height="((size ?? 120) * 140) / 120"
        viewBox="-60 -70 120 140"
        role="img"
        :aria-label="`${id} portrait`"
        :style="{ color: colour ?? '#22d3ee' }"
    >
        <defs>
            <filter :id="uid" x="-50%" y="-50%" width="200%" height="200%">
                <feGaussianBlur stdDeviation="2.2" result="b" />
                <feMerge>
                    <feMergeNode in="b" />
                    <feMergeNode in="SourceGraphic" />
                </feMerge>
            </filter>
            <radialGradient :id="`${uid}-bg`" cx="50%" cy="38%" r="70%">
                <stop offset="0%" stop-color="currentColor" stop-opacity="0.28" />
                <stop offset="100%" stop-color="#05080f" stop-opacity="0" />
            </radialGradient>
        </defs>
        <rect x="-60" y="-70" width="120" height="140" rx="8" fill="#070d18" />
        <rect x="-60" y="-70" width="120" height="140" rx="8" :fill="`url(#${uid}-bg)`" />
        <path d="M0,-66 L52,-36 V36 L0,66 L-52,36 V-36 Z" fill="none" stroke="currentColor" stroke-opacity="0.25" stroke-width="1.2" />
        <!-- eslint-disable-next-line vue/no-v-html -->
        <g v-html="body" />
    </svg>
</template>
