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

namespace WSC\SyliusWalkerOSBundle\Server;

use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;

/**
 * Runs when the order payment state becomes "paid" and hands the purchase to the message bus. A
 * failing bus must never break the payment, so errors are only logged.
 */
final class PaidListener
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
            $this->bus->dispatch(new SendOrderComplete($order->getId()));
        } catch (\Throwable $exception) {
            $this->logger->error('walkerOS: order complete could not be queued', ['order' => $order->getId(), 'exception' => $exception->getMessage()]);
        }
    }
}
