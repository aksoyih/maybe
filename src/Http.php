<?php

declare(strict_types=1);

namespace Aksoyih\Maybe;

use Closure;
use SensitiveParameter;

/** @internal */
final class Http
{
    /**
     * @param array<string, mixed> $body
     * @param (Closure(string): array{int, string})|null $send replaces the request in tests
     * @param int $retries how often to ask again when the answer is 429, after 1, 2, 4... seconds
     * @return array<mixed> the decoded reply
     */
    public static function post(string $url, #[SensitiveParameter] ?string $key, array $body, int $timeout, ?Closure $send, int $retries): array
    {
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        for ($try = 0; ; $try++) {
            [$status, $reply] = $send !== null ? $send($json) : self::send($url, $key, $json, $timeout);
            if ($status !== 429 || $try >= $retries) {
                break;
            }
            sleep(2 ** $try); // ponytail: also waits when a daily limit is used up, read the message if that hurts
        }
        $data = json_decode($reply, true);
        $data = is_array($data) ? $data : [];

        if ($status !== 200) {
            $error = is_array($data['error'] ?? null) ? $data['error'] : [];
            $message = is_string($error['message'] ?? null) ? $error['message'] : "The model answered with status $status.";
            // OpenRouter puts what the provider itself said here
            $raw = is_array($error['metadata'] ?? null) ? ($error['metadata']['raw'] ?? null) : null;

            throw new MaybeException(is_string($raw) ? "$message: $raw" : $message, $status);
        }

        return $data;
    }

    /** @return array{int, string} */
    private static function send(string $url, #[SensitiveParameter] ?string $key, string $json, int $timeout): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', ...($key === null ? [] : ["Authorization: Bearer $key"])],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
        ]);
        $reply = curl_exec($curl);
        if (!is_string($reply)) {
            throw new MaybeException('The model could not be reached: ' . curl_error($curl));
        }

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $reply];
    }
}
