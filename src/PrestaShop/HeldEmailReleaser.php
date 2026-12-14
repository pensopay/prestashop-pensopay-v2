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
 * actionOrderStatusPostUpdate: sends the emails EmailInterceptor held back, once the order reaches a paid state.
 * Any paid state counts, so a merchant marking a reviewed order paid by hand releases them too.
 * A cancel of an unpaid order, e.g. from the back office, deletes them.
 */
final class HeldEmailReleaser
{
    public function __construct(
        private readonly string $moduleName,
        private readonly HeldEmailRepository $heldEmails = new HeldEmailRepository(),
    ) {
    }

    public function onStatusChange(int $orderId, \OrderState $newState): void
    {
        $cancelled = (int) $newState->id === (int) \Configuration::get('PS_OS_CANCELED');
        if ((!$newState->paid && !$cancelled) || $orderId <= 0) {
            return;
        }

        $order = new \Order($orderId);
        if (!\Validate::isLoadedObject($order) || $order->module !== $this->moduleName) {
            return;
        }
        $reference = (string) $order->reference;

        if ($cancelled) {
            // The new state isn't in the history yet, so this is whether it was paid before the cancel.
            if (!$order->hasBeenPaid()) {
                $this->heldEmails->discard($reference);
            }

            return;
        }

        try {
            $emails = $this->heldEmails->claimAll($reference);
        } catch (\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Could not read held emails', ['reference' => $reference, 'message' => $e->getMessage()]);

            return;
        }

        foreach ($emails as $mailArgs) {
            $sent = EmailInterceptor::releasing(static fn (): bool => self::send($mailArgs));
            // Claimed rows are gone, so a failed send is lost like any core email; the log tells the merchant.
            if (!$sent) {
                ClientFactory::createLogger()->error('Could not send held email', [
                    'reference' => $reference,
                    'template' => $mailArgs['template'] ?? null,
                ]);
            }
        }
    }

    /**
     * Replays the original Mail::Send call from the actionEmailSendBefore params.
     *
     * @param array<string, mixed> $mailArgs
     */
    private static function send(array $mailArgs): bool
    {
        $args = [
            $mailArgs['idLang'] ?? null,
            $mailArgs['template'] ?? null,
            $mailArgs['subject'] ?? null,
            $mailArgs['templateVars'] ?? [],
            $mailArgs['to'] ?? null,
            $mailArgs['toName'] ?? null,
            $mailArgs['from'] ?? null,
            $mailArgs['fromName'] ?? null,
            $mailArgs['fileAttachment'] ?? null,
            $mailArgs['mode_smtp'] ?? null,
            $mailArgs['templatePath'] ?? _PS_MAIL_DIR_,
            (bool) ($mailArgs['die'] ?? false),
            $mailArgs['idShop'] ?? null,
            $mailArgs['bcc'] ?? null,
            $mailArgs['replyTo'] ?? null,
        ];
        // Only 9.x passes replyToName to the hook, and its default differs between versions.
        if (array_key_exists('replyToName', $mailArgs)) {
            $args[] = $mailArgs['replyToName'];
        }

        try {
            return (bool) \Mail::send(...$args);
        } catch (\RuntimeException|\PrestaShopException $e) {
            ClientFactory::createLogger()->error('Held email failed', ['error' => $e::class, 'message' => $e->getMessage()]);

            return false;
        }
    }
}
