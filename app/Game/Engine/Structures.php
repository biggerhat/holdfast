<?php

namespace App\Game\Engine;

use App\Game\Hex\Hex;

/** Towers, Depots and Barricades: things bought with Energy on tiles you own. Part of GameMatch. */
trait Structures
{
    public const STRUCTURES = ['tower', 'depot', 'barricade'];

    public function structureCost(string $kind): int
    {
        return match ($kind) {
            'tower' => $this->rules->towerCost,
            'depot' => $this->rules->depotCost,
            default => $this->rules->barricadeCost,
        };
    }

    public function structuresOf(int $player): int
    {
        return count(array_filter($this->board->structures(), fn (array $s) => $s['owner'] === $player));
    }

    /**
     * Build on a tile you own, once a turn. A Tower gives +1 Range to your Champion within 2 tiles of it, a Depot pays 1 Energy
     * at the start of your turn, and a Barricade puts a wall on the edge between the tile and the neighbour $toward.
     *
     * @return list<Event>
     */
    public function buildStructure(int $player, string $kind, Hex $hex, ?Hex $toward = null): array
    {
        $this->assertActive($player, Phase::Play);
        if ($this->pending !== null) {
            throw new RuleViolation('Answer the waiting card first.');
        }
        if (! in_array($kind, self::STRUCTURES, true) || $this->rules->maxStructures <= 0) {
            throw new RuleViolation('You cannot build that.');
        }
        if ($this->builtThisTurn) {
            throw new RuleViolation('You can build once a turn.');
        }
        if (! $this->board->grid->contains($hex) || $this->board->ownerOf($hex) !== $player) {
            throw new RuleViolation('Build on a tile you own.');
        }
        if ($kind === 'barricade') {
            if ($toward === null || ! $this->board->grid->contains($toward) || $hex->distanceTo($toward) !== 1) {
                throw new RuleViolation('Pick the neighbouring tile the wall should face.');
            }
            if ($this->board->hasWall($hex, $toward)) {
                throw new RuleViolation('There is already a wall there.');
            }
        } else {
            if ($this->board->structureStanding($hex) !== null) {
                throw new RuleViolation($this->board->structureStanding($hex)['owner'] === $player ? 'There is already a structure on that tile.' : 'Capture or dismantle the structure there first.');
            }
            if ($this->structuresOf($player) >= $this->rules->maxStructures) {
                throw new RuleViolation("You can keep {$this->rules->maxStructures} structures standing.");
            }
        }
        $cost = $this->structureCost($kind);
        $this->spendEnergy($player, $cost);
        $this->builtThisTurn = true;
        if ($kind === 'barricade') {
            $this->board->addWall($hex, $toward);
        } else {
            $this->board->build($hex, $player, $kind);
        }

        return [new Event('structure_built', ['player' => $player, 'kind' => $kind, 'hex' => $hex->key(), 'toward' => $toward?->key(), 'cost' => $cost])];
    }

    /**
     * A structure left on a tile you now own, from someone else: pay what it cost to build to make it yours ('capture') or to
     * tear it down ('dismantle'). It takes your build for the turn.
     *
     * @return list<Event>
     */
    public function takeStructure(int $player, Hex $hex, string $mode): array
    {
        $this->assertActive($player, Phase::Play);
        if ($this->pending !== null) {
            throw new RuleViolation('Answer the waiting card first.');
        }
        if ($this->builtThisTurn) {
            throw new RuleViolation('You can build once a turn.');
        }
        $s = $this->board->grid->contains($hex) ? $this->board->structureStanding($hex) : null;
        if ($s === null || $s['owner'] === $player || $this->areAllies($s['owner'], $player) || $this->board->ownerOf($hex) !== $player) {
            throw new RuleViolation('Pick one of your tiles that holds an enemy structure.');
        }
        if (! in_array($mode, ['capture', 'dismantle'], true)) {
            throw new RuleViolation('Capture it or dismantle it.');
        }
        if ($mode === 'capture' && $this->structuresOf($player) >= $this->rules->maxStructures) {
            throw new RuleViolation("You can keep {$this->rules->maxStructures} structures standing.");
        }
        $cost = $this->structureCost($s['kind']);
        $this->spendEnergy($player, $cost);
        $this->builtThisTurn = true;
        if ($mode === 'capture') {
            $this->board->build($hex, $player, $s['kind']);
        } else {
            $this->board->removeStructure($hex);
        }

        return [new Event('structure_taken', ['player' => $player, 'mode' => $mode, 'kind' => $s['kind'], 'hex' => $hex->key(), 'cost' => $cost, 'from' => $s['owner']])];
    }

    /** +1 Range while a Tower you hold stands within 2 tiles of your Champion. */
    public function towerRange(int $player): int
    {
        $at = $this->players[$player]->hex;
        if ($at === null) {
            return 0;
        }
        foreach ($this->board->structures() as $key => $s) {
            if ($s['owner'] === $player && $s['kind'] === 'tower' && Hex::fromKey($key)->distanceTo($at) <= 2) {
                return 1;
            }
        }

        return 0;
    }

    public function depotIncome(int $player): int
    {
        return count(array_filter($this->board->structures(), fn (array $s) => $s['owner'] === $player && $s['kind'] === 'depot'));
    }
}
