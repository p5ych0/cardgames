<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Storage;

use RuntimeException;

/** Retry outside the transaction, after another writer releases this session. */
final class CheckpointBusy extends RuntimeException
{
}
