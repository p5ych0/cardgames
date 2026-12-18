<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Table;

use InvalidArgumentException;
use SensitiveParameter;

final readonly class TableInvitation
{
    public function __construct(public string $id, public string $playerId, private string $digest, public int $expiresAt)
    {
        Identifiers::require($id);
        Identifiers::require($playerId);
        if (preg_match('/\A[a-f0-9]{64}\z/', $digest) !== 1 || $expiresAt < 1) {
            throw new InvalidArgumentException('Invalid invitation digest or expiry.');
        }
    }

    public function permits(string $playerId, int $now): bool
    {
        return $this->playerId === $playerId && $now < $this->expiresAt;
    }

    public function accepts(string $playerId, int $now, #[SensitiveParameter] string $token): bool
    {
        return $this->permits($playerId, $now) && hash_equals($this->digest, hash('sha256', $token));
    }

    /** Private persistence only. */
    public function toArray(): array
    {
        return ['id' => $this->id, 'player_id' => $this->playerId, 'digest' => $this->digest, 'expires_at' => $this->expiresAt];
    }
}
