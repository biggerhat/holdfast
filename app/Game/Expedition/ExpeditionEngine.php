<?php

namespace App\Game\Expedition;

use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\Rand;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Skirmish\SkirmishBot;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;

/**
 * Expedition: a run with one Champion and the recruits it picks up, up a branching map of fights, elites, rests, shops
 * and events to a boss (`resources/game/expedition.json`). Fights are Skirmish fights (`SkirmishEngine`) against
 * Gauntlet units and beasts, played by `SkirmishBot`; Health carries from one to the next, and a recruit that falls is
 * gone. One seat; it ends with the party wiped (no winner) or the boss beaten (seat 1 wins).
 */
final class ExpeditionEngine implements GameEngine
{
    /** @var array{nodes: list<array{id: int, row: int, col: int, kind: string}>, edges: list<array{0: int, 1: int}>} */
    public array $map;

    public ?int $at = null;

    /** @var list<int> the places visited, in order */
    public array $path = [];

    /** @var list<array{id: string, kind: string, name: string, tier?: int, hp: int, max: int, stats: array<string, mixed>}> the Champion first */
    public array $party = [];

    public int $gold;

    /** @var list<string> */
    public array $relics = [];

    /** map, fight, reward, rest, shop, event or over */
    public string $phase = 'map';

    /** @var ?array<string, mixed> the fight under way (a SkirmishEngine's state) */
    public ?array $fight = null;

    /** @var list<array<string, mixed>> what is offered now: rewards, or the shop's stock */
    public array $offer = [];

    public ?string $event = null;

    public ?bool $won = null;

    public int $fights = 0;

    private int $draws = 0;

    /** @var array<string, mixed> */
    private readonly array $r;

    public function __construct(public readonly int $seed, public readonly string $champion, private readonly UnitRegistry $units)
    {
        $this->r = json_decode((string) file_get_contents(resource_path('game/expedition.json')), true, flags: JSON_THROW_ON_ERROR);
        $c = SkirmishRules::default()->champion($champion);
        $this->map = ExpeditionMap::generate($seed, $this->r);
        $this->gold = (int) $this->r['start_gold'];
        $this->party[] = ['id' => $champion, 'kind' => 'champion', 'name' => '', 'hp' => $c['hp'], 'max' => $c['hp'], 'stats' => ['speed' => $c['speed'], 'range' => $c['range'], 'attack' => $c['attack'], 'ability' => $c['ability']]];
        // two recruits to start: tier 1 units, drawn from the seed
        foreach ($this->draw(1, 2) as $u) {
            $this->party[] = $this->recruit($u);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->r;
    }

    public function awaitedSeat(): int
    {
        return 1;
    }

    public function isAnswering(): bool
    {
        return false;
    }

    public function isFinished(): bool
    {
        return $this->phase === 'over';
    }

    public function turnNumber(): int
    {
        return $this->fights;
    }

    public function winnerSeat(): ?int
    {
        return $this->won ? 1 : null;
    }

    /** @return list<Event> the expedition ends where it stands, lost */
    public function quit(int $seat): array
    {
        if ($seat !== 1) {
            throw new RuleViolation('This is not your expedition.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('The expedition is over.');
        }
        $this->phase = 'over';
        $this->won = false;

        return [new Event('expedition_over', ['won' => false, 'floor' => $this->floor(), 'quit' => true])];
    }

    public function forceAdvance(): array
    {
        return match ($this->phase) {
            'map' => $this->choose($this->next()[0] ?? -1),
            'fight' => $this->fightAct(['type' => 'end_turn']),
            'event' => $this->answer(count($this->eventDef()['options']) - 1),
            default => $this->leave(),
        };
    }

    /** The floor reached: the row of the place you are at, counted from 1 (0 before the first). */
    public function floor(): int
    {
        return $this->at === null ? 0 : $this->map['nodes'][$this->at]['row'] + 1;
    }

    /** @return list<int> the places you may go next */
    public function next(): array
    {
        if ($this->at === null) {
            return array_values(array_map(fn (array $n) => $n['id'], array_filter($this->map['nodes'], fn (array $n) => $n['row'] === 0)));
        }

        return array_values(array_map(fn (array $e) => $e[1], array_filter($this->map['edges'], fn (array $e) => $e[0] === $this->at)));
    }

    public function act(int $seat, array $action): array
    {
        if ($seat !== 1) {
            throw new RuleViolation('This is not your expedition.');
        }
        if ($this->isFinished()) {
            throw new RuleViolation('The expedition is over.');
        }
        $type = $action['type'] ?? null;
        if (in_array($type, ['move', 'attack', 'ability', 'end_turn'], true)) {
            return $this->fightAct($action);
        }

        return match ($type) {
            'go' => $this->choose((int) ($action['node'] ?? -1)),
            'pick' => $this->pick((int) ($action['index'] ?? -1)),
            'buy' => $this->buy((int) ($action['index'] ?? -1)),
            'rest' => $this->rest(),
            'choose' => $this->answer((int) ($action['index'] ?? -1)),
            'leave' => $this->leave(),
            default => throw new RuleViolation('Unknown action.'),
        };
    }

    // ---- the map ----------------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function choose(int $node): array
    {
        $this->assertPhase('map');
        if (! in_array($node, $this->next(), true)) {
            throw new RuleViolation('You cannot go there from here.');
        }
        $this->at = $node;
        $this->path[] = $node;
        $kind = $this->map['nodes'][$node]['kind'];
        match ($kind) {
            'fight', 'elite', 'boss' => $this->beginFight($kind),
            'rest' => $this->phase = 'rest',
            'shop' => $this->openShop(),
            'event' => $this->beginEvent(),
            default => null,
        };

        return [new Event('expedition_go', ['node' => $node, 'kind' => $kind])];
    }

    // ---- fights -----------------------------------------------------------------------------------------------

    private function beginFight(string $kind): void
    {
        $floor = $this->floor();
        $e = $this->r['enemy'];
        $count = min((int) $e['max'], (int) $e['count'] + intdiv($floor - 1, (int) $e['more_every']) + ($kind === 'elite' ? 1 : 0));
        $tier = min(5, 1 + intdiv($floor - 1, (int) $e['tier_every']));
        $hpPct = 100 + (int) $e['hp_pct_per_floor'] * ($floor - 1) + ($kind === 'elite' ? (int) $e['elite_hp_pct'] : 0);
        $enemies = [];
        if ($kind === 'boss') {
            $beasts = array_values($this->units->beasts());
            $b = $beasts[Rand::draw($this->seed, 7777, count($beasts))];
            $enemies[] = $this->scaled($this->unitPiece($b, 1), intdiv($hpPct * 3, 2));
            $count = 2;
            $tier = 3;
        }
        foreach ($this->draw($tier, $count) as $u) {
            $enemies[] = $this->scaled($this->unitPiece($u, max(1, $tier - 2)), $hpPct);
        }
        $pieces = [];
        foreach ($this->party as $i => $m) {
            $pieces[] = ['seat' => 1, 'id' => $m['id'], 'name' => $m['name'], 'hp' => $m['hp'], 'max' => $m['max'], 'hex' => $this->r['starts']['1'][$i], 'stats' => $this->withRelics($m), 'member' => $i];
        }
        foreach (array_slice($enemies, 0, count($this->r['starts']['2'])) as $i => $en) {
            $pieces[] = ['seat' => 2, ...$en, 'hex' => $this->r['starts']['2'][$i]];
        }
        $fight = SkirmishEngine::withPieces($pieces, null, (int) $this->r['round_limit'], overload: false);
        $fight->timeWinner = 1;   // an enemy that cannot finish you by then withdraws
        $this->fight = $fight->toArray();
        $this->fight['kind'] = $kind;
        $this->phase = 'fight';
    }

    /** @param  array<string, mixed>  $action @return list<Event> */
    private function fightAct(array $action): array
    {
        $this->assertPhase('fight');
        $kind = $this->fight['kind'];
        $f = SkirmishEngine::fromArray((array) $this->fight);
        $events = $f->act(1, $action);
        $bot = new SkirmishBot;
        for ($i = 0; $i < 20 && ! $f->isFinished() && $f->active === 2; $i++) {
            if (! $bot->act($f)) {
                $f->forceAdvance();
            }
        }
        $this->fight = [...$f->toArray(), 'kind' => $kind];
        if ($f->isFinished()) {
            array_push($events, ...$this->endFight($f, $kind));
        }

        return $events;
    }

    /** @return list<Event> */
    private function endFight(SkirmishEngine $f, string $kind): array
    {
        $this->fights++;
        if ($f->winnerSeat() !== 1) {
            $this->phase = 'over';
            $this->won = false;

            return [new Event('expedition_over', ['won' => false, 'floor' => $this->floor()])];
        }
        // Health carries on; a recruit that fell is gone, the Champion gets up on 1
        $survivors = [];
        foreach ($f->pieces as $p) {
            if ($p['seat'] !== 1) {
                continue;
            }
            $member = $p['member'] ?? 0;
            $m = $this->party[$member];
            if ($p['hex'] === null && $m['kind'] !== 'champion') {
                continue;
            }
            $m['hp'] = max(1, $p['hp']);
            $survivors[$member] = $m;
        }
        ksort($survivors);
        $this->party = array_values($survivors);
        $heal = $this->bonus('heal_after');
        foreach ($this->party as $i => $m) {
            $this->party[$i]['hp'] = min($m['max'], $m['hp'] + $heal + (int) ceil($m['max'] * (int) $this->r['patch_up_pct'] / 100));
        }
        if ($kind === 'boss') {
            $this->phase = 'over';
            $this->won = true;

            return [new Event('expedition_over', ['won' => true, 'floor' => $this->floor()])];
        }
        $this->gold += (int) ($this->r['gold'][$kind] ?? 0) + $this->bonus('gold_after');
        // the spoils: a recruit, a relic or mending; an elite always offers a relic
        $this->offer = [
            ['type' => 'recruit', 'unit' => $this->draw(min(5, 1 + intdiv($this->floor(), 3)), 1)[0]['id']],
            ['type' => 'relic', 'relic' => $this->drawRelic()],
            ['type' => 'heal', 'pct' => (int) $this->r['heal_pct']],
        ];
        $this->offer = array_values(array_filter($this->offer, fn (array $o) => $o['type'] !== 'relic' || $o['relic'] !== null));
        $this->phase = 'reward';

        return [new Event('expedition_won_fight', ['floor' => $this->floor()])];
    }

    // ---- between fights ---------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function pick(int $index): array
    {
        $this->assertPhase('reward');
        $o = $this->offer[$index] ?? throw new RuleViolation('Pick one of the three.');
        $this->take($o);
        $this->offer = [];
        $this->phase = 'map';

        return [new Event('expedition_pick', $o)];
    }

    /** @param  array<string, mixed>  $o */
    private function take(array $o): void
    {
        match ($o['type']) {
            'recruit' => $this->addRecruit($this->units->unit($o['unit'])),
            'relic' => $this->addRelic((string) $o['relic']),
            'heal' => $this->healAll((int) $o['pct']),
            default => null,
        };
    }

    private function openShop(): void
    {
        $this->offer = [
            ['type' => 'recruit', 'unit' => $this->draw(min(5, 1 + intdiv($this->floor(), 3)), 1)[0]['id'], 'price' => (int) $this->r['prices']['recruit']],
            ['type' => 'recruit', 'unit' => $this->draw(min(5, 2 + intdiv($this->floor(), 3)), 1)[0]['id'], 'price' => (int) $this->r['prices']['recruit'] + 10],
            ['type' => 'relic', 'relic' => $this->drawRelic(), 'price' => (int) $this->r['prices']['relic']],
            ['type' => 'heal', 'pct' => (int) $this->r['heal_pct'], 'price' => (int) $this->r['prices']['heal']],
        ];
        $this->offer = array_values(array_filter($this->offer, fn (array $o) => $o['type'] !== 'relic' || $o['relic'] !== null));
        $this->phase = 'shop';
    }

    /** @return list<Event> */
    private function buy(int $index): array
    {
        $this->assertPhase('shop');
        $o = $this->offer[$index] ?? throw new RuleViolation('That is not for sale.');
        if ($this->gold < $o['price']) {
            throw new RuleViolation("That costs {$o['price']} gold.");
        }
        $this->gold -= $o['price'];
        $this->take($o);
        array_splice($this->offer, $index, 1);

        return [new Event('expedition_buy', $o)];
    }

    /** @return list<Event> */
    private function rest(): array
    {
        $this->assertPhase('rest');
        $this->healAll((int) $this->r['rest_heal_pct']);
        $this->phase = 'map';

        return [new Event('expedition_rest', [])];
    }

    private function beginEvent(): void
    {
        $this->event = $this->r['events'][Rand::draw($this->seed, 8000 + (int) $this->at, count($this->r['events']))]['id'];
        $this->phase = 'event';
    }

    /** @return array<string, mixed> */
    public function eventDef(): array
    {
        foreach ($this->r['events'] as $e) {
            if ($e['id'] === $this->event) {
                return $e;
            }
        }

        throw new \LogicException("No event {$this->event}.");
    }

    /** @return list<Event> */
    private function answer(int $index): array
    {
        $this->assertPhase('event');
        $opt = $this->eventDef()['options'][$index] ?? throw new RuleViolation('Choose one of the answers.');
        $fx = $opt['effects'];
        if (($fx['gold'] ?? 0) < 0 && $this->gold < -$fx['gold']) {
            throw new RuleViolation('You cannot afford that.');
        }
        $this->gold += (int) ($fx['gold'] ?? 0);
        if (isset($fx['damage'])) {
            foreach ($this->party as $i => $m) {
                $this->party[$i]['hp'] = max(1, $m['hp'] - (int) $fx['damage']);
            }
        }
        if (isset($fx['heal_pct'])) {
            $this->healAll((int) $fx['heal_pct']);
        }
        if (isset($fx['recruit'])) {
            $this->addRecruit($this->draw(min(5, 1 + intdiv($this->floor(), 3)), 1)[0]);
        }
        if (isset($fx['relic']) && ($relic = $this->drawRelic()) !== null) {
            $this->addRelic($relic);
        }
        $this->event = null;
        $this->phase = 'map';

        return [new Event('expedition_event', ['option' => $index])];
    }

    /** @return list<Event> */
    private function leave(): array
    {
        if (! in_array($this->phase, ['reward', 'shop', 'rest'], true)) {
            throw new RuleViolation('There is nothing to leave.');
        }
        $this->offer = [];
        $this->phase = 'map';

        return [new Event('expedition_leave', [])];
    }

    // ---- the party --------------------------------------------------------------------------------------------

    public function partyMax(): int
    {
        return (int) $this->r['party_max'] + $this->bonus('party');
    }

    /** @param  array<string, mixed>  $u */
    private function addRecruit(array $u): void
    {
        if (count($this->party) >= $this->partyMax()) {
            throw new RuleViolation('Your party is full.');
        }
        $this->party[] = $this->recruit($u);
    }

    /** @param  array<string, mixed>  $u @return array{id: string, kind: string, name: string, tier: int, hp: int, max: int, stats: array<string, mixed>} */
    private function recruit(array $u): array
    {
        $p = $this->unitPiece($u, 1);
        $extra = $this->bonus('hp');

        return ['id' => $p['id'], 'kind' => 'unit', 'name' => $p['name'], 'tier' => (int) $u['tier'], 'hp' => $p['hp'] + $extra, 'max' => $p['max'] + $extra, 'stats' => $p['stats']];
    }

    private function addRelic(string $id): void
    {
        $this->relics[] = $id;
        $hp = (int) ($this->relic($id)['bonus']['hp'] ?? 0);
        foreach ($this->party as $i => $m) {
            $this->party[$i]['max'] += $hp;
            $this->party[$i]['hp'] += $hp;
        }
    }

    private function healAll(int $pct): void
    {
        foreach ($this->party as $i => $m) {
            $this->party[$i]['hp'] = min($m['max'], $m['hp'] + (int) ceil($m['max'] * $pct / 100));
        }
    }

    /** @param  array<string, mixed>  $m @return array<string, mixed> a member's numbers with the relics on */
    private function withRelics(array $m): array
    {
        $s = $m['stats'];
        $s['attack'] += $this->bonus('attack');
        if ($s['range'] >= 2) {
            $s['range'] += $this->bonus('ranged_range');
        }
        if ($m['kind'] === 'champion') {
            $s['speed'] += $this->bonus('champion_speed');
            if ($s['ability'] !== null) {
                $s['ability']['cooldown'] = max(1, $s['ability']['cooldown'] + $this->bonus('cooldown'));
            }
        }

        return $s;
    }

    private function bonus(string $key): int
    {
        return array_sum(array_map(fn (string $id) => (int) ($this->relic($id)['bonus'][$key] ?? 0), $this->relics));
    }

    /** @return array<string, mixed> */
    public function relic(string $id): array
    {
        foreach ($this->r['relics'] as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }

        throw new \InvalidArgumentException("No relic {$id}.");
    }

    // ---- drawing from the seed ------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> `count` Gauntlet units of a tier (or the nearest below that has any) */
    private function draw(int $tier, int $count): array
    {
        $pool = [];
        for ($t = $tier; $pool === [] && $t >= 1; $t--) {
            $pool = array_values(array_filter($this->units->units(), fn (array $u) => (int) $u['tier'] === $t));
        }
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $pool[Rand::draw($this->seed, 10000 + $this->draws++, count($pool))];
        }

        return $out;
    }

    private function drawRelic(): ?string
    {
        $left = array_values(array_filter($this->r['relics'], fn (array $r) => ! in_array($r['id'], $this->relics, true)));

        return $left === [] ? null : $left[Rand::draw($this->seed, 20000 + $this->draws++, count($left))]['id'];
    }

    /**
     * A Gauntlet unit (or beast) as a Skirmish piece: Health, attack, range and pace brought down to the small board's scale.
     *
     * @param  array<string, mixed>  $u
     * @return array{id: string, name: string, hp: int, max: int, stats: array<string, mixed>}
     */
    public function unitPiece(array $u, int $tier): array
    {
        $s = $u['stats'];
        $hp = max(5, (int) round($s['hp'] / 70));
        $move = (int) ($s['move_interval'] ?? 8);

        return ['id' => $u['id'], 'name' => $u['name'], 'hp' => $hp, 'max' => $hp, 'stats' => [
            'speed' => $move <= 5 ? 4 : ($move <= 8 ? 3 : 2),
            'range' => max(1, min(3, (int) ($s['range'] ?? 1))),
            'attack' => max(2, (int) round(($s['attack'] ?? 40) / 22)),
            'ability' => UnitAbilities::for($u),
        ]];
    }

    /** @param  array{id: string, name: string, hp: int, max: int, stats: array<string, mixed>}  $p @return array{id: string, name: string, hp: int, max: int, stats: array<string, mixed>} */
    private function scaled(array $p, int $hpPct): array
    {
        $hp = max(1, intdiv($p['hp'] * $hpPct, 100));

        return [...$p, 'hp' => $hp, 'max' => $hp];
    }

    private function assertPhase(string $phase): void
    {
        if ($this->phase !== $phase) {
            throw new RuleViolation('Not now.');
        }
    }

    public function toArray(): array
    {
        return [
            'seed' => $this->seed, 'champion' => $this->champion, 'map' => $this->map, 'at' => $this->at, 'path' => $this->path, 'party' => $this->party, 'gold' => $this->gold,
            'relics' => $this->relics, 'phase' => $this->phase, 'fight' => $this->fight, 'offer' => $this->offer, 'event' => $this->event,
            'won' => $this->won, 'fights' => $this->fights, 'draws' => $this->draws,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, UnitRegistry $units): self
    {
        $e = new self((int) $d['seed'], (string) $d['champion'], $units);
        $e->map = $d['map'] ?? $e->map;
        $e->at = $d['at'] ?? null;
        $e->path = $d['path'] ?? [];
        $e->party = $d['party'] ?? $e->party;
        $e->gold = (int) ($d['gold'] ?? $e->gold);
        $e->relics = $d['relics'] ?? [];
        $e->phase = $d['phase'] ?? 'map';
        $e->fight = $d['fight'] ?? null;
        $e->offer = $d['offer'] ?? [];
        $e->event = $d['event'] ?? null;
        $e->won = $d['won'] ?? null;
        $e->fights = (int) ($d['fights'] ?? 0);
        $e->draws = (int) ($d['draws'] ?? 0);

        return $e;
    }
}
