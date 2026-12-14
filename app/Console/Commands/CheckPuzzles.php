<?php

namespace App\Console\Commands;

use App\Game\Cards\CardRegistry;
use App\Game\Engine\GameMatch;
use App\Game\Engine\RuleViolation;
use App\Game\Puzzles\Puzzle;
use App\Game\Puzzles\PuzzleBook;
use App\Game\Puzzles\Solver;
use App\Game\Sim\Bot;
use Illuminate\Console\Command;

/** For writing puzzles: can each be solved, how short is the shortest way, how many ways are there, and does the ordinary bot stumble on one. */
class CheckPuzzles extends Command
{
    protected $signature = 'holdfast:puzzles {--only= : one puzzle id} {--depth=6 : most actions searched} {--show=3 : solutions printed} {--record : write the shortest way found into puzzles.json for any puzzle that has no solution}';

    protected $description = 'Search every Holdfast puzzle for its solutions';

    public function handle(CardRegistry $registry): int
    {
        $ok = true;
        $record = [];
        foreach (PuzzleBook::default()->all() as $puzzle) {
            if ($this->option('only') && $puzzle->id() !== $this->option('only')) {
                continue;
            }
            $m = $puzzle->build($registry);
            $solver = new Solver($puzzle, (int) $this->option('depth'));
            $found = $solver->solve(clone $m);
            $given = $this->playsThrough($puzzle, clone $m, $puzzle->def['solution'] ?? []);
            $bot = $this->botSolves($puzzle, clone $m);
            $short = $found === [] ? '-' : count($found[0]);
            $ideas = $solver->ideas();
            $this->line(sprintf('%-22s shortest %s  ways %s%-3d ideas %-2d given %s  bot %s  (%d nodes)', $puzzle->id(), $short, count($found) >= 50 ? '>=' : '  ', count($found), count($ideas), $given ? 'ok' : 'FAILS', $bot ? 'SOLVES' : 'no', $solver->nodes));
            foreach (array_slice($ideas, 0, (int) $this->option('show')) as $idea) {
                $this->line('    '.$idea);
            }
            if ($this->option('verbose') && $found !== []) {
                $this->line('    e.g. '.implode(' > ', array_map(fn (array $a) => $a['type'].' '.($a['card'] ?? $a['to'] ?? '').(isset($a['target_player']) ? ' @p'.$a['target_player'] : '').(isset($a['target_hex']) ? ' @'.$a['target_hex'] : ''), $found[0])));
            }
            if ($this->option('record') && ($puzzle->def['solution'] ?? []) === [] && $found !== []) {
                $record[$puzzle->id()] = $found[0];
                $given = true;
            }
            $ok = $ok && $given && $found !== [];
        }
        if ($record !== []) {
            $path = resource_path('game/puzzles.json');
            $all = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            foreach ($all as $i => $def) {
                if (isset($record[$def['id']])) {
                    $all[$i]['solution'] = $record[$def['id']];
                }
            }
            file_put_contents($path, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            $this->info('Recorded: '.implode(', ', array_keys($record)));
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /** @param  list<array<string, mixed>>  $actions */
    private function playsThrough(Puzzle $puzzle, GameMatch $m, array $actions): bool
    {
        try {
            foreach ($actions as $a) {
                $m->act(Puzzle::YOU, Puzzle::resolve($m, $a));
                Puzzle::settle($m);
            }
        } catch (RuleViolation $e) {
            $this->warn("  {$puzzle->id()}: {$e->getMessage()}");

            return false;
        }

        return $puzzle->status($m) === 'solved';
    }

    private function botSolves(Puzzle $puzzle, GameMatch $m): bool
    {
        $bot = new Bot(Puzzle::rng(), $puzzle->def['goal']['kind'] === 'defeat' ? 'rush' : 'expand', 'normal');
        for ($i = 0; $i < 20 && $puzzle->status($m) === 'playing'; $i++) {
            if (! $bot->step($m)) {
                break;
            }
            Puzzle::settle($m);
        }

        return $puzzle->status($m) === 'solved';
    }
}
