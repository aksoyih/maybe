# Maybe

An `if` for conditions you cannot write in code.

```php
if (maybe($email)->is('an angry customer')->above(0.8)) {
    $ticket->escalate();
}
```

```bash
composer require aksoyih/maybe
```

Maybe sends the text and the condition to a decision model, which answers with a probability instead of a chat reply. Your code decides where to draw the line. It needs PHP 8.4, the curl extension and an [OpenRouter](https://openrouter.ai) key in `OPENROUTER_API_KEY`. It has no other dependencies.

## What you can ask

```php
// One condition. A full question is sent as it is, anything else becomes "Is this ...?"
maybe($text)->is('spam')->value;                                  // 0.996
maybe($text)->is('Does it contain a phone number?')->below(0.1);  // true

// Several conditions in one request
$answers = maybe($text)->each(['angry' => 'an angry customer', 'refund' => 'a request for a refund']);
$answers['refund']->above(0.8);

// One of several options, with a fallback when the model is not sure enough
maybe($text)->which('Which team should handle this?', [
    'returns' => 'Returns, exchanges and refunds',
    'billing' => 'Payments and invoices',
])->above(0.6, otherwise: 'a person');

// A place on a scale
maybe($text)->rate('How urgent is it?', ['Can wait', 'This week', 'Today'])->level;  // "Today"
```

An array works in place of the text: `maybe(['title' => $title, 'body' => $body])`.

## When it cannot answer

- `MaybeException`: the model could not be asked. `getCode()` is the HTTP status (429 is the rate limit), or 0 without a usable reply. Decide what your code does then; Maybe never guesses.
- `InvalidArgumentException`: the text or the condition is empty. The model answers "nothing" with a confident-looking number, so Maybe does not ask.

## In your tests

```php
Maybe::fake(['an angry customer' => 0.95]);  // no requests; a condition that is not listed throws
Maybe::using(null);                          // back to the real client
```

## Settings

```php
Maybe::using(new Client($key, model: 'perplexity/pplx-decider-v1.3:free', timeout: 10));
```

`MAYBE_MODEL` in the environment does the same for the model. Free models on OpenRouter allow 50 requests a day, or 1,000 once the account has bought 10 credits.

## Other models

`ChatClient` asks a chat model through any OpenAI-compatible API that returns `logprobs`. With a local model, the text never leaves your server:

```php
use Aksoyih\Maybe\ChatClient;

// Ollama on your own machine
Maybe::using(new ChatClient('http://localhost:11434/v1', 'qwen3:4b-instruct'));

// A hosted model
Maybe::using(new ChatClient('https://openrouter.ai/api/v1', 'deepseek/deepseek-v4.1-flash-1214', $key, options: [
    'reasoning' => ['enabled' => false],
    'provider' => ['require_parameters' => true],
]));
```

The probability is how likely the model was to start its answer with Yes instead of No. That is measured, not a number the model writes down, but keep in mind:

- **Choose your threshold again after switching models.** "Do you offer refunds?" as a refund request got 0.30 from the default model, 0.04 from DeepSeek V4.1 Flash and 0.99 from the local Qwen3 4B.
- **Small models make more mistakes.** Of the 28 examples below, DeepSeek got 28 right and the local Qwen3 4B 25; it took questions about refunds for refund requests.
- Reasoning has to be off, and some models always reason (`qwen3:4b` in Ollama does, `qwen3:4b-instruct` does not). How to do that differs per API, which is what `options` is for: its fields are added to the request, and `null` removes one.
- It answers `is()` and `each()`, with one request per condition. `which()` and `rate()` throw a `BadMethodCallException`.
- Without usable `logprobs` it throws a `MaybeException`.

For anything else, implement the `Model` interface and pass it to `Maybe::using()`.

## How good is it?

On 29 December 2026 the default model got 28 of 28 clear examples right (English and Turkish, sarcasm included), taking about 0.2 seconds each. That is a small set written by hand, not a benchmark. Two things it showed:

- "Do you offer refunds?" scored 0.30 as a refund request. Pick thresholds by trying your own texts.
- A text that told the model what to answer moved one result from close to 0 up to 0.20. Do not let Maybe alone guard anything that matters.

With the default model the text leaves your server: it goes to OpenRouter and the company that runs the model.

## Playground

Try conditions and drag the threshold at [maybe.halukaksoy.dev](https://maybe.halukaksoy.dev). The page is in `playground/`; to run your own:

```bash
echo "OPENROUTER_API_KEY=..." > .env
docker compose up -d --build   # http://localhost:8185
```

It allows 15 questions a minute per visitor and 900 a day in total, and keeps answers in memory for a day. It trusts the `CF-Connecting-IP` header, so run it behind Cloudflare.

## Development

```bash
composer install
vendor/bin/phpunit && vendor/bin/phpstan analyse && vendor/bin/pint --test
```

## License

MIT. The playground's fonts, Newsreader and Hanken Grotesk, are under the SIL Open Font License; its text is next to them in `playground/public/fonts/`.
