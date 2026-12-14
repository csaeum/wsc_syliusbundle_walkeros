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

namespace WSC\SyliusWalkerOSBundle\Account;

use Psr\Log\LoggerInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Model\ShopUserInterface;
use Sylius\Component\Customer\Model\CustomerInterface;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use WSC\SyliusWalkerOSBundle\Cart\PendingEvents;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * Puts "user login", "user signup" and "user data" into the queue when a customer logs in to the shop or
 * registers. Only with consent, only when the tagging and the event are on for the channel. "user data"
 * (the SHA-256 of the e-mail, for Enhanced Conversions) needs marketing consent and its own switch. The
 * plain e-mail address never leaves the shop. A failure here must never stop the login or the registration.
 */
final class AccountEventListener
{
    public const EVENT_LOGIN = 'login';
    public const EVENT_SIGN_UP = 'sign_up';
    public const EVENT_USER_DATA = 'user_data';

    /**
     * @param array<string, bool> $events
     */
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly HandoverStore $store,
        private readonly PendingEvents $pending,
        private readonly LoggerInterface $logger,
        private readonly array $events,
    ) {
    }

    public function onLogin(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$user instanceof ShopUserInterface) {
            return;
        }

        try {
            $this->record('login', self::EVENT_LOGIN, $user->getCustomer());
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS login skipped: ' . $e->getMessage());
        }
    }

    public function onRegister(GenericEvent $event): void
    {
        $customer = $event->getSubject();
        if (!$customer instanceof CustomerInterface) {
            return;
        }

        try {
            $this->record('signup', self::EVENT_SIGN_UP, $customer);
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS sign up skipped: ' . $e->getMessage());
        }
    }

    private function record(string $action, string $event, ?CustomerInterface $customer): void
    {
        $consent = $this->consent();
        if (null === $consent) {
            return;
        }

        if ($this->enabled($event)) {
            $this->pending->add($action, ['method' => 'password']);
        }

        $email = $customer?->getEmail();
        if ($consent->marketing && ($this->events[self::EVENT_USER_DATA] ?? false) && \is_string($email) && '' !== trim($email)) {
            $this->pending->add('data', ['email' => hash('sha256', mb_strtolower(trim($email)))]);
        }
    }

    private function enabled(string $event): bool
    {
        return (bool) ($this->events[$event] ?? true);
    }

    private function consent(): ?HandoverToken
    {
        try {
            $code = $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            $code = null;
        }
        if (!$this->switch->isEnabled($code)) {
            return null;
        }
        $state = $this->store->get();

        return null !== $state && $state->allowsTracking() ? $state : null;
    }
}
