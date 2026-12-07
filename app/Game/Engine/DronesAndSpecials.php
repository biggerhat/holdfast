<?php

namespace App\Game\Engine;

use App\Game\Board\Terrain;
use App\Game\Hex\Hex;

/** Drones and the Juggernaut and Rootwarden abilities: item slots, drones, ram and overgrowth. Part of GameMatch: it relies on that class's state. */
trait DronesAndSpecials
{
    /** The owner of the drone hovering over this hex, if any. */
    public function droneAt(Hex $hex): ?int
    {
        foreach ($this->players as $id => $p) {
            if (in_array($hex->key(), $p->drones, true)) {
                return $id;
            }
        }

        return null;
    }

    /** The most Energy a player can hold: the rules' cap, plus any equipment that stores more. */
    public function energyCapOf(int $player): int
    {
        return $this->rules->energyCap + $this->passive($player, 'energy_cap');
    }

    /** Item slots: the rules' number, plus any equipment that makes room. */
    public function slotCapacity(int $player): int
    {
        return $this->rules->equipmentSlots + $this->passive($player, 'slots');
    }

    /** Equipment and drones share the same item slots. */
    public function slotsUsed(int $player): int
    {
        return count($this->players[$player]->equipment) + count($this->players[$player]->drones);
    }

    /** @return list<Event> A drone is gone: shot down, burst, or spent. */
    public function destroyDrone(int $owner, Hex $hex, ?int $by = null, string $why = 'destroyed'): array
    {
        $p = $this->players[$owner];
        $p->drones = array_values(array_diff($p->drones, [$hex->key()]));

        return [new Event('drone_destroyed', ['owner' => $owner, 'hex' => $hex->key(), 'by' => $by, 'why' => $why])];
    }

    /** @return list<Event> Every enemy drone touching $centre is destroyed. */
    public function destroyDronesAround(?Hex $centre, int $source): array
    {
        $events = [];
        foreach ($centre === null ? [] : $this->board->grid->neighbors($centre) as $n) {
            $owner = $this->droneAt($n);
            if ($owner !== null && $owner !== $source) {
                array_push($events, ...$this->destroyDrone($owner, $n, $source));
            }
        }

        return $events;
    }

    /** A hex a new drone may appear on: open ground, nobody there, room in the swarm. */
    private function assertDroneRoom(int $player, Hex $hex): void
    {
        $p = $this->players[$player];
        if ($this->slotsUsed($player) >= $this->slotCapacity($player)) {
            throw new RuleViolation('All your item slots are full: a drone takes one, like equipment does.');
        }
        if (! $this->board->grid->contains($hex) || ! $this->board->isPassable($hex) || $this->championAt($hex) !== null) {
            throw new RuleViolation('A drone needs an open tile.');
        }
    }

    /** The hexes a Champion crosses ramming another: the line between them, or null if something is in the way. @return ?list<Hex> */
    public function ramPath(int $player, int $victim): ?array
    {
        $from = $this->players[$player]->hex;
        $to = $this->players[$victim]->hex;
        if ($from === null || $to === null) {
            return null;
        }
        $line = $from->lineTo($to);
        for ($i = 1; $i < count($line); $i++) {
            if ($this->board->hasWall($line[$i - 1], $line[$i])) {
                return null;   // a wall stops the charge
            }
        }
        $path = array_slice($line, 1, -1);
        foreach ($path as $hex) {
            if (! $this->board->grid->contains($hex) || ! $this->board->isPassable($hex) || $this->championAt($hex) !== null) {
                return null;
            }
        }

        return array_values($path);
    }

    /** @return list<Event> Charge in a straight line to the target and shove it. */
    public function ram(int $source, int $victim): array
    {
        $path = $this->ramPath($source, $victim);
        $me = $this->players[$source];
        if ($path === null || ! $this->players[$victim]->isAlive()) {
            return [];
        }
        $from = $me->hex;
        $events = [];
        $taken = [];
        if ($path !== [] && $source === $this->activePlayerId()) {
            $this->hasMoved = true;
        }
        foreach ($path as $step) {
            $taken[] = $step;
            $me->hex = $step;
            $before = $this->board->ownerOf($step);
            if ($this->board->claim($step, $source) && $before !== $source) {
                $events[] = new Event('tile_claimed', ['hex' => $step->key(), 'owner' => $source, 'previous_owner' => $before]);
            }
            [$trapEvents, $halted] = $this->springTrap($source, $step, true);
            array_push($events, ...$trapEvents);
            if ($halted) {
                break;
            }
        }
        if ($taken !== []) {
            array_unshift($events, new Event('champion_moved', ['player' => $source, 'from' => $from->key(), 'path' => array_map(fn (Hex $h) => $h->key(), $taken)]));
        }
        if ($me->isAlive() && $me->hex->distanceTo($this->players[$victim]->hex) === 1) {
            array_push($events, ...$this->forceMove($source, $victim, 'push', 1));
        }

        return $events;
    }

    /** @return list<Event> A tile of yours grows over into Forest. */
    public function overgrow(int $player, Hex $hex): array
    {
        if ($this->board->ownerOf($hex) !== $player || $this->board->terrainAt($hex) !== Terrain::Plain) {
            throw new RuleViolation('Choose a plain tile you own.');
        }
        $this->board->setTerrain($hex, Terrain::Forest);

        return [new Event('tile_overgrown', ['player' => $player, 'hex' => $hex->key()])];
    }

    /** @return list<Event> A card puts a drone down. */
    public function placeDrone(int $player, Hex $hex): array
    {
        $this->assertDroneRoom($player, $hex);
        $this->players[$player]->drones[] = $hex->key();

        return [new Event('drone_deployed', ['player' => $player, 'hex' => $hex->key(), 'free' => true])];
    }

    /** @return list<Event> The drone on this hex is spent, and its tile is free for whatever the card does next. */
    public function sacrificeDrone(int $player, Hex $hex): array
    {
        if ($this->droneAt($hex) !== $player) {
            throw new RuleViolation('Choose one of your own drones.');
        }

        return $this->destroyDrone($player, $hex, $player, 'sacrificed');
    }

    private function assertDroneMovement(int $player): void
    {
        $this->assertActive($player);
        $p = $this->players[$player];
        if (! $this->hasPerk($player, 'swarm')) {
            throw new RuleViolation('You have no drones.');
        }
        if ($this->phase === Phase::Respawn || ($this->phase === Phase::Play && $this->bonusMovement <= 0 && ! $this->lateMove)) {
            throw new RuleViolation("You cannot do that during the {$this->phase->value} phase.");
        }
        if ($p->skipMoveThisTurn) {
            throw new RuleViolation('Your Champion cannot move this turn, and neither can the swarm.');
        }
    }

    /** @return list<Event> Spend 1 movement to launch a drone onto an open tile touching your Champion or another drone. */
    public function deployDrone(int $player, Hex $hex): array
    {
        $this->assertDroneMovement($player);
        $p = $this->players[$player];
        $this->assertDroneRoom($player, $hex);
        $touching = $p->hex->distanceTo($hex) === 1 || array_filter($p->drones, fn (string $k) => Hex::fromKey($k)->distanceTo($hex) === 1) !== [];   // drones fly: walls do not stop a launch
        if (! $touching) {
            throw new RuleViolation('A drone launches from your Champion or from another drone.');
        }
        if ($this->remainingMovement($player) < 1) {
            throw new RuleViolation('You have no movement left to spend on the swarm.');
        }
        $this->moved += 1;
        $this->hasMoved = true;
        $p->drones[] = $hex->key();

        return [new Event('drone_deployed', ['player' => $player, 'hex' => $hex->key(), 'free' => false])];
    }

    /** @return list<Event> Move one of your drones a hex, spending your movement. */
    public function moveDrone(int $player, Hex $from, Hex $to): array
    {
        $this->assertDroneMovement($player);
        $p = $this->players[$player];
        if (! in_array($from->key(), $p->drones, true)) {
            throw new RuleViolation('That is not one of your drones.');
        }
        if (! $this->board->grid->contains($to) || $from->distanceTo($to) !== 1) {
            throw new RuleViolation('A drone moves to an adjacent hex.');
        }
        if (! $this->board->isPassable($to) || $this->championAt($to) !== null) {
            throw new RuleViolation('That hex is occupied.');
        }
        $cost = $this->board->terrainAt($to)->moveCost();   // drones fly: walls do not stop them
        if ($cost > $this->remainingMovement($player)) {
            throw new RuleViolation('You have no movement left to spend on the swarm.');
        }
        $this->moved += $cost;
        $this->hasMoved = true;
        $p->drones = array_values(array_map(fn (string $k) => $k === $from->key() ? $to->key() : $k, $p->drones));

        return [new Event('drone_moved', ['player' => $player, 'from' => $from->key(), 'to' => $to->key()])];
    }
}
