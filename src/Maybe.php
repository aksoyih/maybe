<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

use InvalidArgumentException;

final class Maybe
{
    private static ?Client $client = null;

    /** @param string|array<mixed> $about */
    public function __construct(private readonly string|array $about)
    {
        // The model gives nothing at all a confident-looking number, so it is never asked
        if ($about === [] || (is_string($about) && trim($about) === '')) {
            throw new InvalidArgumentException('There is nothing to judge: the text is empty.');
        }
    }

    /** Sets the client for every call. Null goes back to the one from the environment. */
    public static function using(?Client $client): void
    {
        self::$client = $client;
    }

    /**
     * For tests: fixed answers, and no requests. A question without an answer throws.
     *
     * @param array<string, float|string> $answers condition or question => probability, picked option or score
     */
    public static function fake(array $answers): void
    {
        $known = [];
        foreach ($answers as $condition => $answer) {
            $known[self::question($condition)] = $answer;
        }

        self::using(new Client('fake', send: static function (string $body) use ($known): array {
            /** @var array{questions: array<string, array{type: string, instructions: string}>} $request */
            $request = json_decode($body, true);
            $answers = [];
            foreach ($request['questions'] as $name => ['type' => $type, 'instructions' => $question]) {
                $answer = $known[$question] ?? throw new MaybeException("No fake answer for \"$question\".");
                $answers[$name] = [$type => $answer] + ($type === 'choice' ? ['probabilities' => [(string) $answer => 1.0]] : []);
            }

            return [200, json_encode(['answers' => $answers], JSON_THROW_ON_ERROR)];
        }));
    }

    /** How likely the condition is true: "spam" is asked as "Is this spam?", a full question is asked as it is */
    public function is(string $condition): Probability
    {
        return $this->each(['answer' => $condition])['answer'];
    }

    /**
     * Several conditions in one request
     *
     * @template K of string
     * @param non-empty-array<K, string> $conditions
     * @return non-empty-array<K, Probability>
     */
    public function each(array $conditions): array
    {
        $answers = $this->ask(array_map(static fn (string $condition): array => [
            'type' => 'noul', // the API's name for a yes or no question
            'instructions' => self::question($condition),
        ], $conditions));

        $probabilities = [];
        foreach ($conditions as $name => $condition) {
            $probabilities[$name] = new Probability(self::number($answers[$name]['noul'] ?? null));
        }

        return $probabilities;
    }

    /**
     * Picks one option
     *
     * @param array<string> $options names, or name => description
     */
    public function which(string $question, array $options): Choice
    {
        $options = array_is_list($options) ? array_combine($options, $options) : $options;
        $answer = $this->ask(['answer' => ['type' => 'choice', 'instructions' => $question, 'criteria' => (object) $options]])['answer'];
        $key = $answer['choice'] ?? null;
        if (!is_string($key) || !isset($options[$key])) {
            throw new MaybeException('The model picked something that is not an option.');
        }

        $probabilities = [];
        foreach (is_array($answer['probabilities'] ?? null) ? $answer['probabilities'] : [] as $option => $probability) {
            $probabilities[(string) $option] = self::number($probability);
        }

        return new Choice($key, $probabilities);
    }

    /**
     * Places the text on a scale
     *
     * @param non-empty-list<string> $levels from lowest to highest
     */
    public function rate(string $question, array $levels): Score
    {
        $answer = $this->ask(['answer' => ['type' => 'score', 'instructions' => $question, 'criteria' => $levels]])['answer'];
        $score = self::number($answer['score'] ?? null);

        return new Score($score, $levels[(int) round($score)] ?? throw new MaybeException('The score is not on the scale.'));
    }

    private static function question(string $condition): string
    {
        $condition = trim($condition);

        return match (true) {
            $condition === '' => throw new InvalidArgumentException('The condition is empty.'),
            str_ends_with($condition, '?') => $condition,
            default => "Is this $condition?",
        };
    }

    private static function number(mixed $value): float
    {
        return is_int($value) || is_float($value) ? (float) $value : throw new MaybeException('The reply has no usable number.');
    }

    /**
     * @param array<string, array<string, mixed>> $questions
     * @return array<string, array<string, mixed>>
     */
    private function ask(array $questions): array
    {
        return (self::$client ??= Client::fromEnvironment())->ask($this->about, $questions);
    }
}
