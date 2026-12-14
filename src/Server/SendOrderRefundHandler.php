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

use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\OrderPaymentStates;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * Sends "order refund" of a fully refunded order to the collector (same path and token as the purchase).
 * Only for orders whose purchase went out (sent_at is set), so the consent of the visitor is known and a
 * refund never reaches a destination that never saw the purchase. A failure throws, so an asynchronous
 * transport retries the message.
 */
final class SendOrderRefundHandler
{
    /**
     * @param OrderRepositoryInterface<OrderInterface> $orders
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orders,
        private readonly EntityManagerInterface $entityManager,
        private readonly ServerEventBuilder $builder,
        private readonly ChannelSettings $settings,
        private readonly TaggingSwitch $switch,
        private readonly HttpClientInterface $httpClient,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        private readonly bool $serverEnabled,
        private readonly float $timeout = 5.0,
    ) {
    }

    public function __invoke(SendOrderRefund $message): void
    {
        if (!$this->serverEnabled) {
            return;
        }

        $context = $this->entityManager->getRepository(OrderContext::class)->findOneBy(['orderId' => $message->orderId]);
        if (!$context instanceof OrderContext || null === $context->getSentAt()) {
            return;
        }

        $order = $this->orders->find($message->orderId);
        if (!$order instanceof OrderInterface || OrderPaymentStates::STATE_REFUNDED !== $order->getPaymentState() || $order->getItems()->isEmpty()) {
            return;
        }

        $channelCode = $order->getChannel()?->getCode();
        $settings = $this->settings->for($channelCode);
        $url = $settings['server_url'] ?? null;
        $token = $settings['server_token'] ?? null;
        if (!$this->switch->isEnabled($channelCode) || !\is_string($url) || '' === $url || !\is_string($token) || '' === $token) {
            return;
        }

        $response = $this->httpClient->request('POST', $url, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => $this->builder->build($order, $context, $settings, $this->clock->now()->getTimestamp(), 'refund'),
            'timeout' => $this->timeout,
        ]);
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $this->logger->warning('walkerOS: collector refused order refund', ['order' => $message->orderId, 'status' => $status]);

            throw new \RuntimeException(sprintf('The collector answered with HTTP %d.', $status));
        }
    }
}
