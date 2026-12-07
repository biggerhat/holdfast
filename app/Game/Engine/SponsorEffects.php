<?php

namespace App\Game\Engine;

/** Sponsor effects: stealing, charging and paying out equipment, deferred Energy and bounties. Part of GameMatch: it relies on that class's state. */
trait SponsorEffects
{
    /** @return list<Event> Take a piece of an enemy's equipment for yourself, or destroy it if you have no room. */
    public function stealEquipment(int $thief, int $victim, int $instance): array
    {
        $item = $this->equipmentOf($victim, $instance) ?? throw new RuleViolation('They have no such equipment in play.');
        $events = $this->removeEquipment($victim, $instance, 'stolen');
        if ($this->slotsUsed($thief) >= $this->slotCapacity($thief)) {
            return $events;   // nowhere to put it: it is simply gone
        }
        $new = 100000 + $victim * 1000 + $instance;
        $this->players[$thief]->equipment[] = ['instance' => $new, 'card' => $item['card'], 'charge' => $item['charge'], 'stolen' => true];
        $events[] = new Event('equipment_stolen', ['player' => $thief, 'from' => $victim, 'card' => $item['card']]);

        return $events;
    }

    /** @return list<Event> Every piece of the player's equipment gains charge (never past what it can cash in). */
    public function chargeAll(int $player, int $amount): array
    {
        foreach ($this->players[$player]->equipment as &$e) {
            $cap = $this->registry->card($e['card'])->equipment['cash_in']['cost'] ?? 99;
            $e['charge'] = min($cap + 2, $e['charge'] + $amount);
        }
        unset($e);

        return [new Event('equipment_charged', ['player' => $player, 'amount' => $amount])];
    }

    /** @return list<Event> Energy that arrives at the start of your turn after next. */
    public function deferEnergy(int $player, int $amount, int $turns): array
    {
        $this->players[$player]->deferred[] = ['turns' => $turns, 'amount' => $amount];

        return [new Event('energy_invested', ['player' => $player, 'amount' => $amount, 'turns' => $turns])];
    }

    /** @return list<Event> The next player to damage the victim is paid. */
    public function placeBounty(int $victim, int $amount): array
    {
        $this->players[$victim]->bounty += $amount;

        return [new Event('bounty_set', ['player' => $victim, 'amount' => $this->players[$victim]->bounty])];
    }

    /** @return list<Event> Equipment payouts for a big hit or a won struggle, and any bounty on the victim. */
    private function payouts(int $player, string $on, int $amount = 0): array
    {
        $events = [];
        foreach ($this->players[$player]->equipment as $item) {
            $pay = $this->registry->card($item['card'])->equipment['payout'] ?? null;
            if ($pay !== null && $pay['on'] === $on && $amount >= ($pay['min'] ?? 0)) {
                $gained = $this->gainEnergy($player, $pay['energy']);
                $events[] = new Event('energy_gained', ['player' => $player, 'amount' => $gained, 'energy' => $this->players[$player]->energy]);
            }
        }

        return $events;
    }
}
