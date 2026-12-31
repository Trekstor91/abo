<?php
declare(strict_types=1);

function same(mixed $expected, mixed $actual, string $what): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "FEHLGESCHLAGEN: $what\n  erwartet: " . var_export($expected, true) . "\n  erhalten: " . var_export($actual, true) . "\n");
        exit(1);
    }
}
