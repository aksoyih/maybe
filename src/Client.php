<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

use Closure;
use SensitiveParameter;

/** Talks to the OpenRouter Decisions API */
final readonly class Client implements Model
{
    public const string MODEL = 'perplexity/pplx-decider-v1.3:free';
    private const string URL = 'https://openrouter.ai/api/v1/decisions';

    /**
     * @param (Closure(string): array{int, string})|null $send takes the JSON body, returns the status and the reply
     * @param int $retries how often to ask again when the model is busy (429), after 1, 2, 4... seconds
     */
    public function __construct(
        #[SensitiveParameter] private string $key,
        private string $model = self::MODEL,
        private int $timeout = 10,
        private ?Closure $send = null,
        private int $retries = 3,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $key = getenv('OPENROUTER_API_KEY') ?: throw new MaybeException('Set OPENROUTER_API_KEY, or pass a Client to Maybe::using().');

        return new self($key, getenv('MAYBE_MODEL') ?: self::MODEL);
    }

    public function ask(string|array $state, array $questions): array
    {
        $data = Http::post(self::URL, $this->key, ['model' => $this->model, 'state' => $state, 'questions' => $questions], $this->timeout, $this->send, $this->retries);

        $answers = [];
        foreach (array_keys($questions) as $name) {
            $answer = is_array($data['answers'] ?? null) ? ($data['answers'][$name] ?? null) : null;
            if (!is_array($answer)) {
                throw new MaybeException("The reply has no answer for \"$name\".");
            }
            /** @var array<string, mixed> $answer */
            $answers[$name] = $answer;
        }

        return $answers;
    }
}
