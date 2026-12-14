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

namespace WSC\SyliusWalkerOSBundle\Tests\Account;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\AdminUserInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ShopUserInterface;
use Sylius\Component\Customer\Model\CustomerInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use WSC\SyliusWalkerOSBundle\Account\AccountEventListener;
use WSC\SyliusWalkerOSBundle\Cart\PendingEvents;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

final class AccountEventListenerTest extends TestCase
{
    private PendingEvents $pending;

    public function testLoginIsQueued(): void
    {
        $this->listener()->onLogin($this->login($this->shopUser('Kunde@Example.com')));

        self::assertSame([['action' => 'login', 'product' => ['method' => 'password']]], $this->pending->take());
    }

    public function testRegistrationIsQueued(): void
    {
        $this->listener()->onRegister(new GenericEvent($this->customer('kunde@example.com')));

        self::assertSame([['action' => 'signup', 'product' => ['method' => 'password']]], $this->pending->take());
    }

    public function testAdminLoginIsIgnored(): void
    {
        $this->listener()->onLogin($this->login($this->createStub(AdminUserInterface::class)));

        self::assertSame([], $this->pending->take());
    }

    public function testUserDataNeedsItsSwitchAndMarketingConsent(): void
    {
        $this->listener(events: ['user_data' => true], marketing: false)->onLogin($this->login($this->shopUser('kunde@example.com')));
        self::assertCount(1, $this->pending->take(), 'without marketing consent only the login');

        $this->listener(marketing: true)->onLogin($this->login($this->shopUser('kunde@example.com')));
        self::assertCount(1, $this->pending->take(), 'without the switch only the login');
    }

    public function testUserDataHoldsOnlyTheHashOfTheCleanedAddress(): void
    {
        $this->listener(events: ['user_data' => true], marketing: true)->onLogin($this->login($this->shopUser('  Kunde@Example.com ')));

        $events = $this->pending->take();
        self::assertSame('data', $events[1]['action']);
        self::assertSame(['email' => hash('sha256', 'kunde@example.com')], $events[1]['product']);
        self::assertStringNotContainsString('kunde', json_encode($events, \JSON_THROW_ON_ERROR));
    }

    public function testWithoutConsentOrWithEventsOffNothingIsQueued(): void
    {
        $this->listener(consent: false)->onLogin($this->login($this->shopUser('a@b.de')));
        $this->listener(enabled: false)->onLogin($this->login($this->shopUser('a@b.de')));
        $this->listener(events: ['login' => false, 'sign_up' => false])->onLogin($this->login($this->shopUser('a@b.de')));
        $this->listener(events: ['sign_up' => false])->onRegister(new GenericEvent($this->customer('a@b.de')));

        self::assertSame([], $this->pending->take());
    }

    public function testOtherSubjectsAreIgnored(): void
    {
        $this->listener()->onRegister(new GenericEvent('x'));

        self::assertSame([], $this->pending->take());
    }

    /**
     * @param array<string, bool> $events
     */
    private function listener(bool $enabled = true, bool $consent = true, bool $marketing = false, array $events = []): AccountEventListener
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);
        $store = new HandoverStore($stack);
        $store->save(new HandoverToken($consent, $marketing, null, 4102444800));
        $this->pending = new PendingEvents($stack, new MockClock('2026-12-05 12:00:00'));

        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);

        return new AccountEventListener(new TaggingSwitch($enabled, []), $channelContext, $store, $this->pending, new NullLogger(), $events);
    }

    private function customer(string $email): CustomerInterface
    {
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getEmail')->willReturn($email);

        return $customer;
    }

    private function shopUser(string $email): ShopUserInterface
    {
        $user = $this->createStub(ShopUserInterface::class);
        $user->method('getCustomer')->willReturn($this->customer($email));

        return $user;
    }

    private function login(object $user): LoginSuccessEvent
    {
        $authenticator = $this->createStub(AuthenticatorInterface::class);
        $passport = new SelfValidatingPassport(new UserBadge('x', static fn () => $user));
        $passport->setAttribute('x', 1);

        return new LoginSuccessEvent($authenticator, $passport, new class ($user) extends NullToken {
            public function __construct(private readonly object $u)
            {
            }

            public function getUser(): ?\Symfony\Component\Security\Core\User\UserInterface
            {
                return $this->u instanceof \Symfony\Component\Security\Core\User\UserInterface ? $this->u : null;
            }
        }, new Request(), new Response(), 'shop');
    }
}
