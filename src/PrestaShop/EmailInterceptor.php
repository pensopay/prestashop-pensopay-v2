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

use PensoPay\PrestaShop\Service\Email\EmailAction;
use PensoPay\PrestaShop\Service\Email\HeldEmailPolicy;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * actionEmailSendBefore: holds back or drops the emails of unpaid pensopay orders. See HeldEmailPolicy.
 */
final class EmailInterceptor
{
    // Set while held emails are released: core writes the paid history row after the status hook, so the order still looks unpaid.
    private static bool $releasing = false;

    public function __construct(
        private readonly string $moduleName,
        private readonly HeldEmailRepository $heldEmails = new HeldEmailRepository(),
    ) {
    }

    /**
     * Runs $send with holding switched off.
     *
     * @template T
     *
     * @param callable(): T $send
     *
     * @return T
     */
    public static function releasing(callable $send): mixed
    {
        self::$releasing = true;
        try {
            return $send();
        } finally {
            self::$releasing = false;
        }
    }

    /**
     * @param array<string, mixed> $mailArgs the hook params
     *
     * @return bool false stops Mail::Send
     */
    public function intercept(array $mailArgs): bool
    {
        $template = $mailArgs['template'] ?? null;
        if (self::$releasing || !is_string($template) || !HeldEmailPolicy::concerns($template)) {
            return true;
        }

        // A failure here sends the email: a too-early email beats a lost confirmation.
        try {
            $order = self::findOrder($mailArgs['templateVars'] ?? null);
            if ($order === null) {
                return true;
            }

            $action = HeldEmailPolicy::decide($template, $order->module === $this->moduleName, (bool) $order->hasBeenPaid());
            if ($action === EmailAction::Hold) {
                $this->heldEmails->hold((string) $order->reference, $template, $mailArgs);
            }

            return $action === EmailAction::Send;
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not hold back email for unpaid order', [
                'template' => $template,
                'error' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return true;
        }
    }

    /**
     * Core's emails carry {id_order}. ps_emailalerts' new_order has only {order_name}, the plain reference;
     * any order of a split cart will do, since they share the reference and the payment.
     */
    private static function findOrder(mixed $templateVars): ?\Order
    {
        if (!is_array($templateVars)) {
            return null;
        }

        $orderId = (int) ($templateVars['{id_order}'] ?? 0);
        if ($orderId > 0) {
            $order = new \Order($orderId);

            return \Validate::isLoadedObject($order) ? $order : null;
        }

        $reference = $templateVars['{order_name}'] ?? null;
        if (!is_string($reference) || $reference === '') {
            return null;
        }
        $order = \Order::getByReference($reference)->getFirst();

        return $order instanceof \Order ? $order : null;
    }
}
