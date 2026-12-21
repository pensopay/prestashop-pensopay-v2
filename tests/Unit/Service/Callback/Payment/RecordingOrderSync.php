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

use PensoPay\PrestaShop\Api\Dto\Payment;
use PensoPay\PrestaShop\Api\Dto\PaymentState;
use PensoPay\PrestaShop\Service\Payment\OrderSync;

final class RecordingOrderSync implements OrderSync
{
    /** @var list<array{PaymentState, Payment}> */
    public array $synced = [];

    public function __construct(private readonly ?\RuntimeException $failure = null)
    {
    }

    public function sync(PaymentState $event, Payment $payment): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $this->synced[] = [$event, $payment];
    }
}
