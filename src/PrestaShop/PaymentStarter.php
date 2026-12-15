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

namespace PensoPay\PrestaShop\PrestaShop;

use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Api\PensopayClient;
use PensoPay\PrestaShop\Service\Payment\MinorUnits;
use PensoPay\PrestaShop\Service\Payment\PaymentCheck;
use PensoPay\PrestaShop\Service\Payment\PaymentGuard;
use PensoPay\PrestaShop\Service\Payment\PaymentIdBuilder;
use PensoPay\PrestaShop\Service\Payment\PaymentInput;
use PensoPay\PrestaShop\Service\Payment\PaymentRejection;
use PensoPay\PrestaShop\Service\Payment\PaymentRequestBuilder;
use PensoPay\PrestaShop\Service\Payment\PaymentReuse;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Creates the pensopay payment for the current cart. Everything sent is read from the cart, never from the request.
 */
final class PaymentStarter
{
    public function __construct(
        private readonly \PaymentModule $module,
        private readonly \Context $context,
        private readonly TransactionRepository $transactions = new TransactionRepository(),
        private readonly PaymentGuard $guard = new PaymentGuard(),
    ) {
    }

    /**
     * @param string $method from the query string; the guard checks it
     */
    public function start(string $method): PaymentStartResult
    {
        $cart = $this->context->cart;
        $customer = $this->context->customer;
        if (!$cart instanceof \Cart || !$customer instanceof \Customer) {
            return PaymentStartResult::failed($this->rejectionMessage(PaymentRejection::InvalidCart));
        }

        $factory = new CheckoutContextFactory($this->module, $this->context);
        $rejection = $this->guard->check(
            $this->paymentCheck($cart, $customer, $method),
            static fn () => $factory->create($cart),
            $factory->availableMethods(...)
        );
        if ($rejection !== null) {
            return PaymentStartResult::failed($this->rejectionMessage($rejection));
        }

        // Read once, so the payment and the transaction get the same amount.
        $total = (float) $cart->getOrderTotal(true, \Cart::BOTH);
        $reference = null;

        // No order is created here: the authorized callback, or the return page, creates it. A failure leaves the cart as it was.
        try {
            $client = ClientFactory::create((string) $this->module->version);

            $currency = strtoupper((string) (new \Currency((int) $cart->id_currency))->iso_code);
            $previous = $this->handlePreviousAttempt($cart, $customer, $client, $method, MinorUnits::fromDecimal($total, $currency), $currency);
            if ($previous !== null) {
                return $previous;
            }

            $reference = PaymentIdBuilder::build(
                fn (string $id): bool => $this->transactions->referenceExists($id) || count(\Order::getByReference($id)) > 0
            );
            $request = PaymentRequestBuilder::build($this->paymentInput($cart, $customer, $method, $reference, $total));
            $this->transactions->reserve(
                (int) $cart->id,
                (int) $cart->id_shop,
                $reference,
                $request->currency,
                $client->getEnvironment()->isTest(),
                $method,
                $request->amount
            );
            $payment = $client->createPayment($request);
        } catch (PensopayException|\InvalidArgumentException|\RuntimeException|\PrestaShopException $e) {
            // Class and message only: the request holds customer data. A non-https shop URL ends up here too.
            ClientFactory::createLogger()->error('Could not create pensopay payment', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'cart' => (int) $cart->id,
                'reference' => $reference,
            ]);

            return PaymentStartResult::failed($this->apiFailureMessage());
        }

        try {
            $this->transactions->attachPaymentId($request->orderId, $payment->id);
        } catch (\RuntimeException|\PrestaShopException $e) {
            // The callback still finds the cart through the reference, so the customer can go on and pay.
            ClientFactory::createLogger()->error('Could not save pensopay payment ID', ['reference' => $request->orderId, 'payment_id' => $payment->id]);
        }

        if (!str_starts_with($payment->link, 'https://')) {
            ClientFactory::createLogger()->error('pensopay returned a payment link that is not https', ['reference' => $request->orderId]);

            return PaymentStartResult::failed($this->apiFailureMessage());
        }

        return PaymentStartResult::redirect($payment->link);
    }

    /**
     * Reuses the cart's open payment when nothing that matters changed, otherwise cancels it, so an old window can't
     * authorize a second payment. Errors are only logged: the authorized callback also refuses a second order for the cart.
     *
     * @param int $amount the current cart total, in minor units
     *
     * @return PaymentStartResult|null the open payment's window, or the return page when it was already authorized;
     *                                 null to create a new payment
     */
    private function handlePreviousAttempt(\Cart $cart, \Customer $customer, PensopayClient $client, string $method, int $amount, string $currency): ?PaymentStartResult
    {
        $previous = $this->transactions->findLatestByCart((int) $cart->id);
        if ($previous === null || $previous->paymentId === null || $previous->orderId !== null
            || $previous->state !== PaymentState::Pending->value) {
            return null;
        }

        try {
            $payment = $client->getPayment($previous->paymentId);
            if ($payment->state === PaymentState::Authorized || $payment->state === PaymentState::Captured) {
                // Paid in another tab while the callback is on its way: the return page waits for the order.
                return PaymentStartResult::redirect($this->returnUrl($cart, $customer, 'return'));
            }
            if (PaymentReuse::canReuse($payment, $previous->method, $method, $amount, $currency, $client->getEnvironment()->isTest())) {
                return PaymentStartResult::redirect($payment->link);
            }
            if ($payment->state === PaymentState::Pending) {
                $canceled = $client->cancelPayment($previous->paymentId);
                $this->transactions->updateState($previous->paymentId, $canceled->stateRaw, 0, $canceled->captured, $canceled->refunded);
            }
        } catch (PensopayException|\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not reuse or cancel previous pensopay payment', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'payment_id' => $previous->paymentId,
            ]);
        }

        return null;
    }

    private function paymentCheck(\Cart $cart, \Customer $customer, string $method): PaymentCheck
    {
        $cartLoaded = \Validate::isLoadedObject($cart);
        $customerId = (int) $cart->id_customer;

        return new PaymentCheck(
            cartLoaded: $cartLoaded,
            hasProducts: $cartLoaded && $cart->nbProducts() > 0,
            hasCustomer: $customerId > 0,
            hasAddresses: $this->ownAddress((int) $cart->id_address_delivery, $customerId)
                && $this->ownAddress((int) $cart->id_address_invoice, $customerId),
            ownedByCustomer: \Validate::isLoadedObject($customer) && $customerId === (int) $customer->id,
            orderExists: $cartLoaded && $cart->orderExists(),
            moduleAuthorized: $this->isModuleAuthorized(),
            method: $method,
        );
    }

    private function ownAddress(int $addressId, int $customerId): bool
    {
        if ($addressId <= 0) {
            return false;
        }
        $address = new \Address($addressId);

        return \Validate::isLoadedObject($address) && (int) $address->id_customer === $customerId && !$address->deleted;
    }

    // As ps_wirepayment: core lists the payment modules allowed for this shop, customer group and country.
    private function isModuleAuthorized(): bool
    {
        foreach (\Module::getPaymentModules() as $module) {
            if (($module['name'] ?? null) === (string) $this->module->name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws \RuntimeException
     */
    private function paymentInput(\Cart $cart, \Customer $customer, string $method, string $reference, float $total): PaymentInput
    {
        $language = $this->context->language;

        return new PaymentInput(
            total: $total,
            currency: (string) (new \Currency((int) $cart->id_currency))->iso_code,
            reference: $reference,
            locale: $language instanceof \Language ? (string) $language->locale : '',
            billingAddress: self::address(new \Address((int) $cart->id_address_invoice), (string) $customer->email),
            shippingAddress: self::address(new \Address((int) $cart->id_address_delivery), null),
            successUrl: $this->returnUrl($cart, $customer, 'return'),
            cancelUrl: $this->returnUrl($cart, $customer, 'cancel'),
            callbackUrl: $this->link()->getModuleLink((string) $this->module->name, 'callback', [], true),
            method: $method,
        );
    }

    /**
     * Secure key, not amounts or customer data: the return and cancel controllers check it against the cart.
     *
     * @param 'return'|'cancel' $controller
     *
     * @throws \RuntimeException
     */
    private function returnUrl(\Cart $cart, \Customer $customer, string $controller): string
    {
        return $this->link()->getModuleLink((string) $this->module->name, $controller, [
            'id_cart' => (int) $cart->id,
            'key' => (string) $customer->secure_key,
        ], true);
    }

    /**
     * @throws \RuntimeException
     */
    private function link(): \Link
    {
        $link = $this->context->link;
        if (!$link instanceof \Link) {
            throw new \RuntimeException('No link builder in context');
        }

        return $link;
    }

    private static function address(\Address $address, ?string $email): Address
    {
        $country = \Country::getIsoById((int) $address->id_country);

        return new Address(
            name: trim($address->firstname . ' ' . $address->lastname),
            address: trim($address->address1 . ' ' . $address->address2),
            city: (string) $address->city,
            zipcode: (string) $address->postcode,
            country: is_string($country) ? $country : null,
            email: $email,
            mobileNumber: (string) $address->phone_mobile,
            phoneNumber: (string) $address->phone,
        );
    }

    // NotOwner gets the invalid-cart message, so a forged request learns nothing about other carts.
    private function rejectionMessage(PaymentRejection $rejection): string
    {
        $translator = $this->context->getTranslator();

        return match ($rejection) {
            PaymentRejection::InvalidCart, PaymentRejection::NotOwner => $translator->trans('Your cart could not be found or is incomplete. Please check your cart and try again.', [], 'Modules.Pensopay.Shop'),
            PaymentRejection::OrderExists => $translator->trans('An order has already been placed for this cart.', [], 'Modules.Pensopay.Shop'),
            PaymentRejection::NotAvailable => $translator->trans('Pensopay is not available for this order. Please choose another payment method.', [], 'Modules.Pensopay.Shop'),
            PaymentRejection::MethodNotAllowed => $translator->trans('This payment method is not available for this order. Please choose another payment method.', [], 'Modules.Pensopay.Shop'),
        };
    }

    private function apiFailureMessage(): string
    {
        return $this->context->getTranslator()->trans('The payment could not be started. Please try again or choose another payment method.', [], 'Modules.Pensopay.Shop');
    }
}
