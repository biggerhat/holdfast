<?php

namespace App\Game\Engine;

/** Coach effects: cloak, veil, renown, hand cutting and forecasts. Part of GameMatch: it relies on that class's state. */
trait CoachStatuses
{
    /** @return list<Event> The enemy cannot Move on its next turn. */
    public function rootPlayer(int $victim): array
    {
        $this->players[$victim]->rooted = true;

        return [new Event('rooted', ['player' => $victim])];
    }

    /** @return list<Event> The enemy cannot play Reactions for the rest of this turn. */
    public function silencePlayer(int $victim): array
    {
        $this->players[$victim]->silenced = true;

        return [new Event('silenced', ['player' => $victim])];
    }

    public const MAX_RENOWN = 6;

    /** @return list<Event> Hidden from anything beyond arm's length, until the player's next turn. */
    public function cloakPlayer(int $player, bool $on = true): array
    {
        $this->players[$player]->cloaked = $on;

        return [new Event($on ? 'cloaked' : 'decloaked', ['player' => $player])];
    }

    /** @return list<Event> The hand size and discard pile are hidden from everyone else until the player's next turn. */
    public function veilPlayer(int $player): array
    {
        $this->players[$player]->veiled = true;

        return [new Event('veiled', ['player' => $player])];
    }

    /** @return list<Event> */
    public function gainRenown(int $player, int $amount): array
    {
        $p = $this->players[$player];
        $before = $p->renown;
        $p->renown = min(self::MAX_RENOWN, $p->renown + $amount);

        return [new Event('renown_changed', ['player' => $player, 'renown' => $p->renown, 'amount' => $p->renown - $before])];
    }

    /** @return list<Event> */
    public function spendRenown(int $player): array
    {
        $spent = $this->players[$player]->renown;
        $this->players[$player]->renown = 0;

        return $spent === 0 ? [] : [new Event('renown_changed', ['player' => $player, 'renown' => 0, 'amount' => -$spent])];
    }

    /** @return list<Event> The enemy draws fewer cards at the start of its next turn. */
    public function cutHand(int $victim, int $amount): array
    {
        $this->players[$victim]->handCut += $amount;

        return [new Event('hand_cut', ['player' => $victim, 'amount' => $amount])];
    }

    /** @return list<Event> The enemy discards the most expensive card in their hand (the first of them, when tied). */
    public function discardCostliest(int $victim): array
    {
        $deck = $this->players[$victim]->deck;
        $best = null;
        $bestCost = -1;
        foreach ($deck->hand as $instance) {
            $cost = $this->registry->card($deck->definitionId($instance))->cost;
            if ($cost > $bestCost) {
                [$best, $bestCost] = [$instance, $cost];
            }
        }
        if ($best === null) {
            return [];
        }
        $id = $deck->definitionId($best);
        $deck->discardFromHand($best);

        return [new Event('cards_discarded', ['player' => $victim, 'cards' => [$id]])];
    }

    /** @return list<Event> The top card of the draw pile goes to the bottom. */
    public function cullTop(int $player): array
    {
        $deck = $this->players[$player]->deck;
        if (count($deck->draw) < 2) {
            return [];
        }
        $deck->draw[] = array_shift($deck->draw);
        $deck->draw = array_values($deck->draw);
        $this->players[$player]->peek = max(0, $this->players[$player]->peek - 1);

        return [new Event('card_culled', ['player' => $player])];
    }

    /** @param  array<string, mixed>  $f @return list<Event> Name what the next opponent will do this coming turn. */
    public function setForecast(int $player, array $f): array
    {
        $this->players[$player]->forecast = $f;

        return [new Event('forecast_set', ['player' => $player, 'kind' => $f['kind']])];
    }

    /** Did the player whose turn just ended do what $kind predicts? */
    private function forecastHit(string $kind, int $actor, int $forecaster): bool
    {
        return match ($kind) {
            'attack' => $this->turn['attacks'] >= 1,
            'quiet' => $this->turn['attacks'] === 0,
            'barrage' => $this->turn['cards'] >= 3,
            'rush' => $this->moved >= 3,
            'approach' => ($this->players[$actor]->hex?->distanceTo($this->players[$forecaster]->hex ?? $this->players[$actor]->hex) ?? 9) <= 2,
            default => false,
        };
    }

    /** @return list<Event> Settle every forecast made about the turn that just ended. */
    private function settleForecasts(int $actor): array
    {
        $events = [];
        foreach ($this->players as $id => $p) {
            if ($id === $actor || $p->forecast === null || ! $p->isAlive()) {
                continue;
            }
            $f = $p->forecast;
            $p->forecast = null;
            $hit = $this->forecastHit($f['kind'], $actor, $id);
            $events[] = new Event('forecast_resolved', ['player' => $id, 'kind' => $f['kind'], 'hit' => $hit]);
            if (! $hit) {
                continue;
            }
            if (($f['draw'] ?? 0) > 0) {
                array_push($events, ...$this->drawCards($id, $f['draw']));
            }
            if (($f['heal'] ?? 0) > 0) {
                $before = $p->health;
                $p->health = min($p->stats->health, $p->health + $f['heal']);
                $events[] = new Event('healed', ['player' => $id, 'amount' => $p->health - $before, 'health' => $p->health]);
            }
            if (($f['damage'] ?? 0) > 0 && $this->players[$actor]->isAlive()) {
                array_push($events, ...$this->dealDamage($actor, $f['damage'], $id));
            }
        }

        return $events;
    }
}
