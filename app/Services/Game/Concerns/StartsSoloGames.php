<?php

namespace App\Services\Game\Concerns;

use App\Game\Board\Board;
use App\Game\Expedition\ExpeditionEngine;
use App\Game\Gauntlet\Run\Daily;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Puzzles\Puzzle;
use App\Game\Siege\Daily as SiegeDaily;
use App\Game\Siege\SiegeEngine;
use App\Game\Siege\SiegeRules;
use App\Game\Siege\Weekly as SiegeWeekly;
use App\Game\Sim\Bot;
use App\Game\Skirmish\SkirmishEngine;
use App\Game\Skirmish\SkirmishRules;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\Seat;
use App\Models\User;
use App\Services\Gauntlet\GhostBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Starting (and joining) the solo and small games: Gauntlet run, Expedition, Puzzle, Siege, Skirmish. Used by GameService, which owns the shared state and the save/lock helpers. */
trait StartsSoloGames
{
    /**
     * Start a solo auto-battler run: one seat, already under way with its first shop dealt.
     *
     * @param  ?array{commander: string, coach: string, sponsor: string}  $picks
     * @param  int  $turnHours  0 for a run played live; 24 or 72 gives every round that many hours before the game plays it for you
     * @return array{0: Game, 1: Seat}
     */
    public function startRun(string $name, ?User $user = null, ?int $seed = null, ?array $picks = null, int $turnHours = 0, ?string $difficulty = null, ?string $daily = null): array
    {
        return DB::transaction(function () use ($name, $user, $seed, $picks, $turnHours, $difficulty, $daily) {
            if ($daily !== null) {
                // the day's seed, team and table, and no rating: the table is the same for everyone who plays the day
                [$seed, $picks, $difficulty] = [Daily::seed($daily), Daily::picks($daily), Daily::DIFFICULTY];
            }
            $run = RunEngine::start(
                $seed ?? random_int(1, PHP_INT_MAX >> 16),
                app(UnitRegistry::class),
                $picks,
                app(GhostBook::class),
                lobby: true,
                rating: $daily === null ? GauntletResult::rating($user?->id) : null,
                difficulty: $difficulty,
            );
            $run->daily = $daily;
            $game = Game::create([
                'uuid' => (string) Str::uuid(),
                'status' => Game::ACTIVE,
                'max_players' => 1,
                'game_type' => Game::TYPE_GAUNTLET,
                'state' => $run->toArray(),
                'version' => 1,
                'turn_hours' => $turnHours,
                'turn_deadline' => $turnHours > 0 ? now()->addHours($turnHours) : null,
                'deadline_actor' => $turnHours > 0 ? $run->turnNumber() * 4 + $run->awaitedSeat() * 2 : null,
            ]);

            return [$game, $this->addSeat($game, 1, $name, $user)];
        });
    }

    /**
     * Set out on an Expedition with one Champion. The map, the first recruits and every draw come from a random seed.
     *
     * @return array{0: Game, 1: Seat}
     */
    public function startExpedition(string $name, ?User $user, string $champion): array
    {
        return DB::transaction(function () use ($name, $user, $champion) {
            $engine = new ExpeditionEngine(random_int(1, 2_000_000_000), $champion, app(UnitRegistry::class));
            $game = Game::create([
                'uuid' => (string) Str::uuid(),
                'status' => Game::ACTIVE,
                'max_players' => 1,
                'game_type' => Game::TYPE_EXPEDITION,
                'state' => $engine->toArray(),
                'version' => 1,
                'map' => 'classic',
                'mode' => 'standard',
            ]);
            $seat = $this->addSeat($game, 1, $name, $user);
            $seat->update(['champion' => $champion]);

            return [$game, $seat];
        });
    }

    /**
     * Start a Holdfast puzzle: a practice game already under way at the puzzle's position, with you as seat 1. The
     * other seat is nobody's (no bot plays it): `Puzzle::settle` answers for it after each of your actions.
     *
     * @return array{0: Game, 1: Seat}
     */
    public function startPuzzle(Puzzle $puzzle, string $name, ?User $user = null): array
    {
        return DB::transaction(function () use ($puzzle, $name, $user) {
            $match = $puzzle->build($this->registry);
            $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::ACTIVE, 'max_players' => 2, 'map' => 'classic', 'mode' => 'standard', 'practice' => true, 'puzzle' => $puzzle->id(),
                'rules' => $match->rules->toArray(), 'state' => $match->toArray(), 'version' => 1]);
            $seat = $this->addSeat($game, 1, $name, $user);
            $you = $puzzle->def['you'];
            $them = $puzzle->def['them'];
            $seat->update(['champion' => $you['champion'], 'coach' => $you['coach'], 'sponsor' => $you['sponsor']]);
            $other = $this->addSeat($game, 2, collect($this->registry->componentSummaries('champions'))->firstWhere('id', $them['champion'])['name'] ?? 'Rival', null);
            $other->update(['champion' => $them['champion'], 'coach' => $them['coach'], 'sponsor' => $them['sponsor']]);

            return [$game, $seat];
        });
    }

    /**
     * Start a Siege: one seat, the board empty and the first wave waiting.
     *
     * @return array{0: Game, 1: Seat}
     */
    public function startSiege(string $name, ?User $user, string $champion, ?int $seed = null, bool $endless = false, ?string $daily = null, ?string $weekly = null, bool $coop = false, bool $lapse = false): array
    {
        $coop = $coop || $lapse;

        return DB::transaction(function () use ($name, $user, $champion, $seed, $endless, $daily, $weekly, $coop, $lapse) {
            if ($weekly !== null) {
                $seed = SiegeWeekly::seed($weekly);
            }
            if ($daily !== null) {
                [$seed, $champion, $endless] = [SiegeDaily::seed($daily), SiegeDaily::champion($daily), true];
            }
            $siege = new SiegeEngine($seed ?? random_int(1, PHP_INT_MAX >> 16), $champion, app(UnitRegistry::class), $weekly === null ? SiegeRules::default() : SiegeWeekly::rules($weekly), $endless);
            $siege->daily = $daily;
            $siege->weekly = $weekly;
            $siege->coop = $coop;
            $siege->lapse = $lapse;
            $siege->open = $coop;
            $mode = match (true) {
                $lapse => 'lapse',
                $coop => 'coop',
                $daily !== null => 'daily',
                $weekly !== null => 'weekly',
                $endless => 'endless',
                default => 'standard',
            };
            $game = Game::create([
                'uuid' => (string) Str::uuid(),
                'status' => Game::ACTIVE,
                'max_players' => $coop ? $siege->maxSeats() : 1,
                'game_type' => Game::TYPE_SIEGE,
                'state' => $siege->toArray(),
                'version' => 1,
                'map' => 'classic',
                'mode' => $mode,
            ]);
            $seat = $this->addSeat($game, 1, $name, $user);
            $seat->update(['champion' => $champion]);

            return [$game, $seat];
        });
    }

    /** A defender takes the next seat of a co-op siege. Null when it is not one, or is full or over. */
    public function joinSiege(Game $game, string $name, ?User $user = null, string $champion = ''): ?Seat
    {
        return DB::transaction(function () use ($game, $name, $user, $champion) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->game_type !== Game::TYPE_SIEGE || ! in_array($locked->mode, ['coop', 'lapse'], true) || $locked->status !== Game::ACTIVE) {
                return null;
            }
            $engine = $this->engine($locked);
            assert($engine instanceof SiegeEngine);
            if (! $engine->hasRoom()) {
                return null;
            }
            $number = $engine->join($champion);
            $seat = $this->addSeat($locked, $number, $name, $user);
            $seat->update(['champion' => $engine->seats()[$number]['champion']]);
            $this->save($locked, $engine, []);
            $this->announce($locked->fresh());

            return $seat;
        });
    }

    /**
     * Start a Skirmish. Against a bot ('normal' or 'easy') it begins at once, the bot taking three other Champions; for
     * 'friend' it waits in the lobby, holding your team in its state, until someone joins by the link.
     *
     * @param  list<string>  $team
     * @return array{0: Game, 1: Seat}
     */
    public function startSkirmish(string $name, ?User $user, array $team, string $opponent): array
    {
        return DB::transaction(function () use ($name, $user, $team, $opponent) {
            $game = Game::create([
                'uuid' => (string) Str::uuid(),
                'status' => Game::LOBBY,
                'max_players' => 2,
                'game_type' => Game::TYPE_SKIRMISH,
                'state' => ['lobby' => [1 => $team]],
                'version' => 1,
                'map' => 'classic',
                'mode' => 'standard',
            ]);
            $seat = $this->addSeat($game, 1, $name, $user);
            if ($opponent !== 'friend') {
                $others = array_values(array_diff(SkirmishRules::default()->championIds(), $team));
                shuffle($others);
                $rules = SkirmishRules::default();
                $botTeam = array_slice(count($others) >= 3 ? $others : $rules->championIds(), 0, $rules->teamSize());
                Seat::create([
                    'game_id' => $game->id,
                    'number' => 2,
                    'name' => 'Bot',
                    'token' => Str::random(48),
                    'is_bot' => true,
                    'bot_level' => $opponent,
                    'champion' => $botTeam[0],
                    'coach' => '',
                    'sponsor' => '',
                ]);
                $this->beginSkirmish($game, [1 => $team, 2 => $botTeam]);
            }

            return [$game, $seat];
        });
    }

    /**
     * Take the second seat of a Skirmish waiting for a friend, and begin. Null when it is no longer waiting.
     *
     * @param  list<string>  $team
     */
    public function joinSkirmish(Game $game, string $name, ?User $user, array $team): ?Seat
    {
        $seat = DB::transaction(function () use ($game, $name, $user, $team) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::LOBBY || $locked->game_type !== Game::TYPE_SKIRMISH || $locked->seats()->count() >= 2) {
                return null;
            }
            $seat = $this->addSeat($locked, 2, $name, $user);
            $this->beginSkirmish($locked, [1 => array_values($locked->state['lobby'][1] ?? $locked->state['lobby']['1'] ?? []), 2 => $team]);

            return $seat;
        });
        $this->announce($game->fresh());

        return $seat;
    }

    /** @param  array<int, list<string>>  $teams */
    private function beginSkirmish(Game $game, array $teams): void
    {
        $engine = SkirmishEngine::start($teams);
        $game->status = Game::ACTIVE;
        $events = [];
        $this->save($game, $engine, $events);
    }
}
