<?php

namespace App\Services\Game\Concerns;

use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Sim\Bot;
use App\Models\Game;
use App\Models\Seat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Bot seats and the pacing of bot turns. Used by GameService, which owns the shared state and the save/lock helpers. */
trait ManagesBots
{
    /** Fill the next free seat with a bot, with a random loadout. Only while the game is in the lobby. */
    public function addBot(Game $game, ?string $style = null, ?string $level = null): Seat
    {
        return DB::transaction(function () use ($game, $style, $level) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || ! $locked->isLobby()) {
                throw new RuleViolation('The game has already started.');
            }
            $taken = $locked->seats()->count();
            if ($taken >= $locked->max_players) {
                throw new RuleViolation('All seats are taken.');
            }
            $pick = fn (string $kind) => $this->registry->componentIds($kind)[random_int(0, count($this->registry->componentIds($kind)) - 1)];
            $seat = Seat::create([
                'game_id' => $locked->id,
                'number' => $taken + 1,
                'name' => 'Bot '.($taken),
                'token' => Str::random(48),
                'is_bot' => true,
                'bot_style' => in_array($style, Bot::STYLES, true) ? $style : ['expand', 'rush', 'adaptive'][random_int(0, 2)], // hold and objective are for people who ask
                'bot_level' => in_array($level, Bot::LEVELS, true) ? $level : 'normal',
                'champion' => $pick('champions'),
                'coach' => $pick('coaches'),
                'sponsor' => $pick('sponsors'),
            ]);
            $this->bump($locked);

            return $seat;
        });
    }

    /** Remove a bot and close the gap it leaves, so seats stay numbered 1..n. */
    public function removeBot(Game $game, int $number): void
    {
        DB::transaction(function () use ($game, $number) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || ! $locked->isLobby()) {
                throw new RuleViolation('The game has already started.');
            }
            $seat = $locked->seats()->where('number', $number)->first();
            if (! $seat || ! $seat->is_bot) {
                throw new RuleViolation('There is no bot in that seat.');
            }
            $seat->delete();
            foreach ($locked->seats()->where('number', '>', $number)->orderBy('number')->get() as $later) {
                $later->update(['number' => $later->number - 1]);
            }
            $this->bump($locked);
        });
    }

    /** Change a bot's loadout or style (the host does this in the lobby). */
    public function setBot(Game $game, int $number, string $champion, string $coach, string $sponsor, ?string $style, ?string $level = null): void
    {
        DB::transaction(function () use ($game, $number, $champion, $coach, $sponsor, $style, $level) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || ! $locked->isLobby()) {
                throw new RuleViolation('The game has already started.');
            }
            $seat = $locked->seats()->where('number', $number)->first();
            if (! $seat || ! $seat->is_bot) {
                throw new RuleViolation('There is no bot in that seat.');
            }
            $seat->update(['champion' => $champion, 'coach' => $coach, 'sponsor' => $sponsor, 'bot_style' => in_array($style, Bot::STYLES, true) ? $style : $seat->bot_style, 'bot_level' => in_array($level, Bot::LEVELS, true) ? $level : $seat->bot_level]);
            $this->bump($locked);
        });
    }

    /**
     * Let bots take their turns and answer windows until a person is the one being waited on (or the match ends).
     * Their actions go in the log like anyone's.
     *
     * @param  list<Event>  $events  appended to
     */
    private function runBots(Game $game, GameEngine $match, array &$events): void
    {
        if ($game->game_type === Game::TYPE_HOLDFAST && $this->botDelayMs() > 0 && $game->turn_hours === 0) {
            return; // Holdfast bots are paced instead: see stepBot(). The other games' bots answer at once and the page replays them.
        }
        $bots = $game->seats()->where('is_bot', true)->get()->keyBy('number');
        if ($bots->isEmpty()) {
            return;
        }
        for ($i = 0; $i < 600 && ! $match->isFinished(); $i++) {
            $actor = $match->awaitedSeat();
            $seat = $bots->get($actor);
            if ($seat === null) {
                return;
            }
            $bot = $this->types->for($game)->bot($seat);
            $ok = $bot->act($match);
            array_push($events, ...$bot->takeEvents());
            if (! $ok) {
                // stuck: do the least harmful thing so the game never hangs on a bot
                try {
                    array_push($events, ...$match->forceAdvance());
                } catch (RuleViolation) {
                    return;
                }
            }
        }
    }

    public function botDelayMs(): int
    {
        return max(0, (int) config('holdfast.bot_delay_ms', 0));
    }

    /** Whether a bot is the one the match is waiting on. */
    public function waitingOnBot(Game $game, GameEngine $match): bool
    {
        if ($match->isFinished()) {
            return false;
        }
        $actor = $match->awaitedSeat();

        return $game->seats()->where('number', $actor)->where('is_bot', true)->exists();
    }

    /**
     * Let a bot make its next single move, if it is the bot's turn and its pause is over. Called by the players'
     * browsers on a timer, so bots play at a watchable pace; a call that is too early or not needed does nothing.
     */
    public function stepBot(Game $game): void
    {
        $moved = DB::transaction(function () use ($game) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::ACTIVE || $locked->bot_ready_at === null || $locked->bot_ready_at->isFuture()) {
                return false;
            }
            $match = $this->engine($locked);
            $actor = $match->awaitedSeat();
            $seat = $locked->seats()->where('number', $actor)->where('is_bot', true)->first();
            if ($seat === null) {
                $locked->update(['bot_ready_at' => null]);

                return false;
            }
            $bot = $this->types->for($locked)->bot($seat);
            $ok = $bot->step($match);
            $events = $bot->takeEvents();
            if (! $ok) {
                // stuck: do the least harmful thing so the game never hangs on a bot
                try {
                    array_push($events, ...$match->forceAdvance());
                } catch (RuleViolation) {
                    $locked->update(['bot_ready_at' => null]);

                    return false;
                }
            }
            $this->save($locked, $match, $events);

            return true;
        });
        if ($moved) {
            $this->announce($game->fresh());
        }
    }
}
