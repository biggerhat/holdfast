<?php

namespace App\Game\Cards;

/**
 * The design split between the three parts of a team:
 *
 *   Champion (board)     how you interact with the board: movement, range, tiles, traps, forced movement.
 *   Coach (decisions)    how you approach decisions: card flow, information, tempo, timing and reactions.
 *   Sponsor (resources)  how you manage resources: Energy, equipment, supplies, denying what the enemy has.
 *
 * Damage, Health and defence (damage, heal, ward, reduce_damage, retaliate) belong to everyone. A card's axis is that of
 * its first effect that is not one of those, and the rule is: what a pack ONLY it plays does must sit on its own axis.
 */
final class Axes
{
    public const BOARD = 'board';

    public const DECISIONS = 'decisions';

    public const RESOURCES = 'resources';

    /** The axis each kind of pack owns. */
    public const OF_KIND = ['champions' => self::BOARD, 'coaches' => self::DECISIONS, 'sponsors' => self::RESOURCES];

    private const EFFECTS = [
        self::BOARD => ['extra_move', 'extra_range', 'blink', 'pull', 'push', 'swap', 'pull_area', 'claim_tile', 'claim_adjacent', 'flip_adjacent', 'neutralize_tile', 'neutralize_adjacent', 'place_trap', 'root', 'retreat', 'deploy_drone', 'sacrifice', 'overgrow', 'ram'],
        self::DECISIONS => ['draw', 'draw_self', 'foresight', 'recall', 'recycle', 'cancel', 'discard', 'silence', 'reveal', 'extra_pitch', 'refresh', 'tutor', 'cloak', 'decloak', 'veil', 'shrink_hand', 'renown', 'spend_renown', 'forecast', 'cull'],
        self::RESOURCES => ['gain_energy', 'drain', 'destroy_equipment', 'steal_equipment', 'charge_all', 'deferred_energy', 'bounty', 'dig'],
    ];

    public static function ofEffect(string $type): ?string
    {
        foreach (self::EFFECTS as $axis => $types) {
            if (in_array($type, $types, true)) {
                return $axis;
            }
        }

        return null;   // damage and defence: nobody's in particular
    }

    /** The axis a card is on, or null when it is all damage and defence. */
    public static function ofCard(CardDefinition $card): ?string
    {
        $effects = $card->effects;
        foreach ($card->equipment['passive'] ?? [] as $p) {
            $effects[] = ['type' => match ($p['stat'] ?? '') {
                'speed', 'range' => 'extra_move', default => 'none'
            }];
        }
        foreach ($card->equipment['cash_in']['effects'] ?? [] as $e) {
            $effects[] = $e;
        }
        foreach ($effects as $e) {
            if ($axis = self::ofEffect($e['type'] ?? '')) {
                return $axis;
            }
        }

        // gear and supplies are the Sponsor's: a piece of equipment or a consumable that does nothing else is about managing resources
        return in_array($card->subtype, ['equipment', 'consumable'], true) ? self::RESOURCES : null;
    }
}
