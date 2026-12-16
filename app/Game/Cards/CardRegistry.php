<?php

namespace App\Game\Cards;

use App\Game\Engine\ChampionStats;
use InvalidArgumentException;

/** Every card and component pack, loaded from JSON so cards can be tuned without touching code. */
final class CardRegistry
{
    public const CARDS_PER_COMPONENT = 20;

    /** @var array<string, CardDefinition> */
    private array $cards = [];

    /** @var array{champions: array<string, array<string, mixed>>, coaches: array<string, array<string, mixed>>, sponsors: array<string, array<string, mixed>>} */
    private array $components = ['champions' => [], 'coaches' => [], 'sponsors' => []];

    /**
     * @param  list<array<string, mixed>>  $cards
     * @param  array<string, list<array<string, mixed>>>  $components
     */
    public function __construct(array $cards, array $components)
    {
        foreach ($cards as $data) {
            $card = CardDefinition::fromArray($data);
            if (isset($this->cards[$card->id])) {
                throw new InvalidArgumentException("Duplicate card id {$card->id}.");
            }
            $this->cards[$card->id] = $card;
        }

        foreach (array_keys($this->components) as $kind) {
            foreach ($components[$kind] ?? [] as $pack) {
                $this->addComponent($kind, $pack);
            }
        }
    }

    public static function default(): self
    {
        $dir = dirname(__DIR__, 3).'/resources/game';

        return new self(
            json_decode(file_get_contents($dir.'/cards.json'), true, flags: JSON_THROW_ON_ERROR),
            json_decode(file_get_contents($dir.'/components.json'), true, flags: JSON_THROW_ON_ERROR),
        );
    }

    public function card(string $id): CardDefinition
    {
        return $this->cards[$id] ?? throw new InvalidArgumentException("Unknown card {$id}.");
    }

    /** @return array<string, CardDefinition> */
    public function cards(): array
    {
        return $this->cards;
    }

    /** @return list<string> pack ids of one kind: champions, coaches or sponsors */
    public function componentIds(string $kind): array
    {
        return array_keys($this->components[$kind]);
    }

    /** @return list<array{id: string, name: string, archetype: ?string}> */
    public function componentSummaries(string $kind): array
    {
        return array_values(array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name'] ?? $c['id'], 'archetype' => $c['archetype'] ?? null, 'stats' => $c['stats'] ?? null, 'blurb' => $c['blurb'] ?? null], $this->components[$kind]));
    }

    /** The display name of one pack (its id if it has none, or is unknown). */
    public function componentName(string $kind, string $id): string
    {
        return $this->components[$kind][$id]['name'] ?? $id;
    }

    /**
     * Everything the public reference pages show about each pack of one kind.
     *
     * @return list<array<string, mixed>>
     */
    public function componentDetails(string $kind): array
    {
        return array_values(array_map(function (array $c) {
            $c['name'] ??= $c['id'];
            $c['cards'] = array_map(fn (string $id, int $count) => ['id' => $id, 'count' => $count], array_keys($c['cards']), array_values($c['cards']));

            return $c;
        }, $this->components[$kind]));
    }

    public function championStats(string $championId): ChampionStats
    {
        $c = $this->component('champions', $championId);
        $s = $c['stats'];
        $sig = $c['signature'] ?? [];

        return new ChampionStats(
            $s['health'], $s['speed'], $s['range'],
            $sig['action'] ?? null, $sig['reaction'] ?? null,
            $sig['passive']['stats'] ?? [], $sig['passive']['perks'] ?? [], $sig['passive']['name'] ?? null, $sig['passive']['text'] ?? null,
            $c['veteran'] ?? null,
        );
    }

    /** Build an unshuffled 60-card deck from one Champion, Coach and Sponsor. */
    public function buildDeck(string $championId, string $coachId, string $sponsorId): Deck
    {
        $ids = [];
        foreach ([['champions', $championId], ['coaches', $coachId], ['sponsors', $sponsorId]] as [$kind, $id]) {
            foreach ($this->component($kind, $id)['cards'] as $cardId => $count) {
                array_push($ids, ...array_fill(0, $count, $cardId));
            }
        }

        return Deck::fromDefinitions($ids);
    }

    /** @return array<string, mixed> */
    private function component(string $kind, string $id): array
    {
        return $this->components[$kind][$id] ?? throw new InvalidArgumentException("Unknown {$kind} pack {$id}.");
    }

    /** @param  array<string, mixed>  $pack */
    private function addComponent(string $kind, array $pack): void
    {
        $id = $pack['id'] ?? throw new InvalidArgumentException("A {$kind} pack needs an id.");
        $total = 0;
        foreach ($pack['cards'] ?? [] as $cardId => $count) {
            $this->card($cardId); // throws if it does not exist
            $total += $count;
        }
        if ($total !== self::CARDS_PER_COMPONENT) {
            throw new InvalidArgumentException("Pack {$id} has {$total} cards; it must have ".self::CARDS_PER_COMPONENT.'.');
        }
        if ($kind === 'champions' && ! isset($pack['stats']['health'], $pack['stats']['speed'], $pack['stats']['range'])) {
            throw new InvalidArgumentException("Champion {$id} needs health, speed and range.");
        }
        foreach (['action' => CardType::Action, 'reaction' => CardType::Reaction] as $slot => $type) {
            $sigId = $pack['signature'][$slot] ?? null;
            if ($sigId !== null && $this->card($sigId)->type !== $type) {
                throw new InvalidArgumentException("Pack {$id}: signature {$slot} must be an {$type->value}.");
            }
        }
        foreach ($pack['signature']['passive']['perks'] ?? [] as $perk) {
            if (! in_array($perk, ['fortified', 'steady_aim', 'light_step', 'gravity_well', 'undertow', 'afterimage', 'roots', 'swarm', 'immovable', 'siege', 'flight'], true)) {
                throw new InvalidArgumentException("Pack {$id}: unknown passive perk {$perk}.");
            }
        }
        $this->components[$kind][$id] = $pack;
    }
}
