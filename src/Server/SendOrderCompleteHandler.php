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
 * Sends the purchase of a paid order to the collector (own path with token, stack #1).
 *
 * Idempotent: an order that was sent once (sent_at) is never sent again. A failure throws, so an
 * asynchronous transport retries the message; the stack also counts an order id only once.
 */
final class SendOrderCompleteHandler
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

    public function __invoke(SendOrderComplete $message): void
    {
        if (!$this->serverEnabled) {
            return;
        }

        $context = $this->entityManager->getRepository(OrderContext::class)->findOneBy(['orderId' => $message->orderId]);
        if (!$context instanceof OrderContext || null !== $context->getSentAt()) {
            return;
        }

        $order = $this->orders->find($message->orderId);
        if (!$order instanceof OrderInterface || OrderPaymentStates::STATE_PAID !== $order->getPaymentState() || $order->getItems()->isEmpty()) {
            return;
        }

        $channelCode = $order->getChannel()?->getCode();
        $settings = $this->settings->for($channelCode);
        $url = $settings['server_url'] ?? null;
        $token = $settings['server_token'] ?? null;
        if (!$this->switch->isEnabled($channelCode) || !\is_string($url) || '' === $url || !\is_string($token) || '' === $token) {
            return;
        }

        $this->warnAboutNonPublicIp($order, $message->orderId);

        $now = $this->clock->now()->getTimestamp();
        $response = $this->httpClient->request('POST', $url, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'json' => $this->builder->build($order, $context, $settings, $now),
            'timeout' => $this->timeout,
        ]);
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $this->logger->warning('walkerOS: collector refused order complete', ['order' => $message->orderId, 'status' => $status]);

            throw new \RuntimeException(sprintf('The collector answered with HTTP %d.', $status));
        }

        $context->markSent($now);
        $this->entityManager->flush();
    }

    /**
     * A private or reserved customer IP almost always means that trusted_proxies is not set and the address
     * of the reverse proxy is stored on the order (docs/server-event.md). The IP itself is not logged.
     */
    private function warnAboutNonPublicIp(OrderInterface $order, int $orderId): void
    {
        $ip = $order->getCustomerIp();
        if (null === $ip || false === filter_var($ip, FILTER_VALIDATE_IP)) {
            return;
        }

        if (false === filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            $this->logger->warning('walkerOS: the customer IP of the order is not a public address, check SYMFONY_TRUSTED_PROXIES', ['order' => $orderId]);
        }
    }
}
