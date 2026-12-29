<?php

declare(strict_types=1);

use Aksoyih\Maybe\Maybe;

if (!function_exists('maybe')) {
    /** @param string|array<mixed> $about the text or data to judge */
    function maybe(string|array $about): Maybe
    {
        return new Maybe($about);
    }
}
