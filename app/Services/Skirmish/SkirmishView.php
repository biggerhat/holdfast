<?php

namespace App\Services\Skirmish;

use App\Game\Cards\CardRegistry;
use App\Game\Hex\Hex;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;
use App\Models\Game;
use App\Models\Seat;

/** What the Skirmish page shows one viewer: the board and pieces for everyone, and what they may do on their own turn. */
final class SkirmishView
{
    public function __construct(private readonly CardRegistry $registry) {}

    /** @return array<string, mixed> */
    public function for(Game $game, ?Seat $viewer): array
    {
        $rules = SkirmishRules::default();
        $seats = $game->seats()->get()->keyBy('number');
        $base = [
            'uuid' => $game->uuid,
            'status' => $game->status,
            'version' => $game->version,
            'you' => $viewer?->number,
            'names' => [1 => $seats->get(1)?->name, 2 => $seats->get(2)?->name],
            'bot' => (bool) $seats->get(2)?->is_bot,
            'invite' => $game->status === Game::LOBBY ? route('skirmish.show', $game) : null,
            'round_limit' => (int) $rules->d['round_limit'],
            'overload_from' => (int) $rules->d['overload_from'],
            'overload_radius' => (int) $rules->d['overload_radius'],
            'core_heal' => (int) $rules->d['core_heal'],
            'board' => $this->board($rules),
        ];
        if ($game->status === Game::LOBBY || $game->state === null || ! isset($game->state['pieces'])) {
            return [...$base, 'match' => null];
        }
        $e = SkirmishEngine::fromArray($game->state, $rules);
        $mine = $viewer !== null && ! $e->isFinished() && $e->active === $viewer->number;

        return [...$base, 'match' => [
            'round' => $e->round,
            'active' => $e->active,
            'finished' => $e->isFinished(),
            'winner' => $e->winnerSeat(),
            'activation' => $e->activation,
            'pieces' => array_map(fn (array $p, int $i) => [
                'i' => $i, 'seat' => $p['seat'], 'id' => $p['id'], 'name' => $this->championName($p['id']), 'hp' => $p['hp'], 'max' => $p['max'], 'hex' => $p['hex'], 'cd' => $p['cd'], 'rooted' => $p['rooted'],
                'used_last' => $e->lastUsed[$p['seat']] === $i,
                ...$this->stats($p['id']),
                'options' => $mine && $p['seat'] === $viewer->number && $p['hex'] !== null ? [
                    'cannot' => $e->cannotAct($i),
                    'reach' => array_keys($e->reachable($i)),
                    'attack' => $e->attackTargets($i),
                    'ability' => $e->abilityTargets($i),
                ] : null,
            ], $e->pieces, array_keys($e->pieces)),
            'log' => array_slice($e->log, -14),
        ]];
    }

    /** @return array<string, mixed> */
    private function board(SkirmishRules $rules): array
    {
        $tiles = [];
        foreach ((new Hex(0, 0))->within((int) $rules->d['radius']) as $h) {
            $tiles[] = ['hex' => $h->key(), 'terrain' => $rules->d['terrain'][$h->key()] ?? 'plain'];
        }

        return ['tiles' => $tiles, 'walls' => $rules->d['walls'], 'core' => '0,0'];
    }

    /** @return array{speed: int, range: int, attack: int, ability: array<string, mixed>, passive: ?string} */
    public function stats(string $id): array
    {
        $c = SkirmishRules::default()->champion($id);

        return ['speed' => $c['speed'], 'range' => $c['range'], 'attack' => $c['attack'], 'ability' => $c['ability'], 'passive' => $c['passive']];
    }

    public function championName(string $id): string
    {
        return collect($this->registry->componentSummaries('champions'))->firstWhere('id', $id)['name'] ?? $id;
    }

    /** @return list<array<string, mixed>> */
    public function champions(): array
    {
        return array_map(fn (string $id) => ['id' => $id, 'name' => $this->championName($id), 'hp' => SkirmishRules::default()->champion($id)['hp'], ...$this->stats($id)], SkirmishRules::default()->championIds());
    }
}
