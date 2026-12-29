<?php

declare(strict_types=1);

namespace Aksoyih\Maybe\Tests;

use Aksoyih\Maybe\ChatClient;
use Aksoyih\Maybe\Client;
use Aksoyih\Maybe\Maybe;
use Aksoyih\Maybe\MaybeException;
use BadMethodCallException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MaybeTest extends TestCase
{
    /** @var array<mixed> */
    private array $sent = [];

    protected function tearDown(): void
    {
        Maybe::using(null);
    }

    /** @param array<mixed>|string $reply */
    private function reply(array|string $reply, int $status = 200): void
    {
        Maybe::using(new Client('key', send: function (string $body) use ($reply, $status): array {
            $this->sent = json_decode($body, true);

            return [$status, is_string($reply) ? $reply : json_encode($reply)];
        }, retries: 0));
    }

    public function test_it_asks_a_condition_as_a_question(): void
    {
        $this->reply(['answers' => ['answer' => ['type' => 'noul', 'noul' => 0.97]]]);
        $angry = maybe('Great, another delay.')->is('an angry customer');

        self::assertSame(0.97, $angry->value);
        self::assertTrue($angry->above(0.8));
        self::assertFalse($angry->above(0.97));
        self::assertFalse($angry->below(0.5));
        self::assertSame([
            'model' => Client::MODEL,
            'state' => 'Great, another delay.',
            'questions' => ['answer' => ['type' => 'noul', 'instructions' => 'Is this an angry customer?']],
        ], $this->sent);
    }

    public function test_each_asks_everything_in_one_request(): void
    {
        $this->reply(['answers' => ['phone' => ['noul' => 1], 'spam' => ['noul' => 0.01]]]);
        $answers = maybe(['body' => 'Call me'])->each(['spam' => 'spam', 'phone' => 'Does it contain a phone number?']);

        self::assertSame(['spam' => 0.01, 'phone' => 1.0], array_map(fn ($p) => $p->value, $answers));
        self::assertSame('Does it contain a phone number?', $this->sent['questions']['phone']['instructions']);
        self::assertSame(['body' => 'Call me'], $this->sent['state']);
    }

    public function test_which_picks_an_option_or_the_fallback(): void
    {
        $this->reply(['answers' => ['answer' => ['choice' => 'returns', 'probabilities' => ['returns' => 0.6, 'billing' => 0.4]]]]);
        $team = maybe('It broke')->which('Which team?', ['returns', 'billing']);

        self::assertSame('returns', $team->key);
        self::assertSame('returns', $team->above(0.5));
        self::assertSame('a person', $team->above(0.8, otherwise: 'a person'));
        self::assertSame(['returns' => 'returns', 'billing' => 'billing'], $this->sent['questions']['answer']['criteria']);
    }

    public function test_rate_names_the_closest_level(): void
    {
        $this->reply(['answers' => ['answer' => ['score' => 1.89]]]);
        $urgency = maybe('Now!')->rate('How urgent?', ['Can wait', 'This week', 'Today']);

        self::assertSame(1.89, $urgency->value);
        self::assertSame('Today', $urgency->level);
    }

    public function test_nothing_is_never_sent(): void
    {
        foreach ([fn () => maybe("  \n"), fn () => maybe([]), fn () => maybe('text')->is(' ')] as $empty) {
            try {
                $empty();
                self::fail('Empty input was accepted');
            } catch (InvalidArgumentException) {
                self::assertSame([], $this->sent);
            }
        }
    }

    /** @param array<mixed>|string $reply */
    #[DataProvider('failures')]
    public function test_failures_throw(array|string $reply, int $status, string $message, int $code): void
    {
        $this->reply($reply, $status);
        $this->expectExceptionObject(new MaybeException($message, $code));
        maybe('text')->is('spam');
    }

    /** @return array<string, array{array<mixed>|string, int, string, int}> */
    public static function failures(): array
    {
        return [
            'limit' => [['error' => ['message' => 'Rate limit exceeded', 'code' => 429]], 429, 'Rate limit exceeded', 429],
            'provider' => [['error' => ['message' => 'Provider returned error', 'metadata' => ['raw' => 'Logprobs are not enabled']]], 400, 'Provider returned error: Logprobs are not enabled', 400],
            'not json' => ['<html>', 502, 'The model answered with status 502.', 502],
            'no answer' => [['answers' => []], 200, 'The reply has no answer for "answer".', 0],
            'no number' => [['answers' => ['answer' => ['noul' => 'yes']]], 200, 'The reply has no usable number.', 0],
        ];
    }

    public function test_a_busy_model_is_asked_again(): void
    {
        $calls = 0;
        $busyOnce = static function () use (&$calls): array {
            return ++$calls === 1 ? [429, '{"error":{"message":"busy"}}'] : [200, '{"answers":{"answer":{"noul":0.9}}}'];
        };

        Maybe::using(new Client('key', send: $busyOnce));
        $this->assertSame(0.9, maybe('text')->is('spam')->value);
        $this->assertSame(2, $calls);
    }

    public function test_other_failures_are_not_asked_again(): void
    {
        $calls = 0;
        Maybe::using(new Client('key', send: static function () use (&$calls): array {
            $calls++;

            return [500, '{}'];
        }));

        try {
            maybe('text')->is('spam');
            $this->fail('It should have thrown.');
        } catch (MaybeException $e) {
            $this->assertSame([500, 1], [$e->getCode(), $calls]);
        }
    }

    public function test_fake_answers_without_a_request(): void
    {
        Maybe::fake(['spam' => 0.9, 'Which team?' => 'billing', 'How urgent?' => 1]);

        self::assertTrue(maybe('text')->is('spam')->above(0.8));
        self::assertSame('billing', maybe('text')->which('Which team?', ['returns', 'billing'])->above(0.9));
        self::assertSame('Today', maybe('text')->rate('How urgent?', ['Later', 'Today'])->level);

        $this->expectExceptionMessage('No fake answer for "Is this a joke?".');
        maybe('text')->is('a joke');
    }

    /**
     * @param array<string, float> $tokens token => probability
     * @param array<string, mixed> $options
     */
    private function chat(array $tokens, array $options = []): void
    {
        $top = array_map(fn ($token, $p) => ['token' => $token, 'logprob' => log($p)], array_keys($tokens), $tokens);
        Maybe::using(new ChatClient('http://localhost/v1/', 'local', options: $options, send: function (string $body) use ($top): array {
            $this->sent[] = json_decode($body, true);

            return [200, json_encode(['choices' => [['logprobs' => $top === [] ? null : ['content' => [['top_logprobs' => $top]]]]]])];
        }));
    }

    public function test_a_chat_model_answers_with_the_chance_of_yes(): void
    {
        $this->chat(['Yes' => 0.5, ' yes' => 0.1, 'No' => 0.2, 'Maybe' => 0.2], ['reasoning_effort' => 'none', 'max_tokens' => null]);
        $answers = maybe('Now!')->each(['angry' => 'an angry customer', 'spam' => 'spam']);

        self::assertEqualsWithDelta(0.75, $answers['angry']->value, 1e-9);
        self::assertCount(2, $this->sent);
        self::assertStringContainsString("Now!\n</text>\n\nIs this an angry customer?", $this->sent[0]['messages'][1]['content']);
        self::assertSame('none', $this->sent[0]['reasoning_effort']);
        self::assertArrayNotHasKey('max_tokens', $this->sent[0]);
    }

    public function test_a_chat_model_without_a_usable_number_throws(): void
    {
        foreach (['returned no logprobs' => [], 'did not answer with Yes or No' => ['<think>' => 0.9, 'Yes' => 0.1]] as $message => $tokens) {
            $this->chat($tokens);
            try {
                maybe('text')->is('spam');
                self::fail('A number was made up');
            } catch (MaybeException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_a_chat_model_cannot_pick_or_rate(): void
    {
        $this->chat(['Yes' => 1.0]);
        $this->expectException(BadMethodCallException::class);
        maybe('text')->which('Which team?', ['returns', 'billing']);
    }
}
