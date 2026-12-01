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

    public static function fromResponse(int $status, string $body, ?ClientConfig $config = null): PensopayException
    {
        $apiMessage = self::extractApiMessage($body, $config);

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
    public static function fromTransport(TransportExceptionInterface $e, ?ClientConfig $config = null): NetworkException
    {
        $detail = self::redact(trim($e->getMessage()), $config);
        $type = (new \ReflectionClass($e))->getShortName();

        return new NetworkException(
            'Could not connect to pensopay. Check the server\'s internet connection and try again.'
            . ($detail !== '' ? sprintf(' (%s: %s)', $type, $detail) : sprintf(' (%s)', $type))
        );
    }

    private static function extractApiMessage(string $body, ?ClientConfig $config): ?string
    {
        if ($body === '') {
            return null;
        }

        try {
            $data = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // For example a proxy's HTML error page, which must not end up in a message.
            return null;
        }

        if (!is_array($data) || !isset($data['message']) || !is_string($data['message'])) {
            return null;
        }

        // Before truncating, so a cut can't leave part of the key.
        $message = self::redact($data['message'], $config);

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

    private static function redact(string $text, ?ClientConfig $config): string
    {
        return $config !== null ? $config->redact($text) : $text;
    }
}
