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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * A MySQL lock per cart, so order creation and order changes for the same cart never run at the same time.
 * Locks the cart, not the payment: two payments for the same cart must not both create an order.
 */
final class CartLock
{
    // Seconds to wait for the other path (callback or return page) to finish.
    private const TIMEOUT = 10;

    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     *
     * @throws \RuntimeException when the lock is not acquired in time
     */
    public function run(int $cartId, callable $work): mixed
    {
        $lock = $this->name($cartId);
        $this->acquire($lock);
        try {
            return $work();
        } finally {
            $this->release($lock);
        }
    }

    // GET_LOCK is server-wide, so the name includes the shop's database; MySQL allows 64 characters.
    private function name(int $cartId): string
    {
        return 'pensopay_cart_' . md5(_DB_NAME_ . _DB_PREFIX_) . '_' . $cartId;
    }

    /**
     * @throws \RuntimeException
     */
    private function acquire(string $lock): void
    {
        $acquired = \Db::getInstance()->getValue('SELECT GET_LOCK(\'' . pSQL($lock) . '\', ' . self::TIMEOUT . ')', false);
        if ((int) $acquired !== 1) {
            throw new \RuntimeException('Timed out waiting for lock ' . $lock);
        }
    }

    private function release(string $lock): void
    {
        \Db::getInstance()->getValue('SELECT RELEASE_LOCK(\'' . pSQL($lock) . '\')', false);
    }
}
