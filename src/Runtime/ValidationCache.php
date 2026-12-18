<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Runtime;

use Closure;
use P5ych0\CardGames\Support\ScalarData;

/** Session-owned memo of already validated scalar-array inputs; never serialized. */
final class ValidationCache
{
    private array $entries = [];

    public function remember(string $scope, array $input, Closure $validate): array
    {
        $fingerprint = hash('sha256', json_encode(ScalarData::copy($input), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
        if (($this->entries[$scope]['fingerprint'] ?? null) === $fingerprint) {
            return $this->entries[$scope]['result'];
        }
        $result = ScalarData::copy($validate());
        if (count($this->entries) >= 8 && !isset($this->entries[$scope])) {
            array_shift($this->entries);
        }
        $this->entries[$scope] = ['fingerprint' => $fingerprint, 'result' => $result];

        return $result;
    }

    public function copy(): self
    {
        $copy = new self();
        $copy->entries = $this->entries;

        return $copy;
    }

}
