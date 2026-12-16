<?php

namespace App\Services\Gauntlet;

use App\Game\Gauntlet\Run\Items;
use App\Game\Gauntlet\Run\Lobby;
use App\Game\Gauntlet\Run\Modifiers;
use App\Game\Gauntlet\Run\Picks;
use App\Game\Gauntlet\Run\Relics;
use App\Game\Gauntlet\Run\Rules;

/** What the Gauntlet rules page shows: the engine's own numbers, never a copy of them. */
final class RulesSheet
{
    public function __construct(private readonly Picks $picks) {}

    /** @return array<string, mixed> */
    public function numbers(): array
    {
        return [
            'startHp' => Rules::START_HP, 'startGold' => Rules::START_GOLD, 'startLevel' => Rules::START_LEVEL, 'maxLevel' => Rules::MAX_LEVEL,
            'rounds' => Rules::MAX_ROUNDS, 'bossEvery' => Rules::BOSS_EVERY, 'eventFrom' => Rules::EVENT_FROM, 'eventEvery' => Rules::EVENT_EVERY,
            'relicChoices' => Rules::RELIC_CHOICES, 'skipGold' => Rules::RELIC_SKIP_GOLD,
            'shopSize' => Rules::SHOP_SIZE, 'bench' => Rules::BENCH_SIZE, 'rerollCost' => Rules::REROLL_COST, 'xpCost' => Rules::XP_COST, 'xpBought' => Rules::XP_BOUGHT,
            'income' => Rules::BASE_INCOME, 'interestPer' => Rules::INTEREST_PER, 'maxInterest' => Rules::MAX_INTEREST,
            'odds' => Rules::SHOP_ODDS, 'upgrades' => Rules::COMMANDER_UPGRADES,
            'players' => Lobby::RIVALS + 1, 'difficulties' => Rules::DIFFICULTIES, 'augmentRounds' => Rules::AUGMENT_ROUNDS,
            'bossDrops' => Rules::BOSS_DROPS, 'knockoutDrops' => Rules::KNOCKOUT_DROPS, 'stashSize' => Rules::STASH_SIZE, 'itemSell' => Rules::ITEM_SELL,
        ];
    }

    /** The pickable things and what they do. @return array<string, mixed> */
    public function lists(): array
    {
        $named = fn (array $e) => ['name' => $e['name'], 'text' => $e['text']];
        $flavoured = fn (array $e) => ['name' => $e['name'], 'text' => $e['text'], 'flavor' => $e['flavor'] ?? null];
        $augments = array_filter(Relics::default()->relics(), fn (array $r) => $r['augment'] ?? false);
        $items = Items::default()->all();

        return [
            'coaches' => array_map($named, $this->picks->all('coaches')),
            'sponsors' => array_map($named, $this->picks->all('sponsors')),
            'modifiers' => array_map($flavoured, Modifiers::default()->all()),
            'augments' => array_values(array_map($named, $augments)),
            'items' => array_map(fn (string $slot) => [
                'slot' => $slot,
                'list' => array_values(array_map($flavoured, array_filter($items, fn (array $i) => $i['slot'] === $slot))),
            ], Items::SLOTS),
        ];
    }
}
