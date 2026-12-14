<?php

declare(strict_types=1);

/*
 * This file is part of WSC Sylius WalkerOS Bundle.
 *
 * (c) Christian Säum <Christian.Saeum@Web-SEO-Consulting.eu> - Web-SEO-Consulting.eu
 *
 * This source file is subject to the GNU Affero General Public License v3
 * that is bundled with this source code in the file LICENSE.
 */

namespace WSC\SyliusWalkerOSBundle\Cart;

namespace WSC\SyliusWalkerOSBundle\Server;

use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Runs when the order payment state becomes "refunded" (full refund) and hands "order refund" to the
 * message bus. A failing bus must never break the refund, so errors are only logged. Partial refunds
 * do not carry the refunded items on the order, so they send nothing (docs/server-event.md).
 */
final class RefundedListener
{
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface $logger,
        private readonly bool $serverEnabled,
    ) {
    }

    public function __invoke(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$this->serverEnabled || !$order instanceof OrderInterface || null === $order->getId()) {
            return;
        }

        try {
            $this->bus->dispatch(new SendOrderRefund($order->getId()));
        } catch (\Throwable $exception) {
            $this->logger->error('walkerOS: order refund could not be queued', ['order' => $order->getId(), 'exception' => $exception->getMessage()]);
        }
    }
}
