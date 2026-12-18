<?php

namespace App\Game\Siege;

use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Hex\Hex;

/**
 * The Lapse: a co-op siege in which some of the defenders are secretly plants who want the core to fall. The table's secrets (roles, who
 * was voted out, the ballots, a plant's jams and skims) and the rules that move them live here; the engine decides when a wave goes.
 *
 * @mixin SiegeEngine
 */
trait Lapse
{
    /** The Lapse (`GameService::startSiege(lapse: true)`): a co-op siege in which some of the defenders are secretly plants who want the core to fall. */
    public bool $lapse = false;

    /** @var array<int, string> seat => `defender` or `plant`, drawn when the host begins and told only to the seat itself */
    public array $roles = [];

    /** @var array<int, string> the seats that were voted out or left, with the role that gave them away (the table is told at once) */
    public array $out = [];

    /** @var array<int, int> seat => the seat they would expel: counted when the wave is sent, and every wave starts afresh */
    public array $ballots = [];

    /** @var array<string, true> structures a plant has jammed: they hold their fire in the next wave */
    public array $jammed = [];

    /** @var list<int> the plants that have already sabotaged since the last wave (each gets one go a wave) */
    public array $sabotaged = [];

    /** @var list<int> the seats that said they would name nobody this time (a vote wave asks everyone to vote or abstain) */
    public array $abstained = [];

    /** @var list<int> the seats that quit or were taken off the table: gone for good. The others that are `out` were voted out and are ghosts: they still build and vote on boons. */
    public array $left = [];

    /** @var array<int, int> victim seat => gold a plant skimmed from them since the last wave: told only to the victim */
    public array $skims = [];

    /** Deal the plants: a few of the defenders, drawn at random, told only to themselves. */
    private function drawRoles(): void
    {
        $seats = range(1, $this->present);
        for ($i = count($seats) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$seats[$i], $seats[$j]] = [$seats[$j], $seats[$i]];
        }
        $plants = (int) ($this->rules->d['lapse']['plants'][$this->present] ?? 1);
        foreach ($seats as $i => $seat) {
            $this->roles[$seat] = $i < $plants ? 'plant' : 'defender';
        }
        ksort($this->roles);
    }

    /** @return list<int> the seats still at the table: not voted out and not gone */
    public function activeSeats(): array
    {
        return array_values(array_filter(range(1, $this->present), fn (int $seat) => ! isset($this->out[$seat])));
    }

    /** @return list<int> the seats of one role that are still at the table */
    private function activeWith(string $role): array
    {
        return array_values(array_filter($this->activeSeats(), fn (int $seat) => ($this->roles[$seat] ?? 'defender') === $role));
    }

    /** The plants win once they are as many as the defenders left. */
    public function plantsWin(): bool
    {
        return $this->lapse && $this->roles !== [] && count($this->activeWith('plant')) > count($this->activeWith('defender'));
    }

    /** Every plant is out and the rules say that ends it (`lapse.win_when_plants_caught`, off by default): the defenders win. */
    public function plantsCaught(): bool
    {
        return $this->lapse && $this->roles !== [] && (bool) ($this->rules->d['lapse']['win_when_plants_caught'] ?? false) && $this->activeWith('plant') === [];
    }

    /** @return ?string who won, `defenders` or `plants`, once it is over (a Lapse only) */
    public function side(): ?string
    {
        if (! $this->lapse || ! $this->isFinished()) {
            return null;
        }

        return $this->lives > 0 && ! $this->plantsWin() ? 'defenders' : 'plants';
    }

    /**
     * Is the next wave one the table must vote before (`lapse.vote_every`: every third)? Votes are taken, and counted, only then.
     */
    public function voteWave(): bool
    {
        $every = (int) ($this->rules->d['lapse']['vote_every'] ?? 0);

        return $this->lapse && ! $this->open && $every > 0 && ($this->wave + 1) % $every === 0;
    }

    /** Has this seat cast its vote, or said it would name nobody? */
    public function voted(int $seat): bool
    {
        return isset($this->ballots[$seat]) || in_array($seat, $this->abstained, true);
    }

    /** A seat voted out of the siege: it has no Champion on the board, but it keeps its purse and what it built. */
    public function isGhost(int $seat): bool
    {
        return isset($this->out[$seat]) && ! in_array($seat, $this->left, true);
    }

    /** @throws RuleViolation unless this seat may vote on the expulsion now */
    private function needBallot(int $seat): void
    {
        $this->needLapse();
        if (! $this->voteWave()) {
            throw new RuleViolation('There is no vote before this wave: the table votes every '.(int) $this->rules->d['lapse']['vote_every'].' waves.');
        }
        if (! in_array($seat, $this->activeSeats(), true)) {
            throw new RuleViolation('Only those still at the table vote on who goes.');
        }
    }

    /** Name the seat you would expel before this wave (0 takes the vote back). @return list<Event> */
    private function vote(int $seat, int $target): array
    {
        $this->needBallot($seat);
        $this->abstained = array_values(array_diff($this->abstained, [$seat]));
        if ($target === 0) {
            unset($this->ballots[$seat]);
        } elseif ($target === $seat || ! in_array($target, $this->activeSeats(), true)) {
            throw new RuleViolation('Vote for another defender at the table.');
        } else {
            $this->ballots[$seat] = $target;
        }

        return [new Event('voted', [])];
    }

    /** Say you would name nobody this time: the vote is asked of everyone, and this counts as yours. @return list<Event> */
    private function abstain(int $seat): array
    {
        $this->needBallot($seat);
        unset($this->ballots[$seat]);
        if (! in_array($seat, $this->abstained, true)) {
            $this->abstained[] = $seat;
        }

        return [new Event('voted', [])];
    }

    /** A plant holds a tower's fire for the next wave. @return list<Event> */
    private function jam(int $seat, Hex $hex): array
    {
        $this->plantsOnly($seat);
        $s = $this->structures[$hex->key()] ?? null;
        if ($s === null || ! in_array($s['kind'], ['post', ...array_keys(array_filter($this->rules->d['structures'], fn (array $x) => isset($x['levels'][0]['every'])))], true)) {
            throw new RuleViolation('Only a tower that shoots can be jammed.');
        }
        $this->jammed[$hex->key()] = true;
        $this->sabotaged[] = $seat;

        return [new Event('noted', [], $seat)];   // private to the plant: nobody else is told that anything happened
    }

    /** A plant takes gold from another defender's purse. @return list<Event> */
    private function skim(int $seat, int $victim): array
    {
        $this->plantsOnly($seat);
        if ($victim === $seat || ! in_array($victim, $this->activeSeats(), true)) {
            throw new RuleViolation('Pick another defender at the table.');
        }
        $this->flush();
        $took = min((int) $this->rules->d['lapse']['skim_gold'], $this->seatData[$victim]['gold']);
        $this->seatData[$victim]['gold'] -= $took;
        $this->seatData[$seat]['gold'] += $took;
        $this->load();
        $this->skims[$victim] = ($this->skims[$victim] ?? 0) + $took;
        $this->sabotaged[] = $seat;

        return [new Event('noted', [], $seat)];   // private to the plant: nobody else is told that anything happened
    }

    private function needLapse(): void
    {
        if (! $this->lapse || $this->open) {
            throw new RuleViolation('There is nothing to do that with.');
        }
    }

    private function plantsOnly(int $seat): void
    {
        $this->needLapse();
        if (($this->roles[$seat] ?? null) !== 'plant') {
            throw new RuleViolation('There is nothing to do that with.');
        }
        if (in_array($seat, $this->sabotaged, true)) {
            throw new RuleViolation('You have done enough for one wave.');
        }
    }

    /**
     * The wave is sent, and it was a vote wave: whoever more than half the table named is voted out, whatever they were (the role is told to
     * everyone). A defender named by mistake goes too: the vote has to cost something.
     *
     * @return ?array{seat: int, role: string}
     */
    private function expel(): ?array
    {
        $active = $this->activeSeats();
        $counts = array_count_values(array_filter($this->ballots, fn (int $by) => in_array($by, $active, true), ARRAY_FILTER_USE_KEY));
        $this->ballots = [];
        $this->abstained = [];
        arsort($counts);
        $target = (int) (array_key_first($counts) ?? 0);
        if ($target === 0 || count($active) >= $counts[$target] * 2) {
            return null;
        }

        return $this->leave($target);
    }

    /**
     * A defender goes. Voted out, they become a ghost (`$gone` false): their Champion comes off the board, what they built keeps shooting and
     * stays theirs, and they can still build and vote on boons. Quit or taken off the siege (`$gone`), they are done.
     *
     * @return array{seat: int, role: string}
     */
    private function leave(int $seat, bool $gone = false): array
    {
        $role = $this->roles[$seat] ?? 'defender';
        $this->out[$seat] = $role;
        if ($gone && ! in_array($seat, $this->left, true)) {
            $this->left[] = $seat;
        }
        $this->flush();
        $this->seatData[$seat]['hex'] = null;
        $this->seatData[$seat]['armed'] = false;
        $this->load();
        $this->ballots = array_filter($this->ballots, fn (int $for, int $by) => $by !== $seat && $for !== $seat, ARRAY_FILTER_USE_BOTH);
        $this->abstained = array_values(array_diff($this->abstained, [$seat]));
        $this->ready = array_values(array_diff($this->ready, [$seat]));
        unset($this->boonVotes[$seat]);
        if ($this->offer !== null) {
            $this->resolveBoons();   // the vote that was waiting on them may be settled now
        }

        return ['seat' => $seat, 'role' => $role];
    }
}
