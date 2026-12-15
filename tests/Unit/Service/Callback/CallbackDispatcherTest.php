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

namespace PensoPay\PrestaShop\Tests\Unit\Service\Callback;

use PensoPay\PrestaShop\Api\Callback\Callback;
use PensoPay\PrestaShop\Service\Callback\CallbackDispatcher;
use PensoPay\PrestaShop\Service\Callback\CallbackHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CallbackDispatcherTest extends TestCase
{
    private RecordingHandler $authorized;
    private RecordingHandler $captured;
    private CallbackDispatcher $dispatcher;

    protected function setUp(): void
    {
        $this->authorized = new RecordingHandler();
        $this->captured = new RecordingHandler();
        $this->dispatcher = new CallbackDispatcher([
            'payment' => ['authorized' => $this->authorized, 'captured' => $this->captured],
            'recurring' => [],
        ]);
    }

    public function testRoutesToHandlerForTypeAndAction(): void
    {
        $callback = self::callbackOf('payment', 'captured');

        self::assertTrue($this->dispatcher->dispatch($callback));
        self::assertSame([$callback], $this->captured->handled);
        self::assertSame([], $this->authorized->handled);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unhandledCallbacks(): iterable
    {
        yield 'unknown type' => ['payout', 'processed'];
        yield 'unknown action' => ['payment', 'capture_failed'];
        yield 'registered type without handlers' => ['recurring', 'authorized'];
    }

    #[DataProvider('unhandledCallbacks')]
    public function testIgnoresCallbackWithoutHandler(string $type, string $action): void
    {
        self::assertFalse($this->dispatcher->dispatch(self::callbackOf($type, $action)));
        self::assertSame([], $this->authorized->handled);
        self::assertSame([], $this->captured->handled);
    }

    public function testPassesOnHandlerError(): void
    {
        $failing = new class implements CallbackHandler {
            public function handle(Callback $callback): void
            {
                throw new \RuntimeException('database unavailable');
            }
        };

        $this->expectException(\RuntimeException::class);
        (new CallbackDispatcher(['payment' => ['authorized' => $failing]]))->dispatch(self::callbackOf('payment', 'authorized'));
    }

    private static function callbackOf(string $type, string $action): Callback
    {
        return new Callback($type, $action, 1100000123, [], str_repeat('0', 64));
    }
}
