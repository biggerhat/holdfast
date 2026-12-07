<?php

namespace App\Game\Rules;

use App\Game\Board\Board;
use App\Game\Hex\Hex;

/**
 * Applies the defeat rule to the board and says what happens to the player.
 * The tile a Champion falls on changes hands first, and elimination under
 * RespawnOrEliminate is judged after that, so losing your last tile in the
 * same blow that kills you eliminates you.
 */
final class DefeatResolver
{
    public function __construct(private readonly RuleSet $rules) {}

    /**
     * @param  int  $victim  player id
     * @param  ?int  $killer  player id, or null for environmental / self damage
     * @param  bool  $killerTakesTile  the killer takes the tile the victim fell on (a fall with no killer leaves it neutral)
     */
    public function resolve(Board $board, int $victim, Hex $fellOn, ?int $killer, bool $killerTakesTile = true): DefeatOutcome
    {
        if ($killer !== null && $killer !== $victim && $killerTakesTile) {
            $board->claim($fellOn, $killer);
        } else {
            $board->neutralize($fellOn);
        }
        $tileOwner = $board->ownerOf($fellOn);

        $eliminated = match ($this->rules->defeat) {
            Defeat::Permanent => true,
            Defeat::Respawn => false,
            Defeat::RespawnOrEliminate => $board->countOwnedBy($victim) === 0,
        };

        return new DefeatOutcome(
            eliminated: $eliminated,
            respawnsNextTurn: ! $eliminated,
            fellOn: $fellOn,
            tileNowOwnedBy: $tileOwner,
            killerRewarded: $killer !== null && $killer !== $victim,
        );
    }

    /**
     * Where a defeated player may return: any tile they own. Under plain Respawn a
     * player with no tiles falls back to the supplied start hex.
     *
     * @param  list<Hex>  $occupied
     * @return list<Hex>
     */
    public function respawnOptions(Board $board, int $player, Hex $startHex, array $occupied = []): array
    {
        $taken = array_map(fn (Hex $h) => $h->key(), $occupied);
        $options = array_values(array_filter(
            $board->ownedBy($player),
            fn (Hex $h) => ! in_array($h->key(), $taken, true),
        ));

        if ($options === [] && $this->rules->defeat === Defeat::Respawn && ! in_array($startHex->key(), $taken, true)) {
            return [$startHex];
        }

        return $options;
    }
}
