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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Callback\Payment;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Service\Callback\Payment\AuthorizedHandler;
use PensoPay\PrestaShop\Service\Payment\OrderCreation;
use PensoPay\PrestaShop\Service\Payment\OrderCreator;
use PensoPay\PrestaShop\Tests\Unit\Api\Log\MemoryLogger;
use PHPUnit\Framework\TestCase;

final class AuthorizedHandlerTest extends TestCase
{
    public function testCreatesOrderFromCallbackPayment(): void
    {
        $orders = self::orders();

        (new AuthorizedHandler($orders, new MemoryLogger()))->handle(self::authorizedCallback(self::fixture()));

        self::assertCount(1, $orders->payments);
        self::assertSame(1100000123, $orders->payments[0]->id);
    }

    // The smoke test sends resource {}: it must be answered 200, not retried.
    public function testIgnoresUnreadablePayment(): void
    {
        $orders = self::orders();
        $logger = new MemoryLogger();

        (new AuthorizedHandler($orders, $logger))->handle(self::authorizedCallback([]));

        self::assertSame([], $orders->payments);
        self::assertSame('error', $logger->entries[0]['level']);
    }

    // CallbackProcessor turns the exception into a 500, so pensopay retries.
    public function testLetsTemporaryFailuresThrough(): void
    {
        $orders = self::orders(new \RuntimeException('lock timeout'));

        $this->expectException(\RuntimeException::class);

        (new AuthorizedHandler($orders, new MemoryLogger()))->handle(self::authorizedCallback(self::fixture()));
    }

    /**
     * @param array<mixed> $resource
     */
    private static function authorizedCallback(array $resource): Callback
    {
        return new Callback('payment', 'authorized', 1100000123, $resource, 'hash');
    }

    /**
     * @return array<mixed>
     */
    private static function fixture(): array
    {
        return json_decode((string) file_get_contents(__DIR__ . '/../../../../Fixtures/Api/payment_authorized.json'), true);
    }

    private static function orders(?\RuntimeException $failure = null): RecordingOrderCreator
    {
        return new RecordingOrderCreator($failure);
    }
}

final class RecordingOrderCreator implements OrderCreator
{
    /** @var list<Payment> */
    public array $payments = [];

    public function __construct(private readonly ?\RuntimeException $failure)
    {
    }

    public function create(Payment $payment): OrderCreation
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->payments[] = $payment;

        return OrderCreation::Created;
    }
}
