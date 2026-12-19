<?php

namespace App\Game\Live;

/** What the live server needs of a room, whatever game it plays (the arena spike, the dungeon): seats, intents, a fixed step, snapshots. */
interface LiveSim
{
    /** @param array<string, mixed> $opts what the token carried besides the name (a Champion, say) */
    public function join(string $sid, string $name, array $opts = []): ?int;

    public function disconnect(int $seat): void;

    public function leave(int $seat): void;

    public function isEmpty(): bool;

    /** @param array<string, mixed> $intent */
    public function intent(int $seat, array $intent): void;

    public function step(): void;

    public function tickNumber(): int;

    public function changed(): bool;

    /** @return array<string, mixed> */
    public function snapshot(): array;

    /** What does not change between steps, sent on joining. @return array<string, mixed> */
    public function layout(): array;

    /** Goes up whenever `layout()` changed (a new floor): the server sends the new one to the room. */
    public function layoutVersion(): int;

    /** @return array<string, mixed> what only this seat is told (their own tree, say), sent on joining */
    public function privateFor(int $seat): array;
}
