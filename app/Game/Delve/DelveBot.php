<?php

namespace App\Game\Delve;

use App\Game\Hex\Hex;

/**
 * A player for tests and balance runs: picks the nearest monster, casts what is ready, walks on when the room is clear, waits for the party
 * on the stairs, and spends skill points down its tree in order. It reads only what a client reads (the snapshot, the layout, its tree).
 */
final class DelveBot
{
    public function __construct(private Delve $dungeon, private DelveRules $rules) {}

    public function act(int $seat): void
    {
        $snap = $this->dungeon->snapshot();
        $me = $snap['players'][$seat] ?? null;
        if ($me === null || $me['down']) {
            return;
        }
        if ($me['points'] > 0) {
            $this->spend($seat, $me);
        }
        $here = Hex::fromKey($me['hex']);
        $nearest = null;
        $nearestD = PHP_INT_MAX;
        foreach ($snap['monsters'] as $id => $m) {
            $d = $here->distanceTo(Hex::fromKey($m['hex']));
            if ($d < $nearestD) {
                [$nearest, $nearestD] = [(int) $id, $d];
            }
        }
        if ($nearest !== null) {
            if ($me['focus'] !== $nearest) {
                $this->dungeon->intent($seat, ['t' => 'attack', 'target' => $nearest]);
            }
            $ranged = $this->rules->champion($me['champion'])['range'] > 1;
            foreach ($me['slots'] as $i => $slot) {
                $pulls = array_filter($this->rules->ability($slot['id'])['effects'], fn (array $e) => $e['type'] === 'pull');
                if ($slot['ready_at'] <= $snap['tick'] && $nearestD <= 4 && ! ($ranged && $pulls !== [])) {
                    $this->dungeon->intent($seat, ['t' => 'cast', 'slot' => $i + 1, 'at' => $snap['monsters'][$nearest]['hex']]);
                }
            }

            return;
        }
        $layout = $this->dungeon->layout();
        $to = $snap['stairs'] ? $layout['stairs_at'] : null;
        if ($to === null) {
            foreach ($layout['rooms'] as $center) {
                if (Hex::fromKey($center)->q > $here->q) {
                    $to = $center;
                    break;
                }
            }
        }
        if ($to !== null && $here->key() !== $to && $me['focus'] === null) {
            $this->dungeon->intent($seat, ['t' => 'move', 'to' => $to]);
        }
    }

    /**
     * Spend a point on the best node it can learn now: Health and damage first, then upgrades and actives (an active that drags enemies in
     * is worth little to a Champion that fights from range).
     *
     * @param  array<string, mixed>  $me
     */
    private function spend(int $seat, array $me): void
    {
        $champion = $me['champion'];
        $ranged = $this->rules->champion($champion)['range'] > 1;
        $spent = [];
        foreach ($this->rules->tree($champion) as $branch) {
            foreach ($branch['nodes'] as $n) {
                if (in_array($n['id'], $me['learned'], true)) {
                    $spent[$branch['id']] = ($spent[$branch['id']] ?? 0) + 1;
                }
            }
        }
        $owned = array_column($me['slots'], 'id');
        $best = null;
        foreach ($this->rules->tree($champion) as $branch) {
            foreach ($branch['nodes'] as $n) {
                if (in_array($n['id'], $me['learned'], true) || ($spent[$branch['id']] ?? 0) < $n['tier'] - 1) {
                    continue;
                }
                if ($n['type'] === 'active' && count($me['slots']) >= (int) $this->rules->d['max_actives']) {
                    continue;
                }
                if ($n['type'] === 'upgrade' && ! in_array($n['ability'], $owned, true)) {
                    continue;
                }
                $score = $this->score($n, $ranged);
                if ($best === null || $score > $best[0]) {
                    $best = [$score, $n['id']];
                }
            }
        }
        if ($best !== null) {
            $this->dungeon->intent($seat, ['t' => 'learn', 'node' => $best[1]]);
        }
    }

    /** @param array<string, mixed> $n */
    private function score(array $n, bool $ranged): float
    {
        if ($n['type'] === 'passive') {
            $m = $n['mods'];

            return ($m['hp_pct'] ?? 0) * 1.2 + ($m['damage_pct'] ?? 0) * 1.1 + ($m['regen'] ?? 0) * 6 + ($m['thorns'] ?? 0) * 3 + ($m['execute'] ?? 0) * 0.12
                + ($m['range'] ?? 0) * 12 - ($m['step_ticks'] ?? 0) * 6 - ($m['attack_ticks'] ?? 0) * 4 + ($m['kill_refund'] ?? 0) * 0.2 - ($m['cooldown_pct'] ?? 0) * 0.8;
        }
        if ($n['type'] === 'upgrade') {
            return 22;
        }
        $effects = $this->rules->ability($n['ability'])['effects'];
        $pulls = array_filter($effects, fn (array $e) => $e['type'] === 'pull');

        return $pulls !== [] && $ranged ? 4 : 26;
    }
}
