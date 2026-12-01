<?php
namespace MyAAC\Admin;

interface CharacterActionQueueGateway
{
    /** @param array<int, int|string|null> $parameters Procedure parameters in contract order. */
    public function enqueue(array $parameters): void;

    /** @return array<string, mixed>|null */
    public function status(string $requestId, int $actorId): ?array;
}
