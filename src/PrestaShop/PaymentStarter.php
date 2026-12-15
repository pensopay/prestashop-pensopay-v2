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

use PensoPay\PrestaShop\Api\Dto\Request\Address;
use PensoPay\PrestaShop\Api\Exception\PensopayException;
use PensoPay\PrestaShop\Service\Checkout\MethodCatalog;
use PensoPay\PrestaShop\Service\Payment\PaymentCheck;
use PensoPay\PrestaShop\Service\Payment\PaymentGuard;
use PensoPay\PrestaShop\Service\Payment\PaymentInput;
use PensoPay\PrestaShop\Service\Payment\PaymentRejection;
use PensoPay\PrestaShop\Service\Payment\PaymentRequestBuilder;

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

        // Read once, so the order and the payment get the same amount.
        $total = (float) $cart->getOrderTotal(true, \Cart::BOTH);

        try {
            $reference = $this->createPendingOrder($cart, $customer, $total, $method);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not create order for pensopay payment', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'cart' => (int) $cart->id,
            ]);

            return PaymentStartResult::failed($this->apiFailureMessage());
        }

        try {
            $request = PaymentRequestBuilder::build($this->paymentInput($cart, $customer, $method, $reference, $total));
            $client = ClientFactory::create((string) $this->module->version);
            $transactionId = $this->transactions->reserve(
                (int) $cart->id,
                (int) $cart->id_shop,
                $reference,
                $request->currency,
                $client->getEnvironment()->isTest(),
                $method,
                $request->amount
            );
            $this->transactions->attachOrder($transactionId, (int) $this->module->currentOrder);
            $payment = $client->createPayment($request);
        } catch (PensopayException|\InvalidArgumentException|\RuntimeException|\PrestaShopException $e) {
            // Class and message only: the request holds customer data. A non-https shop URL ends up here too.
            ClientFactory::createLogger()->error('Could not create pensopay payment', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'reference' => $reference,
            ]);

            return $this->abandonOrder($cart, $reference);
        }

        try {
            $this->transactions->attachPaymentId($request->orderId, $payment->id);
        } catch (\RuntimeException|\PrestaShopException $e) {
            // The callback still finds the cart through the reference, so the customer can go on and pay.
            ClientFactory::createLogger()->error('Could not save pensopay payment ID', ['reference' => $request->orderId, 'payment_id' => $payment->id]);
        }

        if (!str_starts_with($payment->link, 'https://')) {
            ClientFactory::createLogger()->error('pensopay returned a payment link that is not https', ['reference' => $request->orderId]);

            return $this->abandonOrder($cart, $reference);
        }

        (new PendingCartRecovery($this->module, $this->context))->remember($cart);

        return PaymentStartResult::redirect($payment->link);
    }

    /**
     * @return string the order reference, which is also the pensopay order_id
     *
     * @throws \RuntimeException
     * @throws \PrestaShopException
     */
    private function createPendingOrder(\Cart $cart, \Customer $customer, float $total, string $method): string
    {
        $this->module->validateOrder(
            (int) $cart->id,
            OrderStates::id(OrderStates::PENDING),
            $total,
            $this->paymentName($method),
            null,
            [],
            (int) $cart->id_currency,
            false,
            (string) $customer->secure_key
        );

        $reference = (string) $this->module->currentOrderReference;
        if ($reference === '' || (int) $this->module->currentOrder <= 0) {
            throw new \RuntimeException('validateOrder did not create an order');
        }

        return $reference;
    }

    /**
     * The order's payment text, e.g. "Pensopay Payments (MobilePay)". Shown in the order list, invoices and order history.
     * The card brand isn't known yet, so cards show as "Card".
     */
    private function paymentName(string $method): string
    {
        $label = MethodCatalog::label($method, null)
            ?? $this->context->getTranslator()->trans('Card', [], 'Modules.Pensopay.Shop');

        return (string) $this->module->displayName . ' (' . $label . ')';
    }

    // Orders are never reused: cancel this one and give the customer a copy of the cart, so a retry gets a new order.
    private function abandonOrder(\Cart $cart, string $reference): PaymentStartResult
    {
        // Separate, so the customer still gets the cart back when the order can't be cancelled.
        try {
            (new PendingOrderCanceller())->cancel($reference);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not cancel order after failed pensopay payment', [
                'error' => $e::class,
                'message' => $e->getMessage(),
                'reference' => $reference,
            ]);
        }

        (new CartRestorer($this->context))->restoreOrLog($cart, 'failed pensopay payment');

        return PaymentStartResult::failed($this->apiFailureMessage());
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

    private function paymentInput(\Cart $cart, \Customer $customer, string $method, string $reference, float $total): PaymentInput
    {
        $cartId = (int) $cart->id;
        $link = $this->context->link;
        if (!$link instanceof \Link) {
            throw new \RuntimeException('No link builder in context');
        }
        // Secure key, not amounts or customer data: the return and cancel controllers check it against the cart.
        $returnParams = ['id_cart' => $cartId, 'key' => (string) $customer->secure_key];
        $name = (string) $this->module->name;
        $language = $this->context->language;

        return new PaymentInput(
            total: $total,
            currency: (string) (new \Currency((int) $cart->id_currency))->iso_code,
            reference: $reference,
            locale: $language instanceof \Language ? (string) $language->locale : '',
            billingAddress: self::address(new \Address((int) $cart->id_address_invoice), (string) $customer->email),
            shippingAddress: self::address(new \Address((int) $cart->id_address_delivery), null),
            successUrl: $link->getModuleLink($name, 'return', $returnParams, true),
            cancelUrl: $link->getModuleLink($name, 'cancel', $returnParams, true),
            callbackUrl: $link->getModuleLink($name, 'callback', [], true),
            method: $method,
        );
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
