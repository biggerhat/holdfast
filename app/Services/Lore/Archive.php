<?php

namespace App\Services\Lore;

use App\Game\Cards\CardRegistry;
use App\Models\Game;
use App\Models\GauntletResult;
use App\Models\Seat;
use App\Models\User;
use InvalidArgumentException;

/**
 * The Archive (resources/game/archive.json): story documents that unlock as a signed-in player plays, worked out from
 * what is already recorded (finished Holdfast matches and Gauntlet runs), so it needs no table of its own.
 *
 * An entry's `unlock` is one of: {matches: n}, {wins: n} (finished Holdfast matches, practice included),
 * {pick: {role: champion|coach|sponsor, id}} (in a finished Holdfast match or Gauntlet run, where the Commander is the
 * Champion), {runs: n}, {round: n} (reached in a Gauntlet run) or {run_won: true}. A locked entry's text never leaves
 * the server.
 */
final class Archive
{
    public const ROLES = ['champion', 'coach', 'sponsor'];

    /** @param  array{intro: string, sections: list<array{id: string, title: string, entries: list<array{id: string, title: string, text: string, unlock: array<string, mixed>}>}>}  $data */
    public function __construct(private readonly array $data, private readonly CardRegistry $registry) {}

    public static function default(): self
    {
        return new self(json_decode((string) file_get_contents(resource_path('game/archive.json')), true, flags: JSON_THROW_ON_ERROR), CardRegistry::default());
    }

    /** @return list<array{id: string, title: string, text: string, unlock: array<string, mixed>}> */
    public function entries(): array
    {
        return array_merge(...array_map(fn (array $s) => $s['entries'], $this->data['sections']));
    }

    /**
     * What a player has done that the Archive cares about.
     *
     * @return array{matches: int, wins: int, runs: int, round: int, run_won: bool, picks: array<string, list<string>>}
     */
    public static function progress(?User $user): array
    {
        $done = ['matches' => 0, 'wins' => 0, 'runs' => 0, 'round' => 0, 'run_won' => false, 'picks' => ['champion' => [], 'coach' => [], 'sponsor' => []]];
        if ($user === null) {
            return $done;
        }
        $seats = Seat::query()->where('user_id', $user->id)->whereHas('game', fn ($q) => $q->where('game_type', Game::TYPE_HOLDFAST)->where('status', Game::FINISHED))->with('game')->get();
        foreach ($seats as $s) {
            $done['matches']++;
            $done['wins'] += $s->game->seatWon($s->number) ? 1 : 0;
            $done['picks']['champion'][] = $s->champion;
            $done['picks']['coach'][] = $s->coach;
            $done['picks']['sponsor'][] = $s->sponsor;
        }
        foreach (GauntletResult::query()->where('user_id', $user->id)->get() as $r) {
            $done['runs']++;
            $done['round'] = max($done['round'], $r->rounds);
            $done['run_won'] = $done['run_won'] || $r->won;
            foreach (['champion' => 'commander', 'coach' => 'coach', 'sponsor' => 'sponsor'] as $role => $key) {
                if (isset($r->picks[$key])) {
                    $done['picks'][$role][] = $r->picks[$key];
                }
            }
        }
        $done['picks'] = array_map(fn (array $ids) => array_values(array_unique($ids)), $done['picks']);

        return $done;
    }

    /** @param  array{matches: int, wins: int, runs: int, round: int, run_won: bool, picks: array<string, list<string>>}  $done */
    public function unlocked(array $unlock, array $done): bool
    {
        return match (true) {
            isset($unlock['matches']) => $done['matches'] >= $unlock['matches'],
            isset($unlock['wins']) => $done['wins'] >= $unlock['wins'],
            isset($unlock['pick']) => in_array($unlock['pick']['id'], $done['picks'][$unlock['pick']['role']] ?? [], true),
            isset($unlock['runs']) => $done['runs'] >= $unlock['runs'],
            isset($unlock['round']) => $done['round'] >= $unlock['round'],
            isset($unlock['run_won']) => $done['run_won'],
            default => throw new InvalidArgumentException('Unknown Archive unlock: '.json_encode($unlock)),
        };
    }

    /** How to unlock an entry, in words (names, never ids). */
    public function hint(array $unlock): string
    {
        $plural = fn (int $n, string $one) => $n === 1 ? "a {$one}" : "{$n} {$one}es";

        return match (true) {
            isset($unlock['matches']) => 'Finish '.$plural($unlock['matches'], 'Holdfast match').'.',
            isset($unlock['wins']) => 'Win '.$plural($unlock['wins'], 'Holdfast match').'.',
            isset($unlock['pick']) => $this->pickHint($unlock['pick']['role'], $unlock['pick']['id']),
            isset($unlock['runs']) => $unlock['runs'] === 1 ? 'Finish a Gauntlet run.' : "Finish {$unlock['runs']} Gauntlet runs.",
            isset($unlock['round']) => "Reach round {$unlock['round']} in the Gauntlet.",
            isset($unlock['run_won']) => 'Win a Gauntlet run.',
            default => throw new InvalidArgumentException('Unknown Archive unlock: '.json_encode($unlock)),
        };
    }

    private function pickHint(string $role, string $id): string
    {
        $name = collect($this->registry->componentSummaries($role.($role === 'coach' ? 'es' : 's')))->firstWhere('id', $id)['name']
            ?? throw new InvalidArgumentException("The Archive names an unknown {$role}: {$id}.");

        return $role === 'champion'
            ? "Finish a Holdfast match or a Gauntlet run as the {$name}."
            : "Finish a Holdfast match or a Gauntlet run with {$name} as your ".ucfirst($role).'.';
    }

    /**
     * The page: every section and entry, the text only for what the player has unlocked.
     *
     * @return array{intro: string, signedIn: bool, unlocked: int, total: int, sections: list<array<string, mixed>>}
     */
    public function view(?User $user): array
    {
        $done = self::progress($user);
        $count = 0;
        $sections = array_map(function (array $s) use ($done, &$count) {
            return ['id' => $s['id'], 'title' => $s['title'], 'entries' => array_map(function (array $e) use ($done, &$count) {
                $open = $this->unlocked($e['unlock'], $done);
                $count += $open ? 1 : 0;

                return ['id' => $e['id'], 'title' => $e['title'], 'unlocked' => $open, 'text' => $open ? $e['text'] : null, 'hint' => $this->hint($e['unlock'])];
            }, $s['entries'])];
        }, $this->data['sections']);

        return ['intro' => $this->data['intro'], 'signedIn' => $user !== null, 'unlocked' => $count, 'total' => count($this->entries()), 'sections' => $sections];
    }
}
