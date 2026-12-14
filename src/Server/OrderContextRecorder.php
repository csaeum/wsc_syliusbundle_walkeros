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
use Sylius\Component\Core\Model\OrderInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Workflow\Event\CompletedEvent;
use WSC\SyliusWalkerOSBundle\Handover\HandoverCookies;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * Runs when the customer places the order (workflow sylius_order_checkout, transition complete)
 * and keeps consent, device id and click cookies for the later server event. Without consent for
 * analytics or marketing, or with the server path off, nothing is stored and nothing is sent.
 */
final class OrderContextRecorder
{
    private const COOKIE_PATTERN = '/^[A-Za-z0-9._-]{1,255}$/';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly HandoverStore $store,
        private readonly TaggingSwitch $switch,
        private readonly ChannelSettings $settings,
        private readonly RequestStack $requestStack,
        private readonly ClockInterface $clock,
        private readonly bool $serverEnabled,
    ) {
    }

    public function __invoke(CompletedEvent $event): void
    {
        $order = $event->getSubject();
        if (!$this->serverEnabled || !$order instanceof OrderInterface || null === $order->getId()) {
            return;
        }

        $channelCode = $order->getChannel()?->getCode();
        $settings = $this->settings->for($channelCode);
        if (!$this->switch->isEnabled($channelCode) || empty($settings['server_url'] ?? null)) {
            return;
        }

        $request = $this->requestStack->getCurrentRequest();
        $handover = $this->store->get();
        if (null === $handover || !$handover->allowsTracking()) {
            return;
        }

        $repository = $this->entityManager->getRepository(OrderContext::class);
        if (null !== $repository->findOneBy(['orderId' => $order->getId()])) {
            return;
        }

        $device = $handover->deviceId ?? $this->cookie($request?->cookies->get(HandoverCookies::DEVICE_ID));

        $this->entityManager->persist(new OrderContext(
            $order->getId(),
            $handover->analytics,
            $handover->marketing,
            $handover->analytics || $handover->marketing ? $device : null,
            $handover->marketing ? $this->cookie($request?->cookies->get('_fbp')) : null,
            $handover->marketing ? $this->cookie($request?->cookies->get('_fbc')) : null,
            $handover->marketing ? $this->cookie($request?->cookies->get('_epik')) : null,
            $this->clock->now()->getTimestamp(),
            null,
            $handover->analytics || $handover->marketing ? $this->userAgent($request?->headers->get('User-Agent')) : null,
        ));
        $this->entityManager->flush();
    }

    /**
     * The browser string as sent, without control characters, cut to the column length.
     */
    private function userAgent(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $value));

        return '' === $clean ? null : mb_substr($clean, 0, 255);
    }

    private function cookie(mixed $value): ?string
    {
        return \is_string($value) && 1 === preg_match(self::COOKIE_PATTERN, $value) ? $value : null;
    }
}
