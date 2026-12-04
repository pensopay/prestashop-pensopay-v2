<?php
/**
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Academic Free License version 3.0
 * that is bundled with this package in the file LICENSE.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/AFL-3.0
 *
 * @author    Pensopay <support@pensopay.com>
 * @copyright Since 2026 Pensopay
 * @license   https://opensource.org/licenses/AFL-3.0 Academic Free License version 3.0
 */
declare(strict_types=1);

namespace PensoPay\PrestaShop\Api\Exception;

use PensoPay\PrestaShop\Api\ClientConfig;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Maps HTTP errors and transport failures to exceptions, redacting the API key from every message.
 * Takes ClientConfig rather than the key string, so the key can't appear in stack traces.
 */
final class ErrorMapper
{
    // Stops a large or hostile body from flooding logs.
    private const MAX_API_MESSAGE_LENGTH = 500;

    // Bounds what a 422 with many errors can put in memory and logs.
    private const MAX_FIELD_ERRORS = 20;
    private const MAX_MESSAGES_PER_FIELD = 5;

    /**
     * @param array<string, array<string>> $headers lowercase names, as Symfony's getHeaders() returns them
     */
    public static function fromResponse(int $status, string $body, ClientConfig $config, array $headers = []): PensopayException
    {
        $data = self::decode($body);
        $apiMessage = is_string($data['message'] ?? null) ? self::clean($data['message'], $config) : null;

        switch ($status) {
            case 401:
                return new AuthenticationException(
                    'pensopay rejected the API key (HTTP 401). Check that the key is correct and has not been revoked.',
                    $status,
                    $apiMessage
                );
            case 403:
                return new PermissionException(
                    'The API key does not have permission for this request (HTTP 403). Check the key\'s permissions in the pensopay app.',
                    $status,
                    $apiMessage
                );
            case 404:
                return new NotFoundException(
                    'pensopay could not find the payment (HTTP 404). It may belong to another pensopay account.',
                    $status,
                    $apiMessage
                );
            case 422:
                $message = $apiMessage !== null
                    ? 'pensopay rejected the request: ' . $apiMessage
                    : 'pensopay rejected the request (HTTP 422).';

                $fieldErrors = self::extractFieldErrors($data, $config);
                if ($fieldErrors !== []) {
                    return new ValidationException(
                        sprintf('%s (fields: %s)', $message, implode(', ', array_keys($fieldErrors))),
                        $status,
                        $apiMessage,
                        $fieldErrors
                    );
                }

                return new PaymentRejectedException($message, $status, $apiMessage);
            case 429:
                return new RateLimitException(
                    'Too many requests to pensopay (HTTP 429). Try again shortly.',
                    $status,
                    $apiMessage,
                    self::retryAfter($headers)
                );
            default:
                return new UnexpectedResponseException(
                    sprintf('pensopay returned an unexpected response (HTTP %d).', $status),
                    $status,
                    $apiMessage
                );
        }
    }

    /**
     * Does not chain $e: it can wrap exceptions whose traces hold the request options and token.
     */
    public static function fromTransport(TransportExceptionInterface $e, ClientConfig $config): NetworkException
    {
        $detail = $config->redact(trim($e->getMessage()));
        $type = (new \ReflectionClass($e))->getShortName();

        return new NetworkException(
            'Could not connect to pensopay. Check the server\'s internet connection and try again.'
            . ($detail !== '' ? sprintf(' (%s: %s)', $type, $detail) : sprintf(' (%s)', $type))
        );
    }

    /**
     * @return array<mixed>
     */
    private static function decode(string $body): array
    {
        if ($body === '') {
            return [];
        }

        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // For example a proxy's HTML error page, which must not end up in a message.
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<mixed> $data
     *
     * @return array<string, list<string>>
     */
    private static function extractFieldErrors(array $data, ClientConfig $config): array
    {
        if (!isset($data['errors']) || !is_array($data['errors'])) {
            return [];
        }

        $fieldErrors = [];
        foreach ($data['errors'] as $field => $messages) {
            if (count($fieldErrors) >= self::MAX_FIELD_ERRORS) {
                break;
            }

            $field = self::clean((string) $field, $config);
            if ($field === null || !is_array($messages)) {
                continue;
            }

            $cleaned = [];
            foreach (array_slice(array_filter($messages, 'is_string'), 0, self::MAX_MESSAGES_PER_FIELD) as $message) {
                $message = self::clean($message, $config);
                if ($message !== null) {
                    $cleaned[] = $message;
                }
            }

            if ($cleaned !== []) {
                $fieldErrors[$field] = $cleaned;
            }
        }

        return $fieldErrors;
    }

    /**
     * @param array<string, array<string>> $headers
     */
    private static function retryAfter(array $headers): ?int
    {
        $value = trim($headers['retry-after'][0] ?? '');

        // pensopay documents seconds. The HTTP-date form gives null rather than a guess.
        return ctype_digit($value) ? (int) $value : null;
    }

    private static function clean(string $text, ClientConfig $config): ?string
    {
        // Before truncating, so a cut can't leave part of the key.
        $message = $config->redact($text);

        // Control characters could break log lines.
        $message = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message));
        if ($message === '') {
            return null;
        }

        if (strlen($message) > self::MAX_API_MESSAGE_LENGTH) {
            $message = substr($message, 0, self::MAX_API_MESSAGE_LENGTH) . '...';
        }

        return $message;
    }
}
