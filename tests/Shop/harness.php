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

/*
 * Drives the module's order code against a real shop, for .github/scripts/order-flow-test.sh.
 * Run from the shop root inside the container, as www-data:
 *
 *   php modules/pensopay/tests/Shop/harness.php <command> [args] [--option=value]
 *
 * Commands:
 *   seed-cart                                  customer, address and cart with one product, plus a payment attempt
 *   seed-attempt <cart_id>                     another payment attempt for the cart, as a second tab makes
 *   callback-body <state> <payment_id>         a payment.<state> callback body; --updated-at, --captured, --refunded
 *   create <payment_id> <state>                PaymentOrderCreator::create(); --cancel=<state|error> for the API
 *   resolve-late <cart_id> --get=<state>       LatePaymentResolver::resolve(), as the return page runs it
 *   cancel <cart_id> --get=<state>             CancelHandler::handle(), as the cancel page runs it; --cancel, --refetch
 *   hold-lock <cart_id> <seconds>              holds the cart lock, so contenders can queue up behind it
 *
 * Each command prints one line "RESULT <json>", except callback-body, which prints "RESULT <body>". PrestaShop may
 * print notices too, so read only the RESULT line. Exits 1 on error.
 */

use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\PrestaShop\CancelHandler;
use PensoPay\PrestaShop\PrestaShop\CartLock;
use PensoPay\PrestaShop\PrestaShop\ClientFactory;
use PensoPay\PrestaShop\PrestaShop\LatePaymentResolver;
use PensoPay\PrestaShop\PrestaShop\PaymentOrderCreator;
use PensoPay\PrestaShop\PrestaShop\ReturnRequestVerifier;
use PensoPay\PrestaShop\PrestaShop\Transaction;
use PensoPay\PrestaShop\PrestaShop\TransactionRepository;
use PensoPay\PrestaShop\Service\Payment\MinorUnits;
use PensoPay\PrestaShop\Service\Payment\PaymentIdBuilder;
use PensoPay\PrestaShop\Tests\Shop\MockPensopay;
use PrestaShop\PrestaShop\Adapter\ContainerBuilder;
use PrestaShop\PrestaShop\Core\Crypto\Hashing;

// .htaccess blocks web requests on Apache, but not on nginx.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require getcwd() . '/config/config.inc.php';
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
// autoload-dev is not installed in CI, where the shop runs without dev dependencies.
require_once __DIR__ . '/MockPensopay.php';

/**
 * @param array<mixed> $data
 */
function out(array $data): void
{
    echo 'RESULT ' . json_encode($data, JSON_UNESCAPED_SLASHES) . PHP_EOL;
}

function module(): PaymentModule
{
    $module = Module::getInstanceByName('pensopay');
    if (!$module instanceof PaymentModule || !$module->active) {
        throw new RuntimeException('The pensopay module is not installed and active');
    }

    return $module;
}

function transactionFor(int $paymentId): Transaction
{
    return (new TransactionRepository())->findByPaymentId($paymentId)
        ?? throw new RuntimeException('No transaction for payment ' . $paymentId);
}

function latestFor(int $cartId): Transaction
{
    return (new TransactionRepository())->findLatestByCart($cartId)
        ?? throw new RuntimeException('No transaction for cart ' . $cartId);
}

/**
 * The payment resource pensopay sends for the transaction in the given state.
 *
 * @return array<string, mixed>
 */
function paymentData(Transaction $transaction, string $state, ?int $captured = null, ?int $refunded = null, ?string $updatedAt = null): array
{
    $amount = $transaction->amount;

    return [
        'id' => (int) $transaction->paymentId,
        'type' => 'payment',
        'state' => $state,
        'amount' => $amount,
        'captured' => $captured ?? (in_array($state, ['captured', 'refunded'], true) ? $amount : 0),
        'refunded' => $refunded ?? ($state === 'refunded' ? $amount : 0),
        'currency' => $transaction->currency,
        'order_id' => $transaction->reference,
        'testmode' => $transaction->testMode,
        'autocapture' => false,
        'methods' => [$transaction->method],
        'link' => 'https://pay.pensopay.com/order-flow-test',
        'payment_details' => ['method' => $transaction->method, 'brand' => 'visa'],
        'created_at' => '2026-12-01T10:00:00Z',
        'updated_at' => $updatedAt ?? '2026-12-01T10:01:00Z',
    ];
}

function mock(Transaction $transaction, array $options): MockPensopay
{
    return new MockPensopay(
        static fn (string $state): array => paymentData($transaction, $state),
        $options['get'] ?? null,
        $options['cancel'] ?? null,
        $options['refetch'] ?? null,
    );
}

/**
 * A new payment attempt for the cart, as PaymentStarter saves it once pensopay created the payment.
 *
 * @return array<string, mixed>
 */
function seedAttempt(Cart $cart): array
{
    $transactions = new TransactionRepository();
    $currency = strtoupper((string) (new Currency((int) $cart->id_currency))->iso_code);
    $amount = MinorUnits::fromDecimal((float) $cart->getOrderTotal(true, Cart::BOTH), $currency);
    $reference = PaymentIdBuilder::build(
        static fn (string $id): bool => $transactions->referenceExists($id) || count(Order::getByReference($id)) > 0
    );
    // Above real pensopay IDs, so a test payment can't clash with a real one.
    $paymentId = random_int(9_000_000_000, 9_999_999_999);

    $transactions->reserve((int) $cart->id, (int) $cart->id_shop, $reference, $currency, true, 'card', $amount);
    $transactions->attachPaymentId($reference, $paymentId);

    return ['cart_id' => (int) $cart->id, 'reference' => $reference, 'payment_id' => $paymentId, 'amount' => $amount, 'currency' => $currency];
}

/**
 * @return array<string, mixed>
 */
function seedCart(): array
{
    $context = Context::getContext();
    $shopId = (int) Configuration::get('PS_SHOP_DEFAULT');
    $langId = (int) Configuration::get('PS_LANG_DEFAULT');

    $customer = new Customer();
    $customer->firstname = 'Order';
    $customer->lastname = 'Flow';
    $customer->email = 'order-flow-' . bin2hex(random_bytes(4)) . '@example.test';
    $customer->passwd = (new Hashing())->hash(bin2hex(random_bytes(8)));
    $customer->id_shop = $shopId;
    $customer->id_lang = $langId;
    if (!$customer->add()) {
        throw new RuntimeException('Could not create customer');
    }

    $address = new Address();
    $address->id_customer = (int) $customer->id;
    $address->id_country = (int) Configuration::get('PS_COUNTRY_DEFAULT');
    $address->alias = 'Home';
    $address->firstname = 'Order';
    $address->lastname = 'Flow';
    $address->address1 = 'Testvej 1';
    $address->postcode = '8000';
    $address->city = 'Aarhus';
    if (!$address->add()) {
        throw new RuntimeException('Could not create address');
    }

    $cart = new Cart();
    $cart->id_customer = (int) $customer->id;
    $cart->id_address_delivery = (int) $address->id;
    $cart->id_address_invoice = (int) $address->id;
    $cart->id_currency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
    $cart->id_lang = $langId;
    $cart->id_shop = $shopId;
    $cart->id_shop_group = (int) Shop::getGroupFromShop($shopId);
    $cart->secure_key = (string) $customer->secure_key;
    if (!$cart->add()) {
        throw new RuntimeException('Could not create cart');
    }

    // updateQty() and the carrier check read the context.
    $context->cart = $cart;
    $context->customer = $customer;
    $context->currency = new Currency((int) $cart->id_currency);

    $productId = (int) Db::getInstance()->getValue(
        'SELECT p.`id_product` FROM `' . _DB_PREFIX_ . 'product` p
         JOIN `' . _DB_PREFIX_ . 'stock_available` s ON s.`id_product` = p.`id_product` AND s.`id_product_attribute` = 0
         WHERE p.`active` = 1 AND p.`is_virtual` = 0 AND p.`available_for_order` = 1 AND s.`quantity` > 10
         ORDER BY p.`id_product`'
    );
    if ($productId === 0 || !$cart->updateQty(1, $productId, (int) Product::getDefaultAttribute($productId))) {
        throw new RuntimeException('Could not add a product to the cart');
    }

    $carrierId = (int) Configuration::get('PS_CARRIER_DEFAULT');
    $cart->id_carrier = $carrierId;
    $cart->setDeliveryOption([(int) $address->id => $carrierId . ',']);
    if (!$cart->update()) {
        throw new RuntimeException('Could not save the carrier on the cart');
    }

    return seedAttempt($cart) + ['key' => (string) $customer->secure_key];
}

/**
 * @param list<string> $argv
 *
 * @return array{0: list<string>, 1: array<string, string>}
 */
function parseArgs(array $argv): array
{
    $positional = [];
    $options = [];
    foreach ($argv as $arg) {
        if (preg_match('/^--([a-z-]+)=(.*)$/', $arg, $match)) {
            $options[$match[1]] = $match[2];
        } else {
            $positional[] = $arg;
        }
    }

    return [$positional, $options];
}

function intOption(array $options, string $name): ?int
{
    return isset($options[$name]) ? (int) $options[$name] : null;
}

[$args, $options] = parseArgs(array_slice($argv, 1));
$command = array_shift($args);

try {
    // What FrontController::init() gives the cookieless callback request; core's price code needs a cart object.
    $context = Context::getContext();
    $context->link ??= new Link();
    $context->cart ??= new Cart();
    $context->customer ??= new Customer();
    $context->currency ??= new Currency((int) Configuration::get('PS_CURRENCY_DEFAULT'));
    $context->language ??= new Language((int) Configuration::get('PS_LANG_DEFAULT'));
    $context->country ??= new Country((int) Configuration::get('PS_COUNTRY_DEFAULT'));
    // FrontController::buildContainer() does the same; validateOrder() reads the locale from it.
    $context->container ??= ContainerBuilder::getContainer('front', _PS_MODE_DEV_);
    $logger = ClientFactory::createLogger();

    switch ($command) {
        case 'seed-cart':
            out(seedCart());
            break;

        case 'seed-attempt':
            out(seedAttempt(new Cart((int) ($args[0] ?? 0))));
            break;

        case 'callback-body':
            [$state, $paymentId] = $args + [null, 0];
            $payment = paymentData(
                transactionFor((int) $paymentId),
                (string) $state,
                intOption($options, 'captured'),
                intOption($options, 'refunded'),
                $options['updated-at'] ?? null
            );
            echo 'RESULT ' . json_encode([
                'type' => 'payment',
                'event' => 'payment.' . $state,
                'resource_id' => $payment['id'],
                'resource' => $payment,
            ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
            break;

        case 'create':
            [$paymentId, $state] = $args + [0, 'authorized'];
            $transaction = transactionFor((int) $paymentId);
            $api = mock($transaction, $options);
            $creator = new PaymentOrderCreator(module(), $context, $logger, client: $api->client());
            $result = $creator->create(Payment::fromArray(paymentData($transaction, (string) $state)));
            out(['result' => $result->name, 'requests' => $api->requests]);
            break;

        case 'resolve-late':
            $cart = new Cart((int) ($args[0] ?? 0));
            $api = mock(latestFor((int) $cart->id), $options);
            $module = module();
            $creator = new PaymentOrderCreator($module, $context, $logger, client: $api->client());
            (new LatePaymentResolver($module, $creator, $logger, client: $api->client()))->resolve($cart);
            out(['order_id' => (int) Order::getIdByCartId((int) $cart->id), 'requests' => $api->requests]);
            break;

        case 'cancel':
            $cart = new Cart((int) ($args[0] ?? 0));
            $verified = (new ReturnRequestVerifier())->verify((int) $cart->id, (string) (new Customer((int) $cart->id_customer))->secure_key)
                ?? throw new RuntimeException('Cart ' . (int) $cart->id . ' could not be verified');
            $api = mock(latestFor((int) $cart->id), $options);
            $action = (new CancelHandler(module(), client: $api->client()))->handle($verified);
            out(['action' => $action->name, 'requests' => $api->requests]);
            break;

        case 'hold-lock':
            [$cartId, $seconds] = $args + [0, 3];
            (new CartLock())->run((int) $cartId, static function () use ($seconds): void {
                out(['locked' => true]);
                flush();
                sleep((int) $seconds);
            });
            out(['released' => true]);
            break;

        default:
            fwrite(STDERR, "Unknown command '" . $command . "'. See the comment at the top of " . basename(__FILE__) . ".\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e::class . ': ' . $e->getMessage() . PHP_EOL);
    foreach (array_slice($e->getTrace(), 0, 10) as $frame) {
        fwrite(STDERR, '  ' . ($frame['class'] ?? '') . ($frame['type'] ?? '') . $frame['function'] . ' ' . ($frame['file'] ?? '') . ':' . ($frame['line'] ?? '') . PHP_EOL);
    }
    exit(1);
}
