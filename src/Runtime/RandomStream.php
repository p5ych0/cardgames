<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use InvalidArgumentException;
use P5ych0\CardGames\Support\Validate;
use RuntimeException;
use SensitiveParameter;

/** A private keyed stream; do not expose its checkpoint as public replay data. */
final class RandomStream
{
    private const string ALGORITHM = 'hmac-sha256-counter-v1';

    private function __construct(#[SensitiveParameter] private readonly string $key, private int $counter)
    {
        if (PHP_INT_SIZE < 8) {
            throw new RuntimeException('The random stream requires 64-bit PHP.');
        }
    }

    public static function secure(): self
    {
        return new self(random_bytes(32), 0);
    }

    public static function seeded(#[SensitiveParameter] string $seed): self
    {
        return new self(hash('sha256', $seed, true), 0);
    }

    public function integer(int $minimum, int $maximum): int
    {
        if ($minimum < -2147483648 || $maximum > 2147483647 || $minimum > $maximum) {
            throw new InvalidArgumentException('Random integer bounds must be ordered signed 32-bit values.');
        }
        $span = $maximum - $minimum + 1;
        $limit = intdiv(4294967296, $span) * $span;
        do {
            if ($this->counter === PHP_INT_MAX) {
                throw new RuntimeException('Random stream exhausted.');
            }
            $block = hash_hmac('sha256', 'cardgames-v1:' . $this->counter++, $this->key, true);
            $value = unpack('N', substr($block, 0, 4))[1];
        } while ($value >= $limit);

        return $minimum + $value % $span;
    }

    public function shuffle(array $values): array
    {
        $values = array_values($values);
        for ($index = count($values) - 1; $index > 0; --$index) {
            $other = $this->integer(0, $index);
            [$values[$index], $values[$other]] = [$values[$other], $values[$index]];
        }

        return $values;
    }

    public function snapshot(): array
    {
        return ['algorithm' => self::ALGORITHM, 'key' => bin2hex($this->key), 'counter' => $this->counter];
    }

    public static function restore(array $state): self
    {
        Validate::keys($state, ['algorithm', 'key', 'counter']);
        if ($state['algorithm'] !== self::ALGORITHM || !is_string($state['key'])
            || preg_match('/\A[0-9a-f]{64}\z/', $state['key']) !== 1
            || !is_int($state['counter']) || $state['counter'] < 0
        ) {
            throw new InvalidArgumentException('Invalid random-stream checkpoint.');
        }

        return new self(hex2bin($state['key']), $state['counter']);
    }
}
