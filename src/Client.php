<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

use Closure;
use SensitiveParameter;

/** Talks to the OpenRouter Decisions API */
final readonly class Client
{
    public const string MODEL = 'perplexity/pplx-decider-v1.3:free';
    private const string URL = 'https://openrouter.ai/api/v1/decisions';

    /** @param (Closure(string): array{int, string})|null $send takes the JSON body, returns the status and the reply */
    public function __construct(
        #[SensitiveParameter] private string $key,
        private string $model = self::MODEL,
        private int $timeout = 10,
        private ?Closure $send = null,
    ) {
    }

    public static function fromEnvironment(): self
    {
        $key = getenv('OPENROUTER_API_KEY') ?: throw new MaybeException('Set OPENROUTER_API_KEY, or pass a Client to Maybe::using().');

        return new self($key, getenv('MAYBE_MODEL') ?: self::MODEL);
    }

    /**
     * @param string|array<mixed> $state
     * @param array<string, array<string, mixed>> $questions
     * @return array<string, array<string, mixed>> one answer per question
     */
    public function ask(string|array $state, array $questions): array
    {
        $body = json_encode(['model' => $this->model, 'state' => $state, 'questions' => $questions], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        [$status, $reply] = $this->send !== null ? ($this->send)($body) : $this->post($body);
        $data = json_decode($reply, true);
        $data = is_array($data) ? $data : [];

        if ($status !== 200) {
            $message = is_array($data['error'] ?? null) ? ($data['error']['message'] ?? null) : null;

            throw new MaybeException(is_string($message) ? $message : "The model answered with status $status.", $status);
        }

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

    /** @return array{int, string} */
    private function post(string $body): array
    {
        $curl = curl_init(self::URL);
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', "Authorization: Bearer $this->key"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);
        $reply = curl_exec($curl);
        if (!is_string($reply)) {
            throw new MaybeException('OpenRouter could not be reached: ' . curl_error($curl));
        }

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $reply];
    }
}
