<?php

namespace App\Services\Gauntlet;

use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\Table\TableEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\Seat;

/** What a person sees of a Gauntlet table: their own run (as the solo page draws it) with the table's standings in place of the rivals. */
final class TableView
{
    public function __construct(private readonly RunView $runs, private readonly Picks $picks, private readonly UnitRegistry $registry) {}

    /**
     * The run page's `run` prop for a person at a started table. It is `RunView::for` of their own run, with what a table changes: the
     * standings (as they were until their fight has been watched), no known opponent, and a phase that includes waiting for the others.
     *
     * @return array<string, mixed>
     */
    public function run(TableEngine $t, int $seat): array
    {
        $run = $t->runOf($seat);
        $me = $t->person($seat);
        $rows = $t->standingsFor($seat);
        $watching = $run->pending !== null;
        $inShop = $run->status === 'shop' && ! $watching;
        $boss = $inShop && Rules::isBoss($run->round) ? RunEngine::bossOpponent($t->seed, $run->round, $this->registry)['boss'] : null;

        return [
            ...$this->runs->for($run),
            'lobby' => true,
            'standings' => $rows,
            'playersLeft' => count(array_filter($rows, fn (array $r) => $r['out'] === null)),
            // 'waiting' is a person who has readied and is waiting on the others; 'fighting' is their fight to be watched
            'phase' => $watching ? 'fighting' : ($me['ready'] && $inShop ? 'waiting' : 'shop'),
            'opponent' => $watching ? ($run->opponent['label'] ?? null) : null,
            'boss' => $boss === null ? null : $this->runs->bossView($boss),
            'recent' => $watching ? [] : $t->recent,
            'scout' => (object) [],
            'scouted' => null,
            'matchup' => null,
            'difficulty' => null,
            'daily' => null,
        ];
    }

    /**
     * What is only true of a table, for the page's `table` prop.
     *
     * @return array<string, mixed>
     */
    public function table(TableEngine $t, int $seat, bool $rematch = false): array
    {
        $me = $t->person($seat);
        $rows = $t->standingsFor($seat);

        return [
            'round' => $t->round,
            'over' => $t->over,
            'you' => $me['id'],
            'ready' => $me['ready'],
            // once it is over: whether a friend has already opened the next one ('join') or you would be the first ('new')
            'rematch' => $t->over ? ($rematch ? 'join' : 'new') : null,
            'shopSeconds' => $t->shopSeconds,
            'people' => $this->people(array_values(array_filter($rows, fn (array $r) => $r['kind'] === 'human'))),
            // who the others are waiting for
            'waitingOn' => array_values(array_map(fn (array $r) => $r['name'], array_filter($rows, fn (array $r) => in_array($r['doing'], ['shopping', 'watching'], true) && ! $r['you']))),
        ];
    }

    /**
     * The table for someone with no seat: standings, what the people are doing, and how the last round went. No boards, shops or gold.
     *
     * @return array<string, mixed>
     */
    public function watch(TableEngine $t): array
    {
        $rows = $t->standingsForWatcher();

        return [
            'round' => $t->round,
            'over' => $t->over,
            'maxRounds' => Rules::MAX_ROUNDS,
            'maxHp' => Rules::START_HP,
            'standings' => $rows,
            'playersLeft' => count(array_filter($rows, fn (array $r) => $r['out'] === null)),
            'people' => array_values(array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name'], 'doing' => $r['doing']], array_filter($rows, fn (array $r) => $r['kind'] === 'human'))),
            'recent' => $t->watching() === [] ? $t->recent : [],
        ];
    }

    /**
     * The table before it starts: who has joined and what each plays.
     *
     * @return array<string, mixed>
     */
    public function lobby(Game $game, ?Seat $viewer): array
    {
        $seats = $game->seats()->orderBy('number')->get();
        $lobby = $game->state['lobby'] ?? [];
        $name = fn (string $kind, string $id) => $this->picks->find($kind, $id)['name'] ?? $id;

        return [
            'status' => $game->status,
            'you' => $viewer?->number,
            'host' => $viewer?->number === 1,
            'full' => $seats->count() >= TableEngine::SIZE,
            'max' => TableEngine::SIZE,
            'bots' => max(0, TableEngine::SIZE - $seats->count()),
            'shopSeconds' => (int) ($lobby['shop_seconds'] ?? 0),
            'difficulty' => $lobby['difficulty'] ?? Rules::DEFAULT_DIFFICULTY,
            'seats' => $seats->map(fn (Seat $s) => [
                'number' => $s->number, 'name' => $s->name, 'you' => $viewer?->number === $s->number,
                'commander' => $name('commanders', $s->champion), 'coach' => $name('coaches', $s->coach), 'sponsor' => $name('sponsors', $s->sponsor),
                'picks' => $viewer?->number === $s->number ? ['commander' => $s->champion, 'coach' => $s->coach, 'sponsor' => $s->sponsor] : null,
            ])->all(),
        ];
    }

    /**
     * One line per person in the table's rows, as the lobby and the watch page list them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function people(array $rows): array
    {
        return array_map(fn (array $r) => ['id' => $r['id'], 'name' => $r['name'], 'doing' => $r['doing'], 'you' => $r['you']], $rows);
    }
}
