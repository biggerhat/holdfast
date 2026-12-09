<?php

namespace App\Game\Engine;

/** A Champion's combat profile. The guide's three archetypes are the placeholders until real Champions exist. */
final readonly class ChampionStats
{
    /**
     * @param  ?string  $signatureAction  card id of the always-available Action (once a turn)
     * @param  ?string  $signatureReaction  card id of the always-available Reaction (once per opponent turn)
     * @param  list<array{stat: string, amount: int}>  $passives  stat bonuses that are always on
     * @param  list<string>  $perks  named passive abilities the engine knows: fortified, steady_aim, light_step, gravity_well, undertow, afterimage, roots, swarm, immovable, siege, flight
     */
    public function __construct(
        public int $health,
        public int $speed,
        public int $range,
        public ?string $signatureAction = null,
        public ?string $signatureReaction = null,
        public array $passives = [],
        public array $perks = [],
        public ?string $passiveName = null,
        public ?string $passiveText = null,
        /** @var ?array{name: string, text: string, stats: list<array{stat: string, amount: int}>, heal: int} what the Champion gains on becoming a Veteran */
        public ?array $veteran = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'health' => $this->health, 'speed' => $this->speed, 'range' => $this->range,
            'signature_action' => $this->signatureAction, 'signature_reaction' => $this->signatureReaction,
            'passives' => $this->passives, 'perks' => $this->perks, 'passive_name' => $this->passiveName, 'passive_text' => $this->passiveText, 'veteran' => $this->veteran,
        ];
    }

    /** @param  array<string, mixed>  $d */
    public static function fromArray(array $d): self
    {
        return new self($d['health'], $d['speed'], $d['range'], $d['signature_action'] ?? null, $d['signature_reaction'] ?? null, $d['passives'] ?? [], $d['perks'] ?? [], $d['passive_name'] ?? null, $d['passive_text'] ?? null, $d['veteran'] ?? null);
    }

    public static function vanguard(): self
    {
        return new self(health: 14, speed: 2, range: 1);
    }

    public static function sharpshooter(): self
    {
        return new self(health: 9, speed: 3, range: 2);
    }

    public static function infiltrator(): self
    {
        return new self(health: 11, speed: 4, range: 2);
    }
}
