<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

/** Whatever answers the questions. Implement it to use another service. */
interface Model
{
    /**
     * @param string|array<mixed> $state what is being judged
     * @param array<string, array<string, mixed>> $questions each has a type (noul, choice or score) and instructions
     * @return array<string, array<string, mixed>> one answer per question, with the value under the name of its type
     *
     * @throws MaybeException when there is no usable answer
     */
    public function ask(string|array $state, array $questions): array;
}
