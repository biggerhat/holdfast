<?php

namespace App\Services\Game\Concerns;

use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Table\TableEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Models\Game;
use App\Models\Seat;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The multiplayer Gauntlet table: lobby, seats, start, rematch and the clock. Used by GameService, which owns the shared state and the save/lock helpers. */
trait RunsGauntletTables
{
    /**
     * Open a Gauntlet table: you hold seat 1 and share the link; the others join, and you start it when you like. The shop timer and
     * the made-up players' difficulty are fixed now; each person's Commander, Coach and Sponsor live on their seat until the start.
     *
     * @param  array{commander: string, coach: string, sponsor: string}  $picks
     * @return array{0: Game, 1: Seat}
     */
    public function startTable(string $name, ?User $user, array $picks, int $shopSeconds, string $difficulty): array
    {
        return DB::transaction(function () use ($name, $user, $picks, $shopSeconds, $difficulty) {
            $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::LOBBY, 'max_players' => TableEngine::SIZE, 'game_type' => Game::TYPE_TABLE,
                'state' => ['lobby' => ['shop_seconds' => $shopSeconds, 'difficulty' => $difficulty]], 'version' => 1]);

            return [$game, $this->addTableSeat($game, 1, $name, $user, $picks)];
        });
    }

    /** @param  array{commander: string, coach: string, sponsor: string}  $picks */
    private function addTableSeat(Game $game, int $number, string $name, ?User $user, array $picks): Seat
    {
        $seat = $this->addSeat($game, $number, $name, $user);
        $seat->update(['champion' => $picks['commander'], 'coach' => $picks['coach'], 'sponsor' => $picks['sponsor']]);

        return $seat;
    }

    /**
     * Take the next seat at a table that has not started. Null when it is full or already under way.
     *
     * @param  array{commander: string, coach: string, sponsor: string}  $picks
     */
    public function joinTable(Game $game, string $name, ?User $user, array $picks): ?Seat
    {
        $seat = DB::transaction(function () use ($game, $name, $user, $picks) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::LOBBY || $locked->game_type !== Game::TYPE_TABLE || $locked->seats()->count() >= TableEngine::SIZE) {
                return null;
            }
            $locked->version++;
            $locked->save();

            return $this->addTableSeat($locked, $locked->seats()->count() + 1, $name, $user, $picks);
        });
        $this->announce($game->fresh());

        return $seat;
    }

    /**
     * Change what a person plays before the start, or take them off the table (the seats after them move up, so the numbers stay whole).
     *
     * @param  ?array{commander: string, coach: string, sponsor: string}  $picks  null to leave
     */
    public function changeTableSeat(Game $game, Seat $seat, ?array $picks): void
    {
        DB::transaction(function () use ($game, $seat, $picks) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::LOBBY || $locked->game_type !== Game::TYPE_TABLE) {
                throw new RuleViolation('This table has already started.');
            }
            if ($picks !== null) {
                $seat->update(['champion' => $picks['commander'], 'coach' => $picks['coach'], 'sponsor' => $picks['sponsor']]);
            } else {
                if ($seat->number === 1) {
                    throw new RuleViolation('The host cannot leave their own table.');
                }
                $seat->delete();
                foreach ($locked->seats()->where('number', '>', $seat->number)->orderBy('number')->get() as $later) {
                    $later->update(['number' => $later->number - 1]);
                }
            }
            $locked->version++;
            $locked->save();
        });
        $this->announce($game->fresh());
    }

    /** Start a table: everyone who has joined plays, and made-up players fill the rest of the eight. */
    public function beginTable(Game $game): void
    {
        DB::transaction(function () use ($game) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::LOBBY || $locked->game_type !== Game::TYPE_TABLE) {
                throw new RuleViolation('This table has already started.');
            }
            $lobby = $locked->state['lobby'] ?? [];
            $people = $locked->seats()->orderBy('number')->get()->map(fn (Seat $s) => ['name' => $s->name, 'picks' => ['commander' => $s->champion, 'coach' => $s->coach, 'sponsor' => $s->sponsor]])->all();
            $engine = TableEngine::start(random_int(1, PHP_INT_MAX >> 16), $people, $lobby['difficulty'] ?? Rules::DEFAULT_DIFFICULTY, (int) ($lobby['shop_seconds'] ?? 0), app(UnitRegistry::class));
            $locked->status = Game::ACTIVE;
            $events = [];
            $this->save($locked, $engine, $events);
        });
        $this->announce($game->fresh());
    }

    /**
     * Do what has come due at a table (a fight nobody watched, a shop whose time ran out). Cheap to call: nothing happens before then.
     * Returns whether the table moved on.
     */
    /**
     * Another table with the same settings, for the people of one that has finished. The first to ask opens it (and is its host); everyone
     * after is sent to the same lobby to join. Returns that lobby's game, and the asker's seat in it when they just opened it.
     *
     * @return array{0: Game, 1: ?Seat}
     */
    public function rematchTable(Game $old, Seat $seat, ?User $user): array
    {
        return DB::transaction(function () use ($old, $seat, $user) {
            $locked = Game::query()->lockForUpdate()->find($old->id);
            if (! $locked || $locked->status !== Game::FINISHED || $locked->game_type !== Game::TYPE_TABLE) {
                throw new RuleViolation('A rematch can be opened once the table is over.');
            }
            $next = isset($locked->state['rematch']) ? Game::query()->where('uuid', $locked->state['rematch'])->first() : null;
            if ($next !== null) {
                return [$next, null];
            }
            $table = TableEngine::fromArray($locked->state, app(UnitRegistry::class));
            [$game, $mine] = $this->startTable($seat->name, $user, ['commander' => $seat->champion, 'coach' => $seat->coach, 'sponsor' => $seat->sponsor], $table->shopSeconds, $table->difficulty);
            $locked->state = [...$locked->state, 'rematch' => $game->uuid];
            $locked->version++;
            $locked->save();

            return [$game, $mine];
        });
    }

    public function advanceTable(Game $game): bool
    {
        if ($game->game_type !== Game::TYPE_TABLE || $game->status !== Game::ACTIVE || $game->turn_deadline === null || $game->turn_deadline->isFuture()) {
            return false;
        }
        $moved = DB::transaction(function () use ($game) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::ACTIVE || $locked->turn_deadline === null || $locked->turn_deadline->isFuture()) {
                return false;
            }
            $match = $this->engine($locked);
            if (! $match instanceof TableEngine) {
                return false;
            }
            $events = $match->tick(Carbon::now()->getTimestamp());
            $this->save($locked, $match, $events);

            return true;
        });
        if ($moved) {
            $this->announce($game->fresh());
        }

        return $moved;
    }
}
