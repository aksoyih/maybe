<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

final readonly class Choice
{
    /** @param array<string, float> $probabilities one per option */
    public function __construct(public string $key, public array $probabilities)
    {
    }

    /** The picked option, or the fallback when it is not likely enough */
    public function above(float $threshold, ?string $otherwise = null): ?string
    {
        return ($this->probabilities[$this->key] ?? 0.0) > $threshold ? $this->key : $otherwise;
    }
}
