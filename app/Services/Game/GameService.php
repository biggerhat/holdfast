<?php

namespace App\Services\Game;

use App\Events\GameUpdated;
use App\Game\Board\Board;
use App\Game\Cards\CardRegistry;
use App\Game\Contracts\GameEngine;
use App\Game\Draft\Draft;
use App\Game\Draft\DraftBot;
use App\Game\Engine\Deployment;
use App\Game\Engine\Event;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Table\TableEngine;
use App\Game\Hex\Hex;
use App\Game\Puzzles\Puzzle;
use App\Game\Puzzles\PuzzleBook;
use App\Game\Rules\RuleSet;
use App\Game\Siege\SiegeEngine;
use App\Game\Sim\Bot;
use App\Game\Types\GameTypes;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Seat;
use App\Models\User;
use App\Notifications\YourTurn;
use App\Services\Game\Concerns\ManagesBots;
use App\Services\Game\Concerns\RunsGauntletTables;
use App\Services\Game\Concerns\StartsSoloGames;
use App\Services\Gauntlet\GhostBook;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Random\Randomizer;
use Throwable;

/**
 * Every change to a game goes through here. State changes happen under a row lock, with the
 * match re-read after the lock is taken, so two players acting at once cannot both win.
 */
class GameService
{
    use ManagesBots;
    use RunsGauntletTables;
    use StartsSoloGames;

    /** How long the player being waited on has to answer a response window. */
    public const RESPONSE_SECONDS = 25;

    public function __construct(private readonly CardRegistry $registry, private readonly GameTypes $types) {}

    /** @return array{0: Game, 1: Seat} */
    public function create(string $hostName, int $maxPlayers, ?User $user = null, string $map = 'classic', string $mode = 'standard', bool $deployChoice = false, int $turnHours = 0, bool $teams = false): array
    {
        return DB::transaction(function () use ($hostName, $maxPlayers, $user, $map, $mode, $deployChoice, $turnHours, $teams) {
            $game = Game::create(['uuid' => (string) Str::uuid(), 'status' => Game::LOBBY, 'max_players' => $maxPlayers, 'map' => $map, 'mode' => $mode, 'deploy_choice' => $deployChoice, 'turn_hours' => $turnHours, 'team_mode' => $teams && $maxPlayers === 4]);

            return [$game, $this->addSeat($game, 1, $hostName, $user)];
        });
    }

    /** A one-click lesson: a two-player match against an easy bot, with gentle teaching text beside the board. @return array{0: Game, 1: Seat} */
    public function practice(string $hostName, ?User $user = null): array
    {
        [$game, $seat] = $this->create($hostName, 2, $user);
        $game->update(['practice' => true]);
        $seat->update(['champion' => 'warden', 'coach' => 'commander', 'sponsor' => 'ironclad-industries']);
        $bot = $this->addBot($game, 'expand', 'easy');
        $bot->update(['champion' => 'shade', 'coach' => 'ghost-operator', 'sponsor' => 'frontier-extraction']);
        $this->start($game->fresh());

        return [$game->fresh(), $seat];
    }

    /** Take the next free seat. Null when the game is full or already started. */
    public function join(Game $game, string $name, ?User $user = null): ?Seat
    {
        return DB::transaction(function () use ($game, $name, $user) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || ! $locked->isLobby()) {
                return null;
            }
            $taken = $locked->seats()->count();
            if ($taken >= $locked->max_players) {
                return null;
            }

            $seat = $this->addSeat($locked, $taken + 1, $name, $user);
            $this->bump($locked);

            return $seat;
        });
    }

    public function setLoadout(Seat $seat, string $champion, string $coach, string $sponsor): void
    {
        DB::transaction(function () use ($seat, $champion, $coach, $sponsor) {
            $game = Game::query()->lockForUpdate()->find($seat->game_id);
            if (! $game || ! $game->isLobby()) {
                throw new RuleViolation('The game has already started.');
            }
            $seat->update(['champion' => $champion, 'coach' => $coach, 'sponsor' => $sponsor, 'ready' => false]);   // a new pick is a new decision
            $this->bump($game);
        });
    }

    /** A player says they are (or are no longer) ready for the host to start. */
    public function setReady(Seat $seat, bool $ready): void
    {
        DB::transaction(function () use ($seat, $ready) {
            $game = Game::query()->lockForUpdate()->find($seat->game_id);
            if (! $game || ! $game->isLobby()) {
                throw new RuleViolation('The game has already started.');
            }
            $seat->update(['ready' => $ready]);
            $this->bump($game);
        });
    }

    /** The people (not bots, not the host) who have not said they are ready: the host's Start waits for them. @return list<string> their names */
    public function notReady(Game $game): array
    {
        return $game->seats()->where('is_bot', false)->where('number', '!=', 1)->where('ready', false)->orderBy('number')->pluck('name')->all();
    }

    /** Host starts the match with whoever has joined (2 to 6 players). */
    public function start(Game $game, ?RuleSet $rules = null): void
    {
        DB::transaction(function () use ($game, $rules) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || ! $locked->isLobby()) {
                throw new RuleViolation('The game has already started.');
            }
            $seats = $locked->seats()->get();
            if ($seats->count() < 2) {
                throw new RuleViolation('You need at least two players to start.');
            }

            if ($locked->mode === 'draft' && $rules === null) {
                $locked->status = Game::DRAFTING;
                $locked->draft = Draft::begin($seats->pluck('number')->all());
                $locked->save();
                $this->autoPickBots($locked);   // a bot that comes first picks before anyone looks
                $this->bump($locked);

                return;
            }
            $this->launch($locked, $seats, $rules);
        });
        $this->announce($game->fresh());
    }

    /** Deal the decks and begin the match with the seats' loadouts as they stand. */
    private function launch(Game $locked, Collection $seats, ?RuleSet $rules = null): void
    {
        $choosing = $rules === null && $locked->deploy_choice;
        if ($choosing && $locked->deploy === null) {
            $this->beginDeployment($locked, $seats);

            return;
        }
        $teams = $locked->team_mode && $seats->count() === 4 ? [1 => 1, 2 => 0, 3 => 1, 4 => 0] : [];
        $rules ??= $locked->deploy !== null ? RuleSet::fromArray($locked->rules) : RuleSet::default(['map' => $locked->map ?? 'classic', 'mapSeed' => random_int(1, 2147483000), 'teams' => $teams]);
        $ids = $seats->pluck('number')->all();
        $deployed = null;
        // the turn order is drawn before turn 1, so the creator and the order of joining give nothing
        if (config('holdfast.shuffle_turn_order') || $locked->deploy !== null) {
            shuffle($ids);
        }
        if ($teams !== [] && $rules->teams === []) {
            $rules = RuleSet::fromArray([...$rules->toArray(), 'teams' => $teams]);
        }
        if ($rules->teams !== []) {
            // the teams take turns in turn: one of each side, then the other
            $odd = array_values(array_filter($ids, fn (int $n) => Game::teamOf($n) === 1));
            $even = array_values(array_filter($ids, fn (int $n) => Game::teamOf($n) === 0));
            $ids = [$odd[0], $even[0], $odd[1], $even[1]];
        }
        if ($locked->deploy !== null) {
            $deployed = array_map(Hex::fromKey(...), array_map('strval', $locked->deploy['picks']));
        }
        $stats = [];
        $decks = [];
        foreach ($seats as $seat) {
            $stats[$seat->number] = $this->registry->championStats($seat->champion);
            $decks[$seat->number] = $this->registry->buildDeck($seat->champion, $seat->coach, $seat->sponsor);
        }
        [$match, $events] = GameMatch::start($rules, $ids, $stats, $decks, $this->registry, null, $deployed, true);
        $this->runBots($locked, $match, $events);

        $locked->status = Game::ACTIVE;
        $locked->rules = $rules->toArray();
        $this->save($locked, $match, $events);
    }

    /** The board is fixed and shown, and the players choose their starting tiles one after another, in random order. */
    private function beginDeployment(Game $locked, Collection $seats): void
    {
        $rules = RuleSet::default(['map' => $locked->map ?? 'classic', 'mapSeed' => random_int(1, 2147483000)]);
        $order = $seats->pluck('number')->all();
        shuffle($order);
        $locked->rules = $rules->toArray();
        $locked->status = Game::DEPLOYING;
        $locked->deploy = ['order' => $order, 'picks' => []];
        $locked->save();
        $this->autoDeployBots($locked);
        $this->bump($locked);
    }

    /** The seat whose turn it is to choose, or null when everyone has. @param  array<string, mixed>  $d */
    public static function deployPicker(array $d): ?int
    {
        foreach ($d['order'] as $seat) {
            if (! isset($d['picks'][$seat])) {
                return $seat;
            }
        }

        return null;
    }

    /** @return array{0: Board, 1: RuleSet} */
    public function deployBoard(Game $game): array
    {
        $rules = RuleSet::fromArray($game->rules);

        return [GameMatch::layoutBoard($rules, $game->seats()->count())[0], $rules];
    }

    /** A seat chooses where to start. */
    public function deployPick(Seat $seat, string $hex): void
    {
        $game = DB::transaction(function () use ($seat, $hex) {
            $locked = Game::query()->lockForUpdate()->find($seat->game_id);
            if (! $locked || $locked->status !== Game::DEPLOYING || $locked->deploy === null) {
                throw new RuleViolation('Nobody is choosing where to deploy.');
            }
            if (self::deployPicker($locked->deploy) !== $seat->number) {
                throw new RuleViolation('It is not your turn to choose.');
            }
            [$board] = $this->deployBoard($locked);
            if (! in_array($hex, Deployment::legal($board, $locked->deploy['picks'], $seat->number), true)) {
                throw new RuleViolation('You cannot deploy there: choose an edge tile at least 3 tiles from every other Champion.');
            }
            $this->applyDeploy($locked, $seat->number, $hex);
            $this->autoDeployBots($locked);

            return $locked;
        });
        $this->announce($game->fresh());
    }

    private function applyDeploy(Game $locked, int $seat, string $hex): void
    {
        $d = $locked->deploy;
        $d['picks'][$seat] = $hex;
        $locked->deploy = $d;
        $locked->save();
        if (self::deployPicker($d) === null) {
            $this->launch($locked, $locked->seats()->get());
        } else {
            $this->bump($locked);
        }
    }

    private function autoDeployBots(Game $locked): void
    {
        while ($locked->status === Game::DEPLOYING && ($next = self::deployPicker($locked->deploy)) !== null) {
            if (! $locked->seats()->where('number', $next)->value('is_bot')) {
                return;
            }
            [$board] = $this->deployBoard($locked);
            $this->applyDeploy($locked, $next, Deployment::botChoice($board, $locked->deploy['picks'], $next, new Randomizer));
        }
    }

    /** A seat makes its draft pick. Bots that are next in line then pick at once, and the match begins when the last pick is in. */
    public function draftPick(Seat $seat, string $id): void
    {
        $game = DB::transaction(function () use ($seat, $id) {
            $locked = Game::query()->lockForUpdate()->find($seat->game_id);
            if (! $locked || $locked->status !== Game::DRAFTING) {
                throw new RuleViolation('There is no draft going on.');
            }
            $this->applyPick($locked, $seat->number, $id);
            $this->autoPickBots($locked);

            return $locked;
        });
        $this->announce($game->fresh());
    }

    /** @throws RuleViolation */
    private function applyPick(Game $locked, int $seatNumber, string $id): void
    {
        $stage = Draft::stage($locked->draft) ?? throw new RuleViolation('The draft is over.');
        $locked->draft = Draft::pick($locked->draft, $seatNumber, $id, $this->registry->componentIds(Draft::KINDS[$stage]));
        $locked->save();
        if (Draft::complete($locked->draft)) {
            foreach ($locked->seats()->get() as $s) {
                $s->update(['champion' => $locked->draft['picks']['champion'][$s->number], 'coach' => $locked->draft['picks']['coach'][$s->number], 'sponsor' => $locked->draft['picks']['sponsor'][$s->number]]);
            }
            $this->launch($locked, $locked->seats()->get());
        } else {
            $this->bump($locked);
        }
    }

    /** Bots take their turn in the draft straight away, choosing by the simulation ratings (see DraftBot). */
    private function autoPickBots(Game $locked): void
    {
        while ($locked->status === Game::DRAFTING && ($next = Draft::picker($locked->draft)) !== null) {
            $seat = $locked->seats()->where('number', $next)->first();
            if (! $seat || ! $seat->is_bot) {
                return;
            }
            $options = Draft::available($locked->draft, $this->registry->componentIds(Draft::KINDS[Draft::stage($locked->draft)]));
            $this->applyPick($locked, $next, DraftBot::fromFile()->choose($locked->draft, $next, $options));
        }
    }

    /**
     * Apply one player action. Throws RuleViolation (and changes nothing) if the rules do not allow it.
     *
     * @param  array<string, mixed>  $action  already validated by GameActionRequest
     */
    public function act(Game $game, Seat $seat, array $action): void
    {
        $events = [];
        DB::transaction(function () use ($game, $seat, $action, &$events) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::ACTIVE) {
                throw new RuleViolation('This game is not being played.');
            }
            $match = $this->engine($locked);
            $action = $this->types->for($locked)->prepareAction($locked, $match, $seat, $action);
            $events = $match->act($seat->number, $action);
            if ($locked->puzzle !== null && $match instanceof GameMatch) {
                $this->settlePuzzle($locked, $match, $events);
            } else {
                $this->runBots($locked, $match, $events);
            }
            $this->save($locked, $match, $events);
        });
        // a plant's quiet sabotage is private to them: announcing it would have every other client reload at that moment, and give it away
        if ($events === [] || array_filter($events, fn (Event $e) => ! ($e->type === 'noted' && ! $e->isPublic())) !== []) {
            $this->announce($game->fresh());
        }
    }

    /**
     * A player gives the game up, whoever's turn it is. Holdfast: their Champion and territory come off the board and the rest play
     * on; Skirmish: the other side wins; solo games (Gauntlet, Expedition, Siege) end where they stand; a Gauntlet table puts them out.
     * If only bots are left playing, the game ends at once.
     */
    public function quit(Game $game, Seat $seat): void
    {
        DB::transaction(function () use ($game, $seat) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::ACTIVE) {
                throw new RuleViolation('This game is not being played.');
            }
            if ($locked->puzzle !== null) {
                throw new RuleViolation('A puzzle has nothing to quit: start it over instead.');
            }
            $match = $this->engine($locked);
            $events = $match->quit($seat->number);
            if ($match instanceof GameMatch && ! $match->isFinished()) {
                $humans = $locked->seats()->where('is_bot', false)->pluck('number');
                if ($humans->every(fn (int $n) => $match->players[$n]->eliminated ?? true)) {
                    array_push($events, ...$match->endAtLeader());
                }
            }
            $this->runBots($locked, $match, $events);
            $this->save($locked, $match, $events);
        });
        $this->announce($game->fresh());
    }

    /**
     * After a move in a puzzle: answer for the other side, then end the game the moment the goal is met (won) or can no
     * longer be (your turn is over).
     *
     * @param  list<Event>  $events
     */
    private function settlePuzzle(Game $game, GameMatch $match, array &$events): void
    {
        $puzzle = PuzzleBook::default()->find((string) $game->puzzle) ?? throw new \LogicException("Unknown puzzle {$game->puzzle}.");
        array_push($events, ...Puzzle::settle($match));
        $status = $puzzle->status($match);
        if ($status !== 'playing') {
            $game->status = Game::FINISHED;
            $game->winner_seat = $status === 'solved' ? Puzzle::YOU : Puzzle::THEM;
            $events[] = new Event('puzzle', ['puzzle' => $puzzle->id(), 'solved' => $status === 'solved']);
        }
    }

    /** The engine of this game's own type, loaded from its saved state. */
    public function engine(Game $game): GameEngine
    {
        return $this->types->for($game)->load($game->state);
    }

    /** The Holdfast match of a Holdfast game (for the parts of the site that read Holdfast state). */
    public function match(Game $game): GameMatch
    {
        $engine = $this->engine($game);

        return $engine instanceof GameMatch ? $engine : throw new \LogicException("Game {$game->uuid} is not a Holdfast game.");
    }

    /** @param  list<Event>  $events */
    private function save(Game $game, GameEngine $match, array $events): void
    {
        $game->state = $match->toArray();
        $game->version++;
        // every step of a window gets a fresh clock; none when nothing is waiting
        $game->pending_until = ! $match->isAnswering() ? null : now()->addSeconds(self::RESPONSE_SECONDS);
        // when a bot is up, it may move again after its pause; nobody is paced otherwise
        $game->bot_ready_at = $game->game_type === Game::TYPE_HOLDFAST && $game->turn_hours === 0 && $this->botDelayMs() > 0 && $this->waitingOnBot($game, $match) ? now()->addMilliseconds($this->botDelayMs()) : null;
        if ($match->isFinished()) {
            $game->status = Game::FINISHED;
            $game->winner_seat = $match->winnerSeat();
        }
        if ($match instanceof SiegeEngine) {
            $game->score = $match->held();
        }
        if ($match instanceof TableEngine) {
            // a table's own clock: the shop closing, a fight nobody has watched
            $due = $match->dueAt();
            $game->turn_deadline = $due === null ? null : Carbon::createFromTimestamp($due);
        }
        $notify = $this->setDeadline($game, $match);
        $game->save();
        if ($notify !== null) {
            $this->tell($game, $notify[0], $notify[1]);
        }
        if ($match->isFinished()) {
            app(RatingService::class)->record($game);
        }

        app(GhostBook::class)->observe($game, $events);

        // only public events are logged: a private one (a hand) must never be readable by the others
        foreach ($events as $event) {
            if ($event->isPublic()) {
                GameEvent::create(['game_id' => $game->id, 'version' => $game->version, 'type' => $event->type, 'data' => $event->data]);
            }
        }
    }

    /**
     * Slow-paced games: a new clock whenever the match starts waiting on someone else (or on an answer).
     *
     * @return ?array{0: int, 1: bool} the seat to tell, and whether it is an answer rather than a turn, when that changed
     */
    private function setDeadline(Game $game, GameEngine $match): ?array
    {
        if ($game->turn_hours === 0) {
            return null;
        }
        if ($match->isFinished()) {
            $game->turn_deadline = null;
            $game->deadline_actor = null;

            return null;
        }
        $answering = $match->isAnswering();
        $actor = $match->awaitedSeat();
        $key = $match->turnNumber() * 4 + $actor * 2 + ($answering ? 1 : 0);
        if ($game->deadline_actor === $key) {
            return null;
        }
        $game->deadline_actor = $key;
        $game->turn_deadline = now()->addHours($game->turn_hours);
        if ($answering) {
            $game->pending_until = $game->turn_deadline;
        }

        return [$actor, $answering];
    }

    private function tell(Game $game, int $seatNumber, bool $answering): void
    {
        $user = $game->seats()->where('number', $seatNumber)->where('is_bot', false)->first()?->user;
        if ($user !== null) {
            $user->notify(new YourTurn($game, $answering));
        }
    }

    /**
     * Slow-paced games whose clock has run out: a bot of easy level takes the rest of the turn (or the answer) for the
     * absent player. Run from the scheduler.
     */
    public function autopilot(Game $game): bool
    {
        $done = DB::transaction(function () use ($game) {
            $locked = Game::query()->lockForUpdate()->find($game->id);
            if (! $locked || $locked->status !== Game::ACTIVE || $locked->turn_hours === 0 || $locked->turn_deadline === null || $locked->turn_deadline->isFuture()) {
                return false;
            }
            $match = $this->engine($locked);
            $actor = $match->awaitedSeat();
            $turn = $match->turnNumber();
            $events = [new Event('turn_timeout', ['player' => $actor])];
            $bot = $this->types->for($locked)->standIn();
            for ($i = 0; $i < 600 && ! $match->isFinished(); $i++) {
                $now = $match->awaitedSeat();
                if ($now !== $actor || $match->turnNumber() !== $turn) {
                    break;
                }
                $ok = $bot->act($match);
                array_push($events, ...$bot->takeEvents());
                if (! $ok) {
                    try {
                        array_push($events, ...$match->forceAdvance());
                    } catch (RuleViolation) {
                        break;
                    }
                }
            }
            $this->runBots($locked, $match, $events);
            $this->save($locked, $match, $events);

            return true;
        });
        if ($done) {
            $this->announce($game->fresh());
        }

        return $done;
    }

    private function bump(Game $game): void
    {
        $game->increment('version');
        $this->announce($game->fresh());
    }

    private function addSeat(Game $game, int $number, string $name, ?User $user): Seat
    {
        return Seat::create([
            'game_id' => $game->id,
            'number' => $number,
            'name' => $name,
            'token' => Str::random(48),
            'user_id' => $user?->id,
            'champion' => $this->registry->componentIds('champions')[0],
            'coach' => $this->registry->componentIds('coaches')[0],
            'sponsor' => $this->registry->componentIds('sponsors')[0],
        ]);
    }

    /** Tell connected clients to refresh. A realtime outage must never fail the action that already succeeded. */
    private function announce(?Game $game): void
    {
        if ($game === null) {
            return;
        }
        try {
            GameUpdated::dispatch($game->uuid, $game->version);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
