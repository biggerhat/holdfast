import type { NodeKind } from '@/types/expedition';

/** How each kind of place on the Expedition map is drawn: a mark (so colour is never the only sign), a name and a colour. */
export const KIND: Record<NodeKind, { mark: string; label: string; colour: string }> = {
    fight: { mark: '⚔', label: 'Fight', colour: '#94a3b8' },
    elite: { mark: '☠', label: 'Elite fight', colour: '#f87171' },
    rest: { mark: '✚', label: 'Rest', colour: '#4ade80' },
    shop: { mark: '$', label: 'Shop', colour: '#fbbf24' },
    event: { mark: '?', label: 'Event', colour: '#a78bfa' },
    boss: { mark: '♛', label: 'Boss', colour: '#f43f5e' },
};
