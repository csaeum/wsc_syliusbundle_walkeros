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

namespace WSC\SyliusWalkerOSBundle\Tests\Twig;

use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use WSC\SyliusWalkerOSBundle\Account\AccountTagger;
use WSC\SyliusWalkerOSBundle\Cart\PendingEvents;
use WSC\SyliusWalkerOSBundle\Catalog\CatalogTagger;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Twig\PendingExtension;

final class PendingExtensionTest extends TestCase
{
    private PendingEvents $pending;

    public function testFunctionIsRegistered(): void
    {
        $names = array_map(static fn ($f) => $f->getName(), $this->extension()->getFunctions());

        self::assertSame(['wsc_walkeros_pending'], $names);
    }

    public function testQueuedActionsBecomeMarkersOnceOnTheNextPage(): void
    {
        $extension = $this->extension();
        $this->pending->add('add', ['id' => 'A', 'name' => 'T-Shirt', 'quantity' => 2]);
        $this->pending->add('remove', ['id' => 'B', 'quantity' => 1]);

        $html = $extension->pending();

        self::assertStringContainsString('<div hidden data-elb="product" data-elb-product="id:A;name:T-Shirt;quantity:2" data-elbaction="load:add"></div>', $html);
        self::assertStringContainsString('data-elbaction="load:remove"', $html);
        self::assertSame('', $extension->pending());
    }

    public function testAccountEventsBecomeUserMarkers(): void
    {
        $extension = $this->extension();
        $this->pending->add('login', ['method' => 'password']);
        $this->pending->add('signup', ['method' => 'password']);
        $this->pending->add('data', ['email' => 'abc']);

        $html = $extension->pending();

        self::assertStringContainsString('<div hidden data-elb="user" data-elb-user="method:password" data-elbaction="load:login"></div>', $html);
        self::assertStringContainsString('data-elbaction="load:signup"', $html);
        self::assertStringContainsString('<div hidden data-elb="user" data-elb-user="email:abc" data-elbaction="load:data"></div>', $html);
    }

    public function testWithoutConsentTheQueueIsEmptiedAndNothingIsShown(): void
    {
        $extension = $this->extension(consent: false);
        $this->pending->add('add', ['id' => 'A']);

        self::assertSame('', $extension->pending());
        self::assertSame([], $this->pending->take());
    }

    public function testTaggingOffShowsNothing(): void
    {
        $extension = $this->extension(enabled: false);
        $this->pending->add('add', ['id' => 'A']);

        self::assertSame('', $extension->pending());
    }

    public function testPersonalPagesKeepTheQueueForTheNextPage(): void
    {
        $extension = $this->extension(route: 'sylius_shop_account_dashboard');
        $this->pending->add('add', ['id' => 'A']);

        self::assertSame('', $extension->pending());
        self::assertCount(1, $this->pending->take());
    }

    private function extension(bool $enabled = true, bool $consent = true, string $route = 'sylius_shop_cart_summary'): PendingExtension
    {
        $request = new Request();
        $request->attributes->set('_route', $route);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);

        $store = new HandoverStore($stack);
        $store->save(new HandoverToken($consent, false, null, 4102444800));
        $this->pending = new PendingEvents($stack, new MockClock('2026-12-05 12:00:00'));

        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);

        return new PendingExtension(
            new TaggingSwitch($enabled, []),
            $channelContext,
            $stack,
            $store,
            $this->pending,
            new PersonalPages(),
            new CatalogTagger(new AttributeBuilder()),
            new AccountTagger(new AttributeBuilder()),
        );
    }
}
