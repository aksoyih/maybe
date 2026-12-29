<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

final readonly class Probability
{
    public function __construct(public float $value)
    {
    }

    public function above(float $threshold): bool
    {
        return $this->value > $threshold;
    }

    public function below(float $threshold): bool
    {
        return $this->value < $threshold;
    }
}
