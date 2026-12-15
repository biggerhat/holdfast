<?php

namespace App\Game\Gauntlet\Table;

use App\Game\Contracts\GameEngine;
use App\Game\Engine\Event;
use App\Game\Engine\RuleViolation;
use App\Game\Gauntlet\Battle\Arena;
use App\Game\Gauntlet\Battle\Battle;
use App\Game\Gauntlet\Battle\BattleResult;
use App\Game\Gauntlet\Run\BotBoard;
use App\Game\Gauntlet\Run\Lobby;
use App\Game\Gauntlet\Run\Modifiers;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Pool;
use App\Game\Gauntlet\Run\Rand;
use App\Game\Gauntlet\Run\Rules;
use App\Game\Gauntlet\Run\RunBot;
use App\Game\Gauntlet\Run\RunEngine;
use App\Game\Gauntlet\UnitRegistry;
use App\Game\Hex\Hex;
use Illuminate\Support\Carbon;

/**
 * A Gauntlet table of up to eight: every player holds a run of their own (a person's is a `RunEngine` that is `seated`, a made-up
 * player's a headless one), all dealt from one pool of copies, and the round is shared. Everyone shops; when every person has
 * pressed Ready (or the shop timer ran out, and a bot finished their shop) the round is fought for the whole table at once: people
 * meet each other and the made-up players in pairs, and in a boss round every person and every made-up player fights the boss.
 *
 * A fight is played here but paid out by each person's own run when their screen has shown it (`collect`), as in a solo run: the
 * run holds the fight as `pending`, and the table shows that person the standings as they were until then. The made-up players are
 * paid at once. The state is plain data and every draw comes from the seed, so a saved table plays on identically.
 */
final class TableEngine implements GameEngine
{
    public const SIZE = 8;

    /** Seconds a person has to watch their fight before the table collects it for them (the page collects it itself as soon as it has been shown). */
    public const REPLAY_GRACE = 90;

    /** Most actions a stand-in or a made-up player takes shopping in a round. */
    private const SHOP_ACTIONS = 60;

    public int $round = 1;

    /** Every person who is still in has gone, or the last round was played: the table only waits for the fights still to be watched. */
    public bool $over = false;

    /** Seconds a round's shop lasts (0: no limit, the table waits for everyone). */
    public int $shopSeconds = 0;

    /** the strength the made-up players were dealt at (kept so a rematch can offer the same table) */
    public string $difficulty = Rules::DEFAULT_DIFFICULTY;

    /** When the shop closes, as a unix time, or null with no limit. */
    public ?int $deadline = null;

    /**
     * Everyone at the table, people first (a person's id is their seat number).
     *
     * @var list<array{id: int, kind: string, seat: ?int, name: string, commander: string, seed: int, scale: int, skill: string, hp: int, out: ?int, wins: int, losses: int, ready: bool, since: ?int, placement: ?int, engine: array<string, mixed>}>
     */
    public array $entrants = [];

    /** The table as it stood before the last round was fought: what a person still watching their fight is shown. @var list<array<string, mixed>> */
    public array $before = [];

    /** What the last round did: who beat whom, and for how much. @var list<array{a: string, b: string, winner: string, damage: int}> */
    public array $recent = [];

    /** @var array<int, RunEngine> */
    private array $engines = [];

    private static ?Picks $catalogue = null;

    private function __construct(public readonly int $seed, private Pool $pool, private readonly UnitRegistry $registry) {}

    /**
     * @param  list<array{name: string, picks: array{commander: string, coach: string, sponsor: string}}>  $humans  in seat order: the first is seat 1
     * @param  string  $difficulty  a level of `Rules::DIFFICULTIES`: how well the made-up players are paid and how many play for merges
     */
    public static function start(int $seed, array $humans, string $difficulty = Rules::DEFAULT_DIFFICULTY, int $shopSeconds = 0, ?UnitRegistry $registry = null): self
    {
        $registry ??= UnitRegistry::default();
        if ($humans === [] || count($humans) > self::SIZE) {
            throw new \InvalidArgumentException('A table seats one to '.self::SIZE.' people.');
        }
        $table = Rules::DIFFICULTIES[$difficulty] ?? throw new \InvalidArgumentException("Unknown difficulty {$difficulty}.");
        $t = new self($seed, Pool::full($registry), $registry);
        $t->shopSeconds = $shopSeconds;
        $t->difficulty = $difficulty;
        $modifier = Modifiers::default()->idFor($seed);
        $catalogue = $t->catalogue();
        $commanders = array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name']], $catalogue->all('commanders'));

        $names = [];
        foreach ($humans as $i => $h) {
            $id = $i + 1;
            $name = $h['name'];
            for ($n = 2; in_array($name, $names, true); $n++) {
                $name = $h['name'].' '.$n;
            }
            $names[] = $name;
            $engine = RunEngine::seated($seed + 104729 * $id, $registry, $t->pool, $h['picks'], $modifier);
            $t->entrants[] = self::entrant($id, 'human', $id, $name, $catalogue->find('commanders', $h['picks']['commander'])['name'], $seed + 104729 * $id, 100, 'basic', $engine);
            $t->engines[$id] = $engine;
        }
        $bots = self::SIZE - count($humans);
        $botNames = Lobby::names($seed, $bots, $names);
        $scales = [];
        for ($i = 0; $i < $bots; $i++) {
            $scales[count($humans) + $i + 1] = 100 + Rand::draw($seed, 900 + $i, 31);
        }
        // the strongest of them play for merges
        $byScale = $scales;
        arsort($byScale);
        $merging = array_slice(array_keys($byScale), 0, (int) round(count($byScale) * $table['stars_pct'] / 100));
        for ($i = 0; $i < $bots; $i++) {
            $id = count($humans) + $i + 1;
            $rival = ['id' => $id, 'seed' => $seed + 104729 * $id, 'commander' => $commanders[Rand::draw($seed, 800 + $i, count($commanders))]['name']];
            $engine = RunEngine::rival($rival['seed'], $registry, $t->pool, RunEngine::picksFor($rival, $catalogue), $modifier);
            $engine->setIncomePenalty($table['income_penalty']);
            $t->entrants[] = self::entrant($id, 'bot', null, $botNames[$i], $rival['commander'], $rival['seed'], $scales[$id], in_array($id, $merging, true) ? 'stars' : 'basic', $engine);
            $t->engines[$id] = $engine;
        }
        $t->shopBots();
        $t->deadline = $shopSeconds > 0 ? Carbon::now()->getTimestamp() + $shopSeconds : null;

        return $t;
    }

    /** @return array<string, mixed> */
    private static function entrant(int $id, string $kind, ?int $seat, string $name, string $commander, int $seed, int $scale, string $skill, RunEngine $engine): array
    {
        return ['id' => $id, 'kind' => $kind, 'seat' => $seat, 'name' => $name, 'commander' => $commander, 'seed' => $seed, 'scale' => $scale, 'skill' => $skill, 'hp' => Rules::START_HP, 'out' => null, 'wins' => 0, 'losses' => 0,
            'ready' => $kind === 'bot', 'since' => null, 'placement' => null, 'engine' => $engine->toArray(withPool: false)];
    }

    public function catalogue(): Picks
    {
        return self::$catalogue ??= Picks::default($this->registry);
    }

    // --- who is who ---------------------------------------------------------------------------------------------------

    public function engine(int $id): RunEngine
    {
        return $this->engines[$id] ??= RunEngine::fromArray($this->entrants[$id - 1]['engine'], $this->registry, null, $this->pool);
    }

    /** The person in a seat, as the table keeps them. @return array<string, mixed> */
    public function person(int $seat): array
    {
        foreach ($this->entrants as $e) {
            if ($e['kind'] === 'human' && $e['seat'] === $seat) {
                return $e;
            }
        }
        throw new RuleViolation('You are not at this table.');
    }

    /** The run a person plays: what their screen shows, apart from the table. */
    public function runOf(int $seat): RunEngine
    {
        return $this->engine($this->person($seat)['id']);
    }

    /** @param  array<string, mixed>  $e */
    public function label(array $e): string
    {
        return $e['name'].' ('.$e['commander'].')';
    }

    /** @return list<int> the people still in the game (not out) */
    private function peopleIn(): array
    {
        return array_values(array_map(fn (array $e) => $e['id'], array_filter($this->entrants, fn (array $e) => $e['kind'] === 'human' && $e['out'] === null)));
    }

    private function hpOf(array $e): int
    {
        // a person's health is their run's, which changes only when they have watched the fight (so it is never ahead of their screen)
        return $e['kind'] === 'human' ? $this->engine($e['id'])->hp : $e['hp'];
    }

    // --- the table -----------------------------------------------------------------------------------------------------

    /**
     * Everyone, best first: still in beats out, those who went out later beat those who went out sooner, then health, then wins.
     *
     * @return list<array{id: int, name: string, kind: string, hp: int, out: ?int, wins: int, losses: int, placement: ?int}>
     */
    public function rows(): array
    {
        $rows = array_map(fn (array $e) => ['id' => $e['id'], 'name' => $this->label($e), 'kind' => $e['kind'], 'hp' => $this->hpOf($e), 'out' => $e['out'], 'wins' => $e['wins'], 'losses' => $e['losses'], 'placement' => $e['placement']], $this->entrants);
        usort($rows, fn (array $a, array $b) => [$b['out'] ?? PHP_INT_MAX, $b['hp'], $b['wins'], $a['id']] <=> [$a['out'] ?? PHP_INT_MAX, $a['hp'], $a['wins'], $b['id']]);

        return $rows;
    }

    /**
     * The table as one person sees it: the standings as they were before the last round until they have watched their own fight,
     * and what each person is doing.
     *
     * @return list<array<string, mixed>>
     */
    public function standingsFor(int $seat): array
    {
        $me = $this->person($seat);
        $rows = $this->engine($me['id'])->pending !== null && $this->before !== [] ? $this->before : $this->rows();

        return array_map(function (array $r) use ($me) {
            $e = $this->entrants[$r['id'] - 1];

            return [...$r, 'you' => $r['id'] === $me['id'], 'doing' => $this->doing($e)];
        }, $rows);
    }

    /**
     * The table as someone with no seat sees it: the standings as they were before the last round while anybody has a fight still to
     * watch (so a spectator cannot spoil it for them), and what each person is doing.
     *
     * @return list<array<string, mixed>>
     */
    public function standingsForWatcher(): array
    {
        $unwatched = $this->watching() !== [] && $this->before !== [];

        return array_map(fn (array $r) => [...$r, 'you' => false, 'doing' => $this->doing($this->entrants[$r['id'] - 1])], $unwatched ? $this->before : $this->rows());
    }

    /** What a person at the table is up to: null for a made-up player. */
    private function doing(array $e): ?string
    {
        if ($e['kind'] === 'bot') {
            return null;
        }

        return match (true) {
            $e['out'] !== null => 'out',
            $this->engine($e['id'])->pending !== null => 'watching',
            $e['ready'] => 'ready',
            default => 'shopping',
        };
    }

    // --- the GameEngine contract ---------------------------------------------------------------------------------------

    /** The first person the round is waiting for (a table waits for everyone, so any seat is a fair answer). */
    public function awaitedSeat(): int
    {
        foreach ($this->entrants as $e) {
            if ($e['kind'] === 'human' && $e['out'] === null && ! $e['ready']) {
                return $e['seat'];
            }
        }

        return 1;
    }

    public function isAnswering(): bool
    {
        return false;
    }

    /** Over, and every fight has been watched (or collected for the people who left). */
    public function isFinished(): bool
    {
        return $this->over && $this->watching() === [];
    }

    public function turnNumber(): int
    {
        return $this->round;
    }

    public function winnerSeat(): ?int
    {
        foreach ($this->entrants as $e) {
            if ($e['placement'] === 1 && $e['kind'] === 'human') {
                return $e['seat'];
            }
        }

        return null;
    }

    /** @return list<int> the people whose fight has been played but not yet paid out */
    public function watching(): array
    {
        return array_values(array_map(fn (array $e) => $e['id'], array_filter($this->entrants, fn (array $e) => $e['kind'] === 'human' && $this->engine($e['id'])->pending !== null)));
    }

    /**
     * Move the table on without waiting for anyone: fights are collected, shops finished by a bot, and the round fought. Used by the
     * stand-in when the clock has run out, and when a table is stuck.
     *
     * @return list<Event>
     */
    public function forceAdvance(): array
    {
        return $this->tick(PHP_INT_MAX, force: true);
    }

    /** When something is due without anyone acting (a fight to collect, the shop to close): a unix time, or null. */
    public function dueAt(): ?int
    {
        $due = [];
        foreach ($this->watching() as $id) {
            $due[] = ($this->entrants[$id - 1]['since'] ?? 0) + self::REPLAY_GRACE;
        }
        if (! $this->over && $this->deadline !== null) {
            $due[] = $this->deadline;
        }

        return $due === [] ? null : min($due);
    }

    /**
     * Do what has come due by $now: collect the fights nobody watched, and when the shop has closed let a bot finish the shop of anyone
     * who is not ready, then fight the round.
     *
     * @return list<Event>
     */
    public function tick(int $now, bool $force = false): array
    {
        $events = [];
        foreach ($this->watching() as $id) {
            if ($now >= ($this->entrants[$id - 1]['since'] ?? 0) + self::REPLAY_GRACE) {
                array_push($events, ...$this->collectFor($id));
            }
        }
        if (! $this->over && ($force || ($this->deadline !== null && $now >= $this->deadline))) {
            foreach ($this->peopleIn() as $id) {
                if (! $this->entrants[$id - 1]['ready']) {
                    $this->standIn($id);
                }
            }
        }

        return [...$events, ...$this->resolveIfReady()];
    }

    /**
     * A person leaves the table: their run is over (they finish where the table stands), their units go back to the pool, and
     * the round they were holding up goes ahead without them.
     *
     * @return list<Event>
     */
    public function quit(int $seat): array
    {
        $e = $this->person($seat);
        $id = $e['id'];
        if ($this->over || $e['out'] !== null) {
            throw new RuleViolation('You are out of this game.');
        }
        $this->engine($id)->quit(RunEngine::SEAT);
        $this->entrants[$id - 1]['out'] = $this->round;
        $this->entrants[$id - 1]['ready'] = false;
        $this->placeTheOut();
        $this->finish($id);
        $events = [new Event('table_quit', ['seat' => $seat, 'name' => $e['name'], 'round' => $this->round])];
        if ($this->peopleIn() === [] || count(array_filter($this->entrants, fn (array $x) => $x['out'] === null)) <= 1) {
            $this->over = true;
            foreach ($this->rows() as $i => $row) {
                $this->entrants[$row['id'] - 1]['placement'] ??= $i + 1;
            }
            foreach ($this->watching() as $w) {
                $this->engine($w)->closing = true;
            }
            foreach ($this->entrants as $x) {
                if ($x['kind'] === 'human' && $this->engine($x['id'])->pending === null) {
                    $this->finish($x['id']);
                }
            }

            return $events;
        }

        return [...$events, ...$this->resolveIfReady()];
    }

    /**
     * @param  array<string, mixed>  $action
     * @return list<Event>
     */
    public function act(int $seat, array $action): array
    {
        $e = $this->person($seat);
        $id = $e['id'];
        $type = $action['type'] ?? null;
        if ($type === 'collect') {
            return $this->collectFor($id);
        }
        if ($this->over || $e['out'] !== null) {
            throw new RuleViolation('You are out of this game.');
        }
        $run = $this->engine($id);
        if ($run->pending !== null) {
            throw new RuleViolation('Watch the fight first.');
        }
        if ($type === 'ready' || $type === 'fight') {
            $run->assertReady();
            $this->entrants[$id - 1]['ready'] = true;

            return $this->resolveIfReady();
        }
        if ($type === 'unready') {
            $this->entrants[$id - 1]['ready'] = false;

            return [];
        }
        if ($e['ready']) {
            throw new RuleViolation('You are ready: take that back to change your shop.');
        }

        return $run->act(RunEngine::SEAT, $action);
    }

    // --- collecting a fight ----------------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function collectFor(int $id): array
    {
        $run = $this->engine($id);
        if ($run->pending === null) {
            throw new RuleViolation('There is no fight to collect.');
        }
        $run->closing = $this->over;
        // the run's own end (out of health) is the table's to word: its placement is the table's
        $events = array_values(array_filter($run->act(RunEngine::SEAT, ['type' => 'collect']), fn (Event $e) => $e->type !== 'run_end'));
        $this->entrants[$id - 1]['since'] = null;
        // the next round's opponent is not known until it is fought
        $run->opponent = null;
        $this->finish($id);

        return [...$events, ...$this->resolveIfReady()];
    }

    /** A person whose fight has been paid out, and who is out or the table is over, is done: say where they placed. */
    private function finish(int $id): void
    {
        $e = $this->entrants[$id - 1];
        $run = $this->engine($id);
        if (! $this->over && $e['out'] === null) {
            return;
        }
        $run->placement = $e['placement'];
        $run->status = $e['placement'] === 1 ? 'won' : 'lost';
        if ($e['out'] !== null && $run->status === 'lost') {
            // what an eliminated person held goes back for the rest
            $run->release();
            $run->status = 'lost';
        }
    }

    // --- the round ---------------------------------------------------------------------------------------------------------

    /** @return list<Event> */
    private function resolveIfReady(): array
    {
        if ($this->over) {
            return [];
        }
        foreach ($this->peopleIn() as $id) {
            if (! $this->entrants[$id - 1]['ready'] || $this->engine($id)->pending !== null) {
                return [];
            }
        }

        return $this->resolve();
    }

    /** Fight the round for everyone. @return list<Event> */
    private function resolve(): array
    {
        $round = $this->round;
        $this->before = $this->rows();
        $this->recent = [];
        $events = [];
        /** @var array<int, ?bool> $won who won, by id (null for a draw or a bye) */
        $won = [];
        $alive = array_values(array_map(fn (array $e) => $e['id'], array_filter($this->entrants, fn (array $e) => $e['out'] === null)));

        if (Rules::isBoss($round)) {
            // everyone fights the boss, with their own board
            $boss = RunEngine::bossOpponent($this->seed, $round, $this->registry);
            foreach ($alive as $id) {
                array_push($events, ...$this->fightBoard($id, $boss, $won));
            }
        } else {
            foreach (Lobby::pairs(array_map(fn (array $e) => ['id' => $e['id'], 'out' => $e['out']], $this->entrants), $this->seed, $round, false) as [$a, $b]) {
                if ($b === null) {
                    // an odd one out has no one to fight: a person meets a passing squad of the round's strength, a made-up player rests
                    if ($this->entrants[$a - 1]['kind'] === 'human') {
                        array_push($events, ...$this->fightBoard($a, [...BotBoard::build($this->seed, $round, $this->registry), 'label' => 'A passing squad'], $won));
                    }

                    continue;
                }
                array_push($events, ...$this->duel($a, $b, $won));
            }
        }
        // the made-up players are paid and shop for the next round; a person is paid when they have watched their fight
        foreach ($this->entrants as $e) {
            if ($e['kind'] !== 'bot') {
                continue;
            }
            $bot = $this->engine($e['id']);
            if ($e['out'] !== null) {
                if ($bot->status !== 'out') {
                    $bot->release();
                }
            } else {
                $bot->payRound($won[$e['id']] ?? null);
            }
        }
        $this->placeTheOut();
        $this->round++;
        $this->over = $this->peopleIn() === [] || $this->round > Rules::MAX_ROUNDS || count(array_filter($this->entrants, fn (array $e) => $e['out'] === null)) <= 1;
        if ($this->over) {
            foreach ($this->rows() as $i => $row) {
                $this->entrants[$row['id'] - 1]['placement'] ??= $i + 1;
            }
        } else {
            $this->shopBots();
            foreach ($this->entrants as $i => $e) {
                if ($e['kind'] === 'human') {
                    $this->entrants[$i]['ready'] = false;
                }
            }
            $this->deadline = $this->shopSeconds > 0 ? Carbon::now()->getTimestamp() + self::REPLAY_GRACE + $this->shopSeconds : null;
        }
        $events[] = new Event('standings', ['round' => $round, 'results' => $this->recent]);
        foreach ($this->watching() as $id) {
            $this->engine($id)->closing = $this->over;
        }
        // a person put out, or everyone who has nothing to watch at a table that is over, is done at once
        foreach ($this->entrants as $e) {
            if ($e['kind'] === 'human' && $this->engine($e['id'])->pending === null && ($this->over || $e['out'] !== null)) {
                $this->finish($e['id']);
            }
        }

        return $events;
    }

    /** Those put out this round get their final place: the table as it now stands decides it, and it cannot change later. */
    private function placeTheOut(): void
    {
        foreach ($this->rows() as $i => $row) {
            $e = &$this->entrants[$row['id'] - 1];
            if ($e['out'] !== null && $e['placement'] === null) {
                $e['placement'] = $i + 1;
            }
            unset($e);
        }
    }

    /**
     * One player against a board that is not another player's (the boss, a passing squad): from their own side.
     *
     * @param  array<string, mixed>  $opponent
     * @param  array<int, ?bool>  $won
     * @return list<Event>
     */
    private function fightBoard(int $id, array $opponent, array &$won): array
    {
        $run = $this->engine($id);
        $result = $run->rehearse(against: $opponent);
        $you = $this->entrants[$id - 1];
        $hit = $this->hitOf($result);
        $lost = $result->winner === 'b';
        $out = $lost && $this->takeHit($id, $hit);
        $this->count($id, $result->winner === 'a' ? true : ($lost ? false : null), $won);
        $this->recent[] = ['a' => $you['name'], 'b' => $opponent['label'], 'winner' => $result->winner, 'damage' => $lost ? $this->damageTo($id, $hit) : 0];
        if ($you['kind'] === 'bot') {
            if ($result->winner === 'a' && isset($opponent['boss'])) {
                $run->dropItems(Rules::BOSS_DROPS, 'the boss');
            }

            return [];
        }

        return $this->hold($id, $opponent, $result, $out, []);
    }

    /**
     * Two players fight: the fight is played once, from the first's side, and the second is shown the same fight mirrored.
     *
     * @param  array<int, ?bool>  $won
     * @return list<Event>
     */
    private function duel(int $x, int $y, array &$won): array
    {
        $a = $this->engine($x);
        $b = $this->engine($y);
        // each side's Coach takes its toll on the other's units
        $unitsA = self::debuffed($a->fielded(), $b->enemyBlock());
        $unitsB = self::debuffed($b->fielded(), $a->enemyBlock());
        $theirs = Lobby::flip(['units' => $unitsB, 'walls' => $b->walls]);
        $map = Arena::standard();
        foreach (array_unique([...$a->walls, ...$theirs['walls']]) as $edge) {
            [$p, $q] = array_map(fn (string $key) => Hex::fromKey($key), explode('|', $edge));
            $map->addWall($p, $q);
        }
        $result = Battle::run($map, $unitsA, $theirs['units'], $this->registry, ($this->seed & 0x7FFFFFFF) + $this->round * 7919 + $x * 31 + $y);
        $mirrored = Lobby::mirrorFight($result->setup, $result->events);
        $seenByB = new BattleResult($result->winner === 'a' ? 'b' : ($result->winner === 'b' ? 'a' : 'draw'), $result->ticks, $result->survivors, $mirrored['events'], $mirrored['setup']);
        $hit = $this->hitOf($result);
        $loser = $result->winner === 'a' ? $y : ($result->winner === 'b' ? $x : null);
        $out = $loser !== null && $this->takeHit($loser, $hit);
        $this->count($x, $result->winner === 'a' ? true : ($result->winner === 'b' ? false : null), $won);
        $this->count($y, $result->winner === 'b' ? true : ($result->winner === 'a' ? false : null), $won);
        $this->recent[] = ['a' => $this->entrants[$x - 1]['name'], 'b' => $this->entrants[$y - 1]['name'], 'winner' => $result->winner, 'damage' => $loser === null ? 0 : $this->damageTo($loser, $hit)];

        $ofA = ['label' => $this->label($this->entrants[$y - 1]), 'units' => $theirs['units'], 'walls' => $theirs['walls'], 'owned' => true];
        $mine = Lobby::flip(['units' => $unitsA, 'walls' => $a->walls]);
        $ofB = ['label' => $this->label($this->entrants[$x - 1]), 'units' => $mine['units'], 'walls' => $mine['walls'], 'owned' => true];
        $events = [];
        // whoever won and put the other out takes what that drops
        $knockA = $result->winner === 'a' && $out ? [$this->label($this->entrants[$y - 1])] : [];
        $knockB = $result->winner === 'b' && $out ? [$this->label($this->entrants[$x - 1])] : [];
        if ($this->entrants[$x - 1]['kind'] === 'human') {
            array_push($events, ...$this->hold($x, $ofA, $result, $loser === $x && $out, $knockA));
        } elseif ($knockA !== []) {
            $a->dropItems(Rules::KNOCKOUT_DROPS, 'the table');
        }
        if ($this->entrants[$y - 1]['kind'] === 'human') {
            array_push($events, ...$this->hold($y, $ofB, $seenByB, $loser === $y && $out, $knockB));
        } elseif ($knockB !== []) {
            $b->dropItems(Rules::KNOCKOUT_DROPS, 'the table');
        }

        return $events;
    }

    /**
     * @param  list<array<string, mixed>>  $units
     * @param  array<string, int>  $by  what the other side's Coach takes off every unit (percent)
     * @return list<array<string, mixed>>
     */
    private static function debuffed(array $units, array $by): array
    {
        if ($by === []) {
            return $units;
        }

        return array_map(function (array $u) use ($by) {
            $bonus = $u['bonus'] ?? [];
            foreach ($by as $key => $amount) {
                $bonus[$key] = ($bonus[$key] ?? 0) + $amount;
            }

            return [...$u, 'bonus' => $bonus];
        }, $units);
    }

    /** What a lost fight costs: the winner's surviving tiers, a little more as the rounds go. */
    private function hitOf(BattleResult $result): int
    {
        return Rules::fightDamage($this->round, array_sum(array_map(fn (array $s) => $this->registry->unit($s['unit'])['tier'], $result->survivors)));
    }

    /** What a made-up player takes of a hit: they fight about half their fights, so at full damage the table would empty long before the end. */
    private function damageTo(int $id, int $hit): int
    {
        return $this->entrants[$id - 1]['kind'] === 'bot' ? intdiv($hit * Rules::RIVAL_DAMAGE_PCT, 100) : $hit;
    }

    /**
     * A loser takes the hit: a made-up player's health changes at once, a person's when their fight is collected. True when it puts them out.
     */
    private function takeHit(int $id, int $hit): bool
    {
        $e = &$this->entrants[$id - 1];
        $damage = $this->damageTo($id, $hit);
        $out = Rules::healthAfter($this->hpOf($e), $damage) <= 0;
        if ($e['kind'] === 'bot') {
            $e['hp'] = Rules::healthAfter($e['hp'], $damage);
        }
        if ($out) {
            $e['out'] = $this->round;
        }

        return $out;
    }

    /** @param  array<int, ?bool>  $won */
    private function count(int $id, ?bool $result, array &$won): void
    {
        $won[$id] = $result;
        if ($result === true) {
            $this->entrants[$id - 1]['wins']++;
        } elseif ($result === false) {
            $this->entrants[$id - 1]['losses']++;
        }
    }

    /**
     * A person's fight, held by their run to be watched; the fight is logged with the seat it is for.
     *
     * @param  array<string, mixed>  $opponent
     * @param  list<string>  $knockouts
     * @return list<Event>
     */
    private function hold(int $id, array $opponent, BattleResult $result, bool $out, array $knockouts): array
    {
        $events = $this->engine($id)->holdFight($opponent, $result, $knockouts);
        $this->entrants[$id - 1]['since'] = Carbon::now()->getTimestamp();

        return array_map(fn (Event $e) => $e->type === 'fight' ? new Event('fight', [...$e->data, 'seat' => $this->entrants[$id - 1]['seat'], 'out' => $out]) : $e, $events);
    }

    // --- the made-up players and the stand-in ---------------------------------------------------------------------------------

    /** Every made-up player still in shops for the round. */
    private function shopBots(): void
    {
        foreach ($this->entrants as $e) {
            if ($e['kind'] !== 'bot' || $e['out'] !== null) {
                continue;
            }
            $this->shop($this->engine($e['id']), new RunBot($this->registry, skill: $e['skill']));
        }
    }

    /** Finish a person's shop for them (the clock ran out), and ready them. */
    private function standIn(int $id): void
    {
        $run = $this->engine($id);
        $this->shop($run, new RunBot($this->registry));
        // whatever the bot could not answer is taken the quickest way: a reward skipped, the visitor's first answer that can be given
        if ($run->offer !== null) {
            $run->act(RunEngine::SEAT, ['type' => 'skip_relic']);
        }
        if ($run->event !== null) {
            foreach (range(0, 3) as $index) {
                try {
                    $run->act(RunEngine::SEAT, ['type' => 'event', 'index' => $index]);

                    break;
                } catch (RuleViolation) {
                }
            }
        }
        // a board over its limit is trimmed, the weakest first (the bot never goes over, but a person may have)
        while (count($run->board) > $run->boardSize()) {
            $tile = array_key_last($run->board);
            $run->act(RunEngine::SEAT, ['type' => 'sell', 'from' => ['zone' => 'board', 'ref' => $tile]]);
        }
        $this->entrants[$id - 1]['ready'] = true;
    }

    private function shop(RunEngine $run, RunBot $bot): void
    {
        for ($i = 0; $i < self::SHOP_ACTIONS; $i++) {
            try {
                $action = $bot->nextAction($run);
                if ($action['type'] === 'ready') {
                    return;
                }
                $run->act(RunEngine::SEAT, $action);
            } catch (RuleViolation) {
                return;
            }
        }
    }

    // --- saving ---------------------------------------------------------------------------------------------------------------

    public function toArray(): array
    {
        $entrants = [];
        foreach ($this->entrants as $e) {
            if (isset($this->engines[$e['id']])) {
                $e['engine'] = $this->engines[$e['id']]->toArray(withPool: false);
            }
            $entrants[] = $e;
        }

        return ['table' => true, 'seed' => $this->seed, 'round' => $this->round, 'over' => $this->over, 'shop_seconds' => $this->shopSeconds, 'difficulty' => $this->difficulty, 'deadline' => $this->deadline,
            'pool' => $this->pool->toArray(), 'entrants' => $entrants, 'before' => $this->before, 'recent' => $this->recent];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d, ?UnitRegistry $registry = null): self
    {
        $registry ??= UnitRegistry::default();
        $t = new self($d['seed'], Pool::fromArray($d['pool'], $registry), $registry);
        $t->round = $d['round'];
        $t->over = $d['over'];
        $t->shopSeconds = $d['shop_seconds'];
        $t->difficulty = $d['difficulty'] ?? Rules::DEFAULT_DIFFICULTY;
        $t->deadline = $d['deadline'];
        $t->entrants = $d['entrants'];
        $t->before = $d['before'] ?? [];
        $t->recent = $d['recent'] ?? [];

        return $t;
    }
}
