<?php

namespace App\Services\Expedition;

use App\Game\Expedition\ExpeditionEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;
use App\Models\Game;
use App\Models\Seat;
use App\Services\Skirmish\SkirmishView;

/** What the Expedition page shows its one player: the map, the party, and whatever this stop asks of them. */
final class ExpeditionView
{
    public function __construct(private readonly SkirmishView $skirmish, private readonly UnitRegistry $units) {}

    /** @return array<string, mixed> */
    public function for(Game $game, ?Seat $viewer): array
    {
        $e = ExpeditionEngine::fromArray($game->state ?? [], $this->units);
        $mine = $viewer?->number === 1;
        $r = $e->rules();

        return [
            'uuid' => $game->uuid,
            'version' => $game->version,
            'mine' => $mine,
            'name' => $game->seats()->value('name'),
            'champion' => ['id' => $e->champion, 'name' => $this->skirmish->championName($e->champion)],
            'phase' => $e->phase,
            'won' => $e->won,
            'floor' => $e->floor(),
            'floors' => (int) $r['floors'] + 1,
            'gold' => $e->gold,
            'party_max' => $e->partyMax(),
            'party' => array_map(fn (array $m) => $this->member($m), $e->party),
            'relics' => array_map(fn (string $id) => array_intersect_key($e->relic($id), array_flip(['id', 'name', 'text'])), $e->relics),
            'map' => [
                'nodes' => $e->map['nodes'],
                'edges' => $e->map['edges'],
                'at' => $e->at,
                'path' => $e->path,
                'next' => $mine && $e->phase === 'map' ? $e->next() : [],
            ],
            'offer' => array_map(fn (array $o) => $this->offer($e, $o), $e->offer),
            'event' => $e->event === null ? null : [
                'title' => $e->eventDef()['title'],
                'text' => $e->eventDef()['text'],
                'options' => array_map(fn (array $o) => ['label' => $o['label'], 'cost' => max(0, -(int) ($o['effects']['gold'] ?? 0))], $e->eventDef()['options']),
            ],
            'fight' => $e->phase === 'fight' || ($e->phase === 'over' && $e->fight !== null && ! $e->won) ? $this->fight($e, $mine) : null,
            'rules' => [
                'rest_heal_pct' => (int) $r['rest_heal_pct'], 'patch_up_pct' => (int) $r['patch_up_pct'], 'round_limit' => (int) $r['round_limit'],
                'gold' => $r['gold'], 'prices' => $r['prices'],
            ],
        ];
    }

    /** @param  array<string, mixed>  $m @return array<string, mixed> */
    private function member(array $m): array
    {
        return [
            'id' => $m['id'], 'kind' => $m['kind'], 'tier' => $m['tier'] ?? null,
            'name' => $m['kind'] === 'champion' ? $this->skirmish->championName($m['id']) : $m['name'],
            'hp' => $m['hp'], 'max' => $m['max'],
            'speed' => $m['stats']['speed'], 'range' => $m['stats']['range'], 'attack' => $m['stats']['attack'], 'ability' => $m['stats']['ability'],
        ];
    }

    /** @param  array<string, mixed>  $o @return array<string, mixed> */
    private function offer(ExpeditionEngine $e, array $o): array
    {
        $out = ['type' => $o['type'], 'price' => $o['price'] ?? null];

        return match ($o['type']) {
            'recruit' => [...$out, 'unit' => (function () use ($e, $o) {
                $u = $this->units->unit($o['unit']);
                $p = $e->unitPiece($u, 1);

                return ['id' => $u['id'], 'name' => $u['name'], 'tier' => (int) $u['tier'], 'hp' => $p['hp'], ...$p['stats']];
            })(), 'full' => count($e->party) >= $e->partyMax()],
            'relic' => [...$out, 'relic' => array_intersect_key($e->relic((string) $o['relic']), array_flip(['id', 'name', 'text']))],
            default => [...$out, 'pct' => $o['pct']],
        };
    }

    /** @return array<string, mixed> */
    private function fight(ExpeditionEngine $e, bool $mine): array
    {
        $f = SkirmishEngine::fromArray((array) $e->fight);
        $mine = $mine && ! $f->isFinished() && $f->active === 1;
        $tiers = array_map(fn (array $m) => $m['tier'] ?? null, $e->party);

        return [
            'kind' => $e->fight['kind'] ?? 'fight',
            'round' => $f->round,
            'round_limit' => $f->roundLimit,
            'active' => $f->active,
            'finished' => $f->isFinished(),
            'winner' => $f->winnerSeat(),
            'activation' => $f->activation,
            'board' => $this->skirmish->board(SkirmishRules::default()),
            'pieces' => array_map(function (array $p, int $i) use ($f, $mine) {
                $s = $f->stats($p);
                $champion = ! isset($p['stats']) || ($p['seat'] === 1 && ($p['member'] ?? -1) === 0);

                return [
                    'i' => $i, 'seat' => $p['seat'], 'id' => $p['id'], 'kind' => $champion ? 'champion' : 'unit',
                    'name' => $champion ? $this->skirmish->championName($p['id']) : ($p['name'] ?? $p['id']),
                    'hp' => $p['hp'], 'max' => $p['max'], 'hex' => $p['hex'], 'cd' => $p['cd'], 'rooted' => $p['rooted'],
                    'used_last' => $f->lastUsed[$p['seat']] === $i,
                    'speed' => $s['speed'], 'range' => $s['range'], 'attack' => $s['attack'], 'ability' => $s['ability'], 'passive' => null,
                    'options' => $mine && $p['seat'] === 1 && $p['hex'] !== null ? [
                        'cannot' => $f->cannotAct($i),
                        'reach' => array_keys($f->reachable($i)),
                        'attack' => $f->attackTargets($i),
                        'ability' => $f->abilityTargets($i),
                    ] : null,
                ];
            }, $f->pieces, array_keys($f->pieces)),
            'log' => array_slice($f->log, -14),
            'tiers' => $tiers,
        ];
    }

    /** @return list<array{id: string, name: string, hp: int, speed: int, range: int, attack: int, ability: array<string, mixed>}> */
    public function champions(): array
    {
        return array_map(fn (array $c) => array_intersect_key($c, array_flip(['id', 'name', 'hp', 'speed', 'range', 'attack', 'ability'])), $this->skirmish->champions());
    }
}
