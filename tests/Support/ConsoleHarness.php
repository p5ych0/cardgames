<?php

declare(strict_types=1);

namespace P5ych0\CardGames\Tests\Support;

use P5ych0\CardGames\Console\ConsoleApplication;

final class ConsoleHarness
{
    public string $output = '';
    public string $error = '';

    public function __construct(private readonly ConsoleApplication $application)
    {
    }

    public function run(array $arguments, array $input = []): int
    {
        $this->output = $this->error = '';

        return $this->application->run(
            $arguments,
            static function () use (&$input): ?string {
                return array_shift($input);
            },
            function (string $text): void {
                $this->output .= $text;
            },
            function (string $text): void {
                $this->error .= $text;
            },
        );
    }
}
