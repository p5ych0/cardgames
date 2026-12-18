<?php

declare(strict_types=1);

use Ds\Seq;

$ds = phpversion('ds');
$mbstring = phpversion('mbstring');
$igbinary = phpversion('igbinary');

printf(
    "PHP %s | ds %s | mbstring %s | igbinary %s\n",
    PHP_VERSION,
    $ds === false ? 'missing' : $ds,
    $mbstring === false ? 'missing' : $mbstring,
    $igbinary === false ? 'optional, missing' : $igbinary,
);

if (
    PHP_VERSION_ID < 80500
    || PHP_INT_SIZE < 8
    || $ds === false
    || version_compare($ds, '2.0.0', '<')
    || version_compare($ds, '3.0.0', '>=')
    || !class_exists(Seq::class, false)
    || $mbstring === false
) {
    fwrite(STDERR, "Use PHP_IMAGE with 64-bit PHP 8.5+, ext-ds ^2.0 (Seq) and ext-mbstring.\n");
    exit(1);
}
