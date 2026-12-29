<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

final readonly class Score
{
    /**
     * @param float $value the expected level: 0 is the first one, and it can lie between two
     * @param string $level the level closest to it
     */
    public function __construct(public float $value, public string $level)
    {
    }
}
