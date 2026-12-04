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

namespace PensoPay\PrestaShop\Tests\Integration;

use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Dto\Request\CreatePaymentRequest;
use PensoPay\PrestaShop\Api\Exception\PaymentRejectedException;
use PHPUnit\Framework\TestCase;

/**
 * Calls the real API. Runs only when PENSOPAY_TEST_API_KEY is set.
 * Capture and refund need an authorized payment, which only a customer in the payment window can create,
 * so those success paths are covered by the unit tests only.
 */
final class PaymentIntegrationTest extends TestCase
{
    use IntegrationClient;

    public function testPaymentLifecycleWithoutCustomer(): void
    {
        $client = self::client();
        // order_id must be unique per account.
        $orderId = 'ps-it-' . bin2hex(random_bytes(8));

        // The address, sent without a basket, checks that the API accepts that combination.
        $created = $client->createPayment(new CreatePaymentRequest(
            1000,
            'DKK',
            $orderId,
            billingAddress: new Address(name: 'Integration Test', country: 'DK', email: 'integration@example.test'),
        ));
        self::assertSame(PaymentState::Pending, $created->state);
        self::assertSame($orderId, $created->orderId);
        self::assertStringStartsWith('https://', $created->link);

        self::assertSame($created->id, $client->getPayment($created->id)->id);

        $variables = ['ps_order_id' => '42', 'ps_order_reference' => 'XKBKNABJK'];
        self::assertSame($variables, $client->updatePayment($created->id, $variables)->variables);

        self::assertSame(PaymentState::Canceled, $client->cancelPayment($created->id)->state);

        $this->expectException(PaymentRejectedException::class);
        $client->capturePayment($created->id);
    }
}
