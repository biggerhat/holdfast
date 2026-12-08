<?php

namespace App\Console\Commands;

use App\Game\Board\Maps;
use App\Game\Cards\CardRegistry;
use App\Game\Engine\GameMatch;
use App\Game\Rules\RuleSet;
use App\Game\Sim\Bot;
use Illuminate\Console\Command;
use Random\Engine\Mt19937;
use Random\Randomizer;

class SimulateGames extends Command
{
    protected $signature = 'holdfast:simulate {--games=1000 : Games to play} {--seed=1 : Starting seed} {--max-rounds=60 : Rounds before a game is called} {--cards : Also report per-card win rates} {--ratings= : Write the rating tables the draft bots use (win rates by matchup and pairing) to this JSON file} {--duel= : Two bot levels, e.g. normal,easy: they swap seats every game and the report shows the win rate of each level} {--rules= : JSON of rule overrides, e.g. {"freeMovement":true}} {--map=classic : Board shape: classic, corridor, ring, ruins, fortress, random or mixed}';

    protected $description = 'Play bot-vs-bot games with random Champion/Coach/Sponsor loadouts and report balance numbers';

    public function handle(): int
    {
        $registry = CardRegistry::default();
        $games = (int) $this->option('games');
        $seed = (int) $this->option('seed');
        $cap = (int) $this->option('max-rounds');
        $kinds = ['champions' => 'Champion', 'coaches' => 'Coach', 'sponsors' => 'Sponsor'];
        $extra = ['style' => 'Style', 'champion+style' => 'Champion / style', 'level' => 'Bot level'];
        $duel = $this->option('duel') ? explode(',', (string) $this->option('duel')) : ['normal', 'normal'];
        $ids = array_map(fn ($k) => $registry->componentIds($k), array_keys($kinds));
        $tally = []; // [kind][id] => [games, wins]
        $cards = []; // card => [games played in, wins in]
        $pairs = []; // 'matchup' | 'coach' | 'sponsor' => key => [games, wins]
        $seatWins = [1 => 0, 2 => 0];
        $ends = ['territory' => 0, 'elimination' => 0, 'called' => 0, 'stuck' => 0];
        $rounds = 0;
        $lengths = []; // [rounds, falls] per game
        $econ = ['turns' => 0, 'pitches' => 0, 'energy_left' => 0, 'hand_left' => 0];

        for ($g = 0; $g < $games; $g++) {
            $rng = new Randomizer(new Mt19937($seed + $g));
            $load = [];
            $stats = [];
            $decks = [];
            foreach ([1, 2] as $seat) {
                $load[$seat] = array_map(fn ($list) => $list[$rng->getInt(0, count($list) - 1)], $ids);
                $stats[$seat] = $registry->championStats($load[$seat][0]);
                $decks[$seat] = $registry->buildDeck(...$load[$seat]);
            }
            [$m] = GameMatch::start(RuleSet::default([...(json_decode((string) ($this->option('rules') ?: '{}'), true) ?: []), 'map' => $this->option('map') === 'mixed' ? array_keys(Maps::NAMES)[$g % count(Maps::NAMES)] : $this->option('map'), 'mapSeed' => $seed + $g]), [1, 2], $stats, $decks, $registry, new Randomizer(new Mt19937($seed + $g)));
            $styles = [1 => Bot::STYLES[$rng->getInt(0, count(Bot::STYLES) - 1)], 2 => Bot::STYLES[$rng->getInt(0, count(Bot::STYLES) - 1)]];
            $levels = $g % 2 === 0 ? [1 => $duel[0], 2 => $duel[1]] : [1 => $duel[1], 2 => $duel[0]];
            $bots = [1 => new Bot($rng, $styles[1], $levels[1]), 2 => new Bot($rng, $styles[2], $levels[2])];

            $steps = 0;
            $stuck = false;
            while (! $m->isFinished() && $m->round <= $cap && $steps++ < 5000) {
                $actor = $m->pending !== null ? $m->reactionResponder() : $m->activePlayerId();
                if (! $bots[$actor]->act($m)) {
                    $stuck = true;
                    break;
                }
            }
            $rounds += $m->round;
            $lengths[] = [$m->round, array_sum(array_map(fn ($p) => $p->deaths, $m->players))];
            foreach ($bots as $b) {
                foreach ($b->stats as $k => $v) {
                    $econ[$k] += $v;
                }
            }
            if ($stuck) {
                $ends['stuck']++;
                if (getenv('HOLDFAST_DEBUG_STUCK')) {
                    foreach (array_slice($bots[$actor]->events, -12) as $e) {
                        $this->line($e->type.' '.json_encode($e->data));
                    }
                }
                $this->warn(sprintf('Stuck (%s): seed %d, round %d, active %d, phase %s, pending %s, loadout %s', $bots[$actor]->lastViolation ?? '?', $seed + $g, $m->round, $m->activePlayerId(), $m->phase->value, $m->pending ? $m->pending['card'].'/'.$m->stage() : 'none', json_encode($load)));

                continue;
            }
            if (! $m->isFinished()) {
                // called at the round cap: whoever holds more ground takes it, a level board is no result
                $ends['called']++;
                [$a, $b] = [$m->board->countOwnedBy(1), $m->board->countOwnedBy(2)];
                if ($a === $b) {
                    continue;
                }
                $m->winner = $a > $b ? 1 : 2;
            } else {
                $alive = count(array_filter($m->players, fn ($p) => $p->isAlive()));
                $ends[$alive < 2 ? 'elimination' : 'territory']++;
            }
            $seatWins[$m->winner]++;
            foreach ([1, 2] as $seat) {
                $won = $m->winner === $seat ? 1 : 0;
                foreach ([['matchup', $load[$seat][0].'|'.$load[3 - $seat][0]], ['coach', $load[$seat][0].'|'.$load[$seat][1]], ['sponsor', $load[$seat][0].'|'.$load[$seat][2]]] as [$table, $key]) {
                    $pairs[$table][$key][0] = ($pairs[$table][$key][0] ?? 0) + 1;
                    $pairs[$table][$key][1] = ($pairs[$table][$key][1] ?? 0) + $won;
                }
            }
            foreach ([1, 2] as $seat) {
                foreach (array_keys($kinds) as $i => $kind) {
                    $t = &$tally[$kind][$load[$seat][$i]];
                    $t ??= [0, 0];
                    $t[0]++;
                    $t[1] += $m->winner === $seat ? 1 : 0;
                    unset($t);
                }
                $t = &$tally['level'][$levels[$seat]];
                $t ??= [0, 0];
                $t[0]++;
                $t[1] += $m->winner === $seat ? 1 : 0;
                unset($t);
                $t = &$tally['style'][$styles[$seat]];
                $t ??= [0, 0];
                $t[0]++;
                $t[1] += $m->winner === $seat ? 1 : 0;
                unset($t);
                $t = &$tally['champion+style'][$load[$seat][0].' / '.$styles[$seat]];
                $t ??= [0, 0];
                $t[0]++;
                $t[1] += $m->winner === $seat ? 1 : 0;
                unset($t);
                foreach (array_unique($bots[$seat]->played) as $card) {
                    $c = &$cards[$card];
                    $c ??= [0, 0];
                    $c[0]++;
                    $c[1] += $m->winner === $seat ? 1 : 0;
                    unset($c);
                }
            }
        }

        $decided = array_sum($seatWins);
        $this->info(sprintf('%d games, avg %.1f rounds. Ended by: territory %d, elimination %d, called at round %d (judged on tiles): %d, stuck: %d', $games, $rounds / max(1, $games), $ends['territory'], $ends['elimination'], $cap, $ends['called'], $ends['stuck']));
        usort($lengths, fn ($a, $b) => $a[0] <=> $b[0]);
        $n = max(1, count($lengths));
        $tail = array_slice($lengths, (int) floor($n * 0.9));
        $this->line(sprintf('Length: median %d rounds, p90 %d, p99 %d, longest %d; %.1f%% run past round 25. Falls per game %.1f (longest tenth: %.1f).', $lengths[(int) floor($n * 0.5)][0] ?? 0, $lengths[(int) floor($n * 0.9)][0] ?? 0, $lengths[(int) floor($n * 0.99)][0] ?? 0, end($lengths)[0] ?? 0, 100 * count(array_filter($lengths, fn ($l) => $l[0] > 25)) / $n, array_sum(array_column($lengths, 1)) / $n, $tail === [] ? 0 : array_sum(array_column($tail, 1)) / count($tail)));
        $this->line(sprintf('First seat won %.1f%% of %d decided games.', 100 * $seatWins[1] / max(1, $decided), $decided));
        $t = max(1, $econ['turns']);
        $this->line(sprintf('Per turn: %.2f pitches, %.1f Energy unspent, %.1f cards left in hand (%d turns).', $econ['pitches'] / $t, $econ['energy_left'] / $t, $econ['hand_left'] / $t, $econ['turns']));
        foreach ($kinds + $extra as $kind => $label) {
            $rows = [];
            foreach ($tally[$kind] ?? [] as $id => [$n, $w]) {
                $rows[] = [$id, $n, sprintf('%.1f%%', 100 * $w / $n)];
            }
            usort($rows, fn ($a, $b) => (float) $b[2] <=> (float) $a[2]);
            $this->table([$label, 'Games', 'Win rate'], $rows);
        }
        if ($path = $this->option('ratings')) {
            $rate = fn (array $t) => array_map(fn ($c) => round($c[1] / max(1, $c[0]), 4), $t);
            file_put_contents($path, json_encode([
                'games' => $games,
                'champion' => $rate($tally['champions'] ?? []), 'coach' => $rate($tally['coaches'] ?? []), 'sponsor' => $rate($tally['sponsors'] ?? []),
                'matchup' => $rate($pairs['matchup'] ?? []), 'champion_coach' => $rate($pairs['coach'] ?? []), 'champion_sponsor' => $rate($pairs['sponsor'] ?? []),
            ], JSON_PRETTY_PRINT)."\n");
            $this->info("Wrote ratings to {$path}");
        }
        if ($this->option('cards')) {
            $rows = [];
            foreach ($cards as $id => [$n, $w]) {
                $rows[] = [$id, $n, sprintf('%.1f%%', 100 * $w / $n)];
            }
            usort($rows, fn ($a, $b) => (float) $b[2] <=> (float) $a[2]);
            $this->table(['Card', 'Games it was played in', 'Win rate in those'], $rows);
        }

        return self::SUCCESS;
    }
}
