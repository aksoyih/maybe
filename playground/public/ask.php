<?php

declare(strict_types=1);

// The playground's only endpoint: {mode, text, condition} in, {answer} out.
// It spends the site owner's request quota, so it answers its own page only, within limits, and remembers answers for a day.

use Aksoyih\Maybe\MaybeException;

require __DIR__ . '/../../vendor/autoload.php';

const PER_MINUTE = 15;
const PER_DAY = 900; // for all visitors together, below the 1,000 a day that OpenRouter allows on free models once an account has bought 10 credits (50 before that)

/** @param float|string|array<string, mixed> $value */
function answer(int $status, string $key, float|string|array $value): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    exit(json_encode([$key => $value], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

/** Counts a use and says whether it is still within the limit */
function within(string $name, int $limit, int $seconds): bool
{
    apcu_add($name, 0, $seconds);

    return apcu_inc($name) <= $limit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'same-origin') {
    answer(403, 'error', 'This address only answers the Maybe playground.');
}

$input = json_decode((string) file_get_contents('php://input', length: 20_000), true);
$text = is_array($input) && is_string($input['text'] ?? null) ? trim($input['text']) : '';
$condition = is_array($input) && is_string($input['condition'] ?? null) ? trim($input['condition']) : '';
$mode = is_array($input) ? $input['mode'] ?? 'is' : 'is';
if (!in_array($mode, ['is', 'each', 'which', 'rate'], true)) {
    answer(422, 'error', 'The playground does not know this kind of question.');
}
if ($mode !== 'is') {
    $condition = $mode; // the other tabs ask fixed questions
}
if ($text === '' || $condition === '') {
    answer(422, 'error', 'Write a text and a condition first.');
}
if (mb_strlen($text) > 2000 || mb_strlen($condition) > 200) {
    answer(422, 'error', 'That is too long. The limit is 2,000 characters of text and 200 for the condition.');
}

$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
if (!within('ip:' . (is_string($ip) ? $ip : ''), PER_MINUTE, 60)) {
    answer(429, 'error', 'That was a lot of questions. Try again in a minute.');
}

$known = 'answer:' . hash('sha256', $mode . "\0" . $condition . "\0" . $text);
$answer = apcu_fetch($known, $found);
if ($found) {
    answer(200, 'answer', $answer);
}
if (!within('day:' . gmdate('Y-m-d'), PER_DAY, 86_400)) {
    answer(429, 'error', 'The free questions for today are used up. Try again tomorrow.');
}

try {
    $maybe = maybe($text);
    $answer = match ($mode) {
        'is' => $maybe->is($condition)->value,
        'each' => array_map(static fn ($probability): float => $probability->value, $maybe->each([
            'angry' => 'an angry customer',
            'refund' => 'a request for a refund',
        ])),
        'which' => (array) $maybe->which('Which team should handle this?', [
            'returns' => 'Returns, exchanges and refunds',
            'billing' => 'Payments and invoices',
        ]),
        'rate' => (array) $maybe->rate('How urgent is it?', ['Can wait', 'This week', 'Today']),
    };
} catch (MaybeException $e) {
    error_log('maybe: ' . $e->getCode() . ' ' . $e->getMessage());
    answer(503, 'error', $e->getCode() === 429 ? 'The model is busy. Try again in a minute.' : 'The model did not answer. Try again in a minute.');
}

apcu_store($known, $answer, 86_400);
answer(200, 'answer', $answer);
