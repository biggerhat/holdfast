<?php

namespace App\Game\Cards;

use App\Game\Engine\Event;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;
use InvalidArgumentException;

/** Turns a card's data-driven effect list into changes on the match. */
final class EffectResolver
{
    private const TILE_EFFECTS = ['claim_tile', 'neutralize_tile'];

    private const AROUND_EFFECTS = ['claim_adjacent', 'neutralize_adjacent', 'flip_adjacent'];

    public const TRAP_KINDS = ['snare', 'mine'];

    public const PASSIVE_STATS = ['speed', 'range', 'hand_size', 'armor', 'income', 'slots', 'energy_cap'];

    private const AMOUNT_EFFECTS = ['bounty', 'charge_all', 'renown', 'shrink_hand', 'damage', 'heal', 'draw', 'gain_energy', 'extra_move', 'pull', 'push', 'recall', 'foresight', 'drain', 'discard', 'ward', 'extra_range', 'pull_area', 'extra_pitch'];

    /** These act on the card's enemy target. */
    private const ENEMY_EFFECTS = ['bounty', 'shrink_hand', 'pull', 'push', 'swap', 'ram', 'drain', 'discard', 'root', 'silence', 'reveal'];

    public const CARD_TYPES = ['action', 'reaction', 'item'];

    /** What an amount can grow with: how many times you have fallen, equipment you have in play, tiles you own. */
    public const SCALES = ['deaths', 'equipment', 'tiles', 'cards_played', 'enemy_equipment', 'renown', 'cloaked', 'enemy_hand', 'forecast'];

    /** Check one effect from card data when the card is loaded, so a typo fails at load not in play. */
    public static function validate(string $cardId, array $effect, TargetKind $target): void
    {
        $type = $effect['type'] ?? null;
        $known = [...self::TILE_EFFECTS, ...self::AROUND_EFFECTS, ...self::AMOUNT_EFFECTS, 'place_trap', 'destroy_equipment', 'swap', 'recycle', 'root', 'blink', 'silence', 'reveal', 'refresh', 'tutor', 'deploy_drone', 'sacrifice', 'overgrow', 'ram', 'cloak', 'decloak', 'veil', 'spend_renown', 'cull', 'forecast', 'steal_equipment', 'deferred_energy', 'dig'];
        if (! in_array($type, $known, true)) {
            throw new InvalidArgumentException("Card {$cardId}: unknown effect type ".json_encode($type).'.');
        }
        if (isset($effect['per_death']) && (! is_int($effect['per_death']) || $effect['per_death'] < 0 || $type !== 'damage')) {
            throw new InvalidArgumentException("Card {$cardId}: per_death is a non-negative integer and only goes on damage.");
        }
        if (in_array($type, self::AMOUNT_EFFECTS, true) && (! isset($effect['amount']) || ! is_int($effect['amount']) || $effect['amount'] < 0)) {
            throw new InvalidArgumentException("Card {$cardId}: {$type} needs a non-negative integer amount.");
        }

        if (isset($effect['scale'])) {
            $sc = $effect['scale'];
            if (! in_array($type, ['damage', 'heal', 'gain_energy', 'draw', 'discard'], true) || ! in_array($sc['by'] ?? null, self::SCALES, true)
                || ! is_int($sc['per'] ?? null) || $sc['per'] < 1 || ! is_int($sc['every'] ?? 1) || ($sc['every'] ?? 1) < 1 || ! is_int($sc['max'] ?? null) || $sc['max'] < 0) {
                throw new InvalidArgumentException("Card {$cardId}: a bad 'scale' on {$type}.");
            }
        }
        if ($type === 'refresh' && (! is_int($effect['amount'] ?? 0) || ($effect['amount'] ?? 0) < 0)) {
            throw new InvalidArgumentException("Card {$cardId}: refresh takes a non-negative integer amount.");
        }
        if ($type === 'tutor' && (! in_array($effect['card_type'] ?? null, self::CARD_TYPES, true) || ! is_int($effect['amount'] ?? 1))) {
            throw new InvalidArgumentException("Card {$cardId}: tutor needs a card_type of action, reaction or item.");
        }
        if ($type === 'forecast' && (! in_array($effect['kind'] ?? null, ['attack', 'quiet', 'barrage', 'rush', 'approach'], true))) {
            throw new InvalidArgumentException("Card {$cardId}: a forecast needs a kind: attack, quiet, barrage, rush or approach.");
        }
        if (in_array($type, ['deploy_drone', 'sacrifice', 'overgrow'], true)) {
            if ($target !== TargetKind::Tile) {
                throw new InvalidArgumentException("Card {$cardId}: {$type} needs a tile target.");
            }

            return;
        }
        if ($type === 'blink') {
            if ($target !== TargetKind::Tile) {
                throw new InvalidArgumentException("Card {$cardId}: blink needs a tile target.");
            }

            return;
        }

        if (in_array($type, self::ENEMY_EFFECTS, true)) {
            if ($target !== TargetKind::Enemy) {
                throw new InvalidArgumentException("Card {$cardId}: {$type} needs an enemy target.");
            }

            return;
        }

        if ($type === 'deferred_energy' && (! is_int($effect['amount'] ?? null) || ! is_int($effect['turns'] ?? null) || $effect['turns'] < 1)) {
            throw new InvalidArgumentException("Card {$cardId}: deferred_energy needs an amount and a number of turns.");
        }
        if (in_array($type, ['destroy_equipment', 'steal_equipment'], true)) {
            if ($target !== TargetKind::Enemy) {
                throw new InvalidArgumentException("Card {$cardId}: destroying equipment needs an enemy target.");
            }

            return;
        }

        if ($type === 'place_trap') {
            if (($effect['at'] ?? 'target') === 'self') {
                if (! in_array($target, [TargetKind::Self, TargetKind::None], true) || ! in_array($effect['kind'] ?? null, self::TRAP_KINDS, true)) {
                    throw new InvalidArgumentException("Card {$cardId}: a trap on your own hex needs a self card and a known kind.");
                }

                return;
            }
            if ($target !== TargetKind::Tile) {
                throw new InvalidArgumentException("Card {$cardId}: a trap needs a tile target.");
            }
            if (! in_array($effect['kind'] ?? null, self::TRAP_KINDS, true)) {
                throw new InvalidArgumentException("Card {$cardId}: unknown trap kind ".json_encode($effect['kind'] ?? null).'.');
            }

            return;
        }

        $where = match (true) {
            in_array($type, self::TILE_EFFECTS, true) => $effect['at'] ?? 'target',
            in_array($type, self::AROUND_EFFECTS, true) => $effect['around'] ?? 'target',
            in_array($type, ['damage', 'heal'], true) => $effect['to'] ?? 'target',
            default => 'self',
        };
        $allowed = in_array($type, ['damage'], true) ? ['target', 'self', 'adjacent_enemies', 'around_target'] : ['target', 'self'];
        if (! in_array($where, $allowed, true)) {
            throw new InvalidArgumentException("Card {$cardId}: {$type} cannot apply to '{$where}'.");
        }
        if ($where === 'target' && ! in_array($target, [TargetKind::Enemy, TargetKind::Tile], true)) {
            throw new InvalidArgumentException("Card {$cardId}: {$type} aims at its target but the card has none.");
        }
        if (in_array($type, self::TILE_EFFECTS, true) && $where === 'target' && $target !== TargetKind::Tile && ! ($type === 'neutralize_tile' && $target === TargetKind::Enemy)) {
            throw new InvalidArgumentException("Card {$cardId}: {$type} needs a tile target.");
        }
        if ($type === 'damage' && $where === 'target' && $target !== TargetKind::Enemy) {
            throw new InvalidArgumentException("Card {$cardId}: damage to its target needs an enemy target.");
        }
    }

    /**
     * Check an equipment card's section: passive stat changes and an optional cash-in made of effects that need no target.
     *
     * @return array{passive: list<array{stat: string, amount: int}>, cash_in: ?array{cost: int, effects: list<array<string, mixed>>, consume: bool}}
     */
    public static function validateEquipment(string $cardId, mixed $section): array
    {
        if (! is_array($section)) {
            throw new InvalidArgumentException("Card {$cardId}: equipment needs an 'equipment' section.");
        }
        $passive = $section['passive'] ?? [];
        foreach ($passive as $p) {
            if (! in_array($p['stat'] ?? null, self::PASSIVE_STATS, true) || ! is_int($p['amount'] ?? null) || $p['amount'] < 1) {
                throw new InvalidArgumentException("Card {$cardId}: bad passive ".json_encode($p).'.');
            }
        }
        $cash = $section['cash_in'] ?? null;
        if ($cash !== null) {
            if (! is_int($cash['cost'] ?? null) || $cash['cost'] < 1 || ($cash['effects'] ?? []) === []) {
                throw new InvalidArgumentException("Card {$cardId}: a cash-in needs a charge cost and effects.");
            }
            foreach ($cash['effects'] as $effect) {
                self::validate($cardId, $effect, TargetKind::None);
            }
            $cash['consume'] = (bool) ($cash['consume'] ?? false);
        }
        $extras = [];
        foreach (['auto_charge', 'payout'] as $key) {
            if (isset($section[$key])) {
                $extras[$key] = $section[$key];
            }
        }
        if ($passive === [] && $cash === null && $extras === []) {
            throw new InvalidArgumentException("Card {$cardId}: equipment must do something.");
        }

        return ['passive' => $passive, 'cash_in' => $cash, ...$extras];
    }

    /** Reaction effects are applied by the match's response window, not here; this checks their data. */
    public static function validateReaction(string $cardId, array $effect): void
    {
        $type = $effect['type'] ?? null;
        if (! in_array($type, ['reduce_damage', 'cancel', 'retreat', 'draw_self', 'anchor', 'survive', 'retaliate', 'gain_energy', 'cloak', 'renown'], true)) {
            throw new InvalidArgumentException("Card {$cardId}: unknown reaction effect ".json_encode($type).'.');
        }
        if (in_array($type, ['reduce_damage', 'draw_self', 'retaliate', 'gain_energy', 'renown'], true) && (! isset($effect['amount']) || ! is_int($effect['amount']) || $effect['amount'] < 0)) {
            throw new InvalidArgumentException("Card {$cardId}: {$type} needs a non-negative integer amount.");
        }
    }

    /** What a Power Struggle can award: damage and mitigation applied to the card, or a draw or Energy for the winner. */
    public static function validatePrize(string $cardId, array $prize): void
    {
        $type = $prize['type'] ?? null;
        if (! in_array($type, ['extra_damage', 'reduce_damage', 'cancel', 'draw', 'gain_energy'], true)) {
            throw new InvalidArgumentException("Card {$cardId}: unknown struggle prize ".json_encode($type).'.');
        }
        if ($type !== 'cancel' && (! isset($prize['amount']) || ! is_int($prize['amount']) || $prize['amount'] < 0)) {
            throw new InvalidArgumentException("Card {$cardId}: struggle prize {$type} needs a non-negative integer amount.");
        }
    }

    /**
     * @param  array<int, array{reduce: int, cancel: bool, bonus?: int}>  $mods  what the response window decided, by affected player
     * @return list<Event>
     */
    public function apply(GameMatch $match, int $source, CardDefinition $card, CardTarget $target, array $mods = []): array
    {
        return $this->applyEffects($match, $source, $card->effects, $target, $mods);
    }

    /**
     * @param  list<array<string, mixed>>  $effects
     * @param  array<int, array{reduce: int, cancel: bool, bonus?: int}>  $mods
     * @return list<Event>
     */
    public function applyEffects(GameMatch $match, int $source, array $effects, CardTarget $target, array $mods = []): array
    {
        $events = [];
        foreach ($effects as $effect) {
            array_push($events, ...$this->applyOne($match, $source, $effect, $target, $mods));
            if ($match->isFinished() || ! $match->players[$source]->isAlive()) {
                break;   // the match ended, or the Champion playing the card fell (retaliation, a mine) with effects left over
            }
        }

        return $events;
    }

    /** @return list<Event> */
    private function applyOne(GameMatch $match, int $source, array $effect, CardTarget $target, array $mods): array
    {
        $type = $effect['type'];
        $amount = $effect['amount'] ?? 0;
        if ($type === 'damage' && isset($effect['per_death'])) {
            // a Champion that has fallen hits harder: +per_death for each fall, at most +per_death_max
            $amount += min($effect['per_death_max'] ?? 3, $effect['per_death'] * $match->players[$source]->deaths);
        }
        if (isset($effect['scale'])) {
            $sc = $effect['scale'];
            $count = match ($sc['by']) {
                'deaths' => $match->players[$source]->deaths,
                'equipment' => count($match->players[$source]->equipment),
                'tiles' => $match->board->countOwnedBy($source),
                'renown' => $match->players[$source]->renown,
                'cards_played' => $match->turn['cards'],
                'enemy_equipment' => array_sum(array_map(fn ($o) => count($o->equipment), array_filter($match->players, fn ($o, $id) => $id !== $source, ARRAY_FILTER_USE_BOTH))),
                'cloaked' => $match->players[$source]->cloaked ? 1 : 0,
                'forecast' => $match->players[$source]->forecast !== null ? 1 : 0,
                'enemy_hand' => count($match->players[$target->player ?? $source]->deck->hand),
            };
            $amount += min($sc['max'], intdiv($count, $sc['every'] ?? 1) * $sc['per']);
        }

        return match ($type) {
            'damage' => $this->damage($match, $source, $amount, $effect['to'] ?? 'target', $target, $mods),
            'heal' => $this->heal($match, ($effect['to'] ?? 'target') === 'self' ? $source : ($target->player ?? $source), $amount),
            'draw' => $match->drawCards($source, $amount),
            'gain_energy' => $this->gainEnergy($match, $source, $amount),
            'extra_move' => $this->extraMove($match, $source, $amount),
            'steal_equipment' => $match->stealEquipment($source, $target->player ?? throw new RuleViolation('Choose an enemy.'), $target->item ?? throw new RuleViolation('Choose which equipment to take.')),
            'charge_all' => $match->chargeAll($source, $amount),
            'deferred_energy' => $match->deferEnergy($source, $effect['amount'], $effect['turns']),
            'dig' => $match->tutorCard($source, 'item', $effect['amount'] ?? 1),
            'bounty' => $this->victimOnly($mods, $target, fn (int $v) => $match->placeBounty($v, $amount)),
            'destroy_equipment' => $match->destroyEquipment($target->player ?? throw new RuleViolation('Choose an enemy.'), $target->item ?? throw new RuleViolation('Choose which equipment to destroy.')),
            'pull', 'push' => $this->gravity($match, $source, $type, $amount, $target, $mods),
            'ram' => $this->ram($match, $source, $target, $mods),
            'swap' => $this->swap($match, $source, $target, $mods),
            'drain' => $this->victimOnly($mods, $target, fn (int $v) => $match->drainEnergy($v, $amount)),
            'discard' => $this->victimOnly($mods, $target, fn (int $v) => ($effect['mode'] ?? '') === 'costliest' ? $match->discardCostliest($v) : $match->discardRandom($v, $amount)),
            'shrink_hand' => $this->victimOnly($mods, $target, fn (int $v) => $match->cutHand($v, $amount)),
            'renown' => $match->gainRenown($source, $amount),
            'spend_renown' => $match->spendRenown($source),
            'cloak' => $match->cloakPlayer($source),
            'decloak' => $match->cloakPlayer($source, false),
            'veil' => $match->veilPlayer($source),
            'cull' => $match->cullTop($source),
            'forecast' => $match->setForecast($source, ['kind' => $effect['kind'], 'draw' => $effect['draw'] ?? 0, 'heal' => $effect['heal'] ?? 0, 'damage' => $effect['damage'] ?? 0]),
            'root' => $this->victimOnly($mods, $target, fn (int $v) => $match->rootPlayer($v)),
            'deploy_drone' => $match->placeDrone($source, $target->hex ?? throw new RuleViolation('Choose a tile for the drone.')),
            'overgrow' => $match->overgrow($source, $target->hex ?? throw new RuleViolation('Choose a tile.')),
            'sacrifice' => $match->sacrificeDrone($source, $target->hex ?? throw new RuleViolation('Choose one of your drones.')),
            'silence' => $this->victimOnly($mods, $target, fn (int $v) => $match->silencePlayer($v)),
            'reveal' => $this->victimOnly($mods, $target, fn (int $v) => $match->revealHand($source, $v)),
            'extra_pitch' => $match->extraPitch($source, $amount),
            'refresh' => $match->refreshHand($source, $effect['amount'] ?? 0),
            'tutor' => $match->tutorCard($source, $effect['card_type'], $effect['amount'] ?? 1),
            'ward' => $this->ward($match, $source, $amount),
            'extra_range' => $this->extraRange($match, $amount),
            'blink' => $match->blinkTo($source, $target->hex ?? throw new RuleViolation('Choose a hex to jump to.')),
            'pull_area' => $match->pullAll($source, $amount, $effect['radius'] ?? 2),
            'recall' => $match->recallCards($source, $amount),
            'recycle' => $match->recycleDiscard($source),
            'foresight' => $match->foresight($source, $amount),
            'place_trap' => $this->trap($match, $source, $this->hex($match, $source, $effect['at'] ?? 'target', $target), $effect['kind']),
            'claim_tile' => $this->tile($match, $source, $this->hex($match, $source, $effect['at'] ?? 'target', $target), 'claim'),
            'neutralize_tile' => $this->targetGone($match, $target) ? [] : $this->tile($match, $source, $this->hex($match, $source, $effect['at'] ?? 'target', $target), 'neutralize'),
            'claim_adjacent' => $this->adjacent($match, $source, $this->hex($match, $source, $effect['around'] ?? 'target', $target), 'claim'),
            'neutralize_adjacent' => $this->adjacent($match, $source, $this->hex($match, $source, $effect['around'] ?? 'target', $target), 'neutralize'),
            'flip_adjacent' => $this->adjacent($match, $source, $this->hex($match, $source, $effect['around'] ?? 'target', $target), 'flip'),
        };
    }

    /** @return list<Event> */
    private function damage(GameMatch $match, int $source, int $amount, string $to, CardTarget $target, array $mods): array
    {
        $victims = match ($to) {
            'self' => [$source],
            'adjacent_enemies' => $this->adjacentEnemies($match, $source),
            'around_target' => $this->enemiesAround($match, $source, $target->hex),
            default => [$target->player ?? throw new RuleViolation('This card needs an enemy to aim at.')],
        };

        $events = [];
        if ($to === 'adjacent_enemies' || $to === 'around_target') {
            // a drone dies to any damage that reaches it, with no answer
            array_push($events, ...$match->destroyDronesAround($to === 'around_target' ? $target->hex : $match->players[$source]->hex, $source));
        }
        foreach ($victims as $victim) {
            if (! $match->players[$victim]->isAlive() || ($mods[$victim]['cancel'] ?? false)) {
                continue;
            }
            $amount = $to === 'target' && $victim !== $source && $amount > 1 && $match->isNetworkShot($source, $victim) ? $amount - 1 : $amount;   // down the wire it hits softer
            // a struggle can add damage to each damage effect of the card; reductions come off the total
            $dealt = max(0, $amount + ($mods[$victim]['bonus'] ?? 0) - ($mods[$victim]['reduce'] ?? 0) - ($amount > 0 ? $match->armorOf($victim) : 0));
            $warded = min($match->players[$victim]->ward, $dealt);   // a ward soaks up what is left, then wears down
            $dealt -= $warded;
            $match->players[$victim]->ward -= $warded;
            if ($dealt < $amount + ($mods[$victim]['bonus'] ?? 0)) {
                $events[] = new Event('damage_reduced', ['target' => $victim, 'prevented' => $amount + ($mods[$victim]['bonus'] ?? 0) - $dealt]);
            }
            if (($mods[$victim]['survive'] ?? false) && $dealt >= $match->players[$victim]->health) {
                $dealt = $match->players[$victim]->health - 1;
                $events[] = new Event('last_stand', ['player' => $victim]);
            }
            array_push($events, ...$match->dealDamage($victim, $dealt, $source));
            if (($mods[$victim]['retaliate'] ?? 0) > 0 && $dealt > 0 && $match->players[$source]->isAlive() && ! $match->isFinished()) {
                $events[] = new Event('retaliated', ['player' => $victim, 'target' => $source, 'amount' => $mods[$victim]['retaliate']]);
                array_push($events, ...$match->dealDamage($source, $mods[$victim]['retaliate'], $victim, false));
            }
        }

        return $events;
    }

    /** Aimed at an enemy that has already fallen (an earlier effect of the same card did it): there is nothing left to hit. */
    private function targetGone(GameMatch $match, CardTarget $target): bool
    {
        return $target->hex === null && $target->player !== null && $match->players[$target->player]->hex === null;
    }

    /** @return list<Event> Effects on the target Champion that do nothing if it cancelled the card. */
    private function victimOnly(array $mods, CardTarget $target, callable $do): array
    {
        $victim = $target->player ?? throw new RuleViolation('This card needs an enemy to aim at.');

        return ($mods[$victim]['cancel'] ?? false) ? [] : $do($victim);
    }

    /** @return list<Event> */
    private function ward(GameMatch $match, int $source, int $amount): array
    {
        $match->players[$source]->ward += $amount;

        return [new Event('ward_gained', ['player' => $source, 'amount' => $amount])];
    }

    /** @return list<Event> */
    private function extraRange(GameMatch $match, int $amount): array
    {
        $match->bonusRange += $amount;

        return [new Event('range_added', ['player' => $match->activePlayerId(), 'amount' => $amount])];
    }

    /** @return list<Event> A pull or push does nothing to a Champion that cancelled the card or anchored itself. */
    private function gravity(GameMatch $match, int $source, string $mode, int $amount, CardTarget $target, array $mods): array
    {
        $victim = $target->player ?? throw new RuleViolation('This card needs an enemy to aim at.');
        if (($mods[$victim]['cancel'] ?? false) || ($mods[$victim]['anchor'] ?? false)) {
            return [];
        }

        return $match->forceMove($source, $victim, $mode, $amount);
    }

    /** @return list<Event> */
    private function ram(GameMatch $match, int $source, CardTarget $target, array $mods): array
    {
        $victim = $target->player ?? throw new RuleViolation('This card needs an enemy to aim at.');
        if (($mods[$victim]['cancel'] ?? false) || ($mods[$victim]['anchor'] ?? false)) {
            return [];
        }

        return $match->ram($source, $victim);
    }

    /** @return list<Event> */
    private function swap(GameMatch $match, int $source, CardTarget $target, array $mods): array
    {
        $victim = $target->player ?? throw new RuleViolation('This card needs an enemy to aim at.');
        if (($mods[$victim]['cancel'] ?? false) || ($mods[$victim]['anchor'] ?? false)) {
            return [];
        }

        return $match->swapPlaces($source, $victim);
    }

    /** @return list<int> */
    private function enemiesAround(GameMatch $match, int $source, ?Hex $centre): array
    {
        $found = [];
        foreach ($match->players as $id => $p) {
            if ($centre !== null && $id !== $source && $p->hex !== null && $p->hex->distanceTo($centre) === 1) {
                $found[] = $id;
            }
        }

        return $found;
    }

    private function adjacentEnemies(GameMatch $match, int $source): array
    {
        return $match->adjacentFoes($source);
    }

    /** @return list<Event> Only the owner is told where. */
    private function trap(GameMatch $match, int $source, Hex $hex, string $kind): array
    {
        $match->board->placeTrap($hex, $source, $kind);

        return [new Event('trap_placed', ['player' => $source, 'hex' => $hex->key(), 'kind' => $kind], only: $source)];
    }

    /** @return list<Event> */
    private function heal(GameMatch $match, int $who, int $amount): array
    {
        $p = $match->players[$who];
        $before = $p->health;
        $p->health = min($p->stats->health, $p->health + $amount);

        return [new Event('healed', ['player' => $who, 'amount' => $p->health - $before, 'health' => $p->health])];
    }

    /** @return list<Event> */
    private function gainEnergy(GameMatch $match, int $source, int $amount): array
    {
        $gained = $match->gainEnergy($source, $amount);

        return [new Event('energy_gained', ['player' => $source, 'amount' => $gained, 'energy' => $match->players[$source]->energy])];
    }

    /** @return list<Event> */
    private function extraMove(GameMatch $match, int $source, int $amount): array
    {
        $match->bonusMovement += $amount;

        return [new Event('movement_added', ['player' => $source, 'amount' => $amount])];
    }

    /** @param  'claim'|'neutralize'  $mode  @return list<Event> */
    private function tile(GameMatch $match, int $source, Hex $hex, string $mode): array
    {
        $before = $match->board->ownerOf($hex);
        if ($match->isProtected($hex, $source)) {
            return [];
        }
        if ($mode === 'claim') {
            if (! $match->board->claim($hex, $source)) {
                throw new RuleViolation('That tile cannot be claimed.');
            }
        } else {
            $match->board->neutralize($hex);
        }
        $after = $match->board->ownerOf($hex);

        return $before === $after ? [] : [new Event('tile_changed', ['hex' => $hex->key(), 'owner' => $after, 'previous_owner' => $before])];
    }

    /** @param  'claim'|'neutralize'|'flip'  $mode  @return list<Event> */
    private function adjacent(GameMatch $match, int $source, Hex $center, string $mode): array
    {
        $changed = $match->board->applyToAdjacent($center, $mode, $source, fn (Hex $h) => ! $match->isProtected($h, $source));

        return array_map(fn (Hex $h) => new Event('tile_changed', ['hex' => $h->key(), 'owner' => $match->board->ownerOf($h)]), $changed);
    }

    private function hex(GameMatch $match, int $source, string $where, CardTarget $target): Hex
    {
        if ($where === 'self') {
            return $match->players[$source]->hex ?? throw new RuleViolation('Your Champion is not on the board.');
        }

        return $target->hex ?? ($target->player !== null ? $match->players[$target->player]->hex : null)
            ?? throw new RuleViolation('This card needs a tile to aim at.');
    }
}
