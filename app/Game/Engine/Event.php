<?php

namespace App\Game\Engine;

/** Something that happened, in a form that can be logged, broadcast and replayed. */
final readonly class Event
{
    /**
     * @param  array<string, mixed>  $data
     * @param  ?int  $only  When set, only this player may be told (a hand, a trap): the broadcaster must not send it to anyone else.
     */
    public function __construct(public string $type, public array $data = [], public ?int $only = null) {}

    public function isPublic(): bool
    {
        return $this->only === null;
    }

    /** @return array{type: string, data: array<string, mixed>, only: ?int} */
    public function toArray(): array
    {
        return ['type' => $this->type, 'data' => $this->data, 'only' => $this->only];
    }
}
