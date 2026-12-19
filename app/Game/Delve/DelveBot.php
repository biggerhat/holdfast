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
            foreach ($me['slots'] as $i => $slot) {
                if ($slot['ready_at'] <= $snap['tick'] && $nearestD <= 4) {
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

    /** @param array<string, mixed> $me */
    private function spend(int $seat, array $me): void
    {
        $champion = $me['champion'];
        $spent = [];
        foreach ($this->rules->tree($champion) as $branch) {
            foreach ($branch['nodes'] as $n) {
                if (in_array($n['id'], $me['learned'], true)) {
                    $spent[$branch['id']] = ($spent[$branch['id']] ?? 0) + 1;
                }
            }
        }
        // the first branch it has started, else the first branch: down it in order
        $branches = $this->rules->tree($champion);
        usort($branches, fn (array $a, array $b) => ($spent[$b['id']] ?? 0) <=> ($spent[$a['id']] ?? 0));
        foreach ($branches as $branch) {
            foreach ($branch['nodes'] as $n) {
                if (! in_array($n['id'], $me['learned'], true) && ($spent[$branch['id']] ?? 0) >= $n['tier'] - 1) {
                    $this->dungeon->intent($seat, ['t' => 'learn', 'node' => $n['id']]);

                    return;
                }
            }
        }
    }
}
