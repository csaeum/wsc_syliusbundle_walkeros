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

namespace WSC\SyliusWalkerOSBundle\Tests\Cart;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Bundle\OrderBundle\Controller\AddToCartCommandInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Calculator\ProductVariantPricesCalculatorInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\EventDispatcher\GenericEvent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use WSC\SyliusWalkerOSBundle\Cart\CartEventListener;
use WSC\SyliusWalkerOSBundle\Cart\PendingEvents;
use WSC\SyliusWalkerOSBundle\Catalog\ProductData;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

final class CartEventListenerTest extends TestCase
{
    private PendingEvents $pending;
    private HandoverStore $store;

    public function testAddIsQueuedWithTheChosenVariantAndQuantity(): void
    {
        $listener = $this->listener();
        $listener->onItemAdd(new GenericEvent($this->command(3)));

        self::assertSame(
            [['action' => 'add', 'product' => ['id' => 'TSHIRT-001', 'name' => 'T-Shirt', 'price' => 19.9, 'variant' => 'TSHIRT-001-L', 'category' => null, 'quantity' => 3]]],
            $this->pending->take(),
        );
    }

    public function testRemoveIsQueuedWithTheLine(): void
    {
        $listener = $this->listener();
        $listener->onItemRemove(new GenericEvent($this->item(2)));

        $events = $this->pending->take();
        self::assertSame('remove', $events[0]['action']);
        self::assertSame('TSHIRT-001', $events[0]['product']['id']);
        self::assertSame(2, $events[0]['product']['quantity']);
    }

    public function testWithoutConsentNothingIsQueued(): void
    {
        $listener = $this->listener(consent: false);
        $listener->onItemAdd(new GenericEvent($this->command(1)));
        $listener->onItemRemove(new GenericEvent($this->item(1)));

        self::assertSame([], $this->pending->take());
    }

    public function testWithoutAHandoverNothingIsQueued(): void
    {
        $listener = $this->listener(handover: false);
        $listener->onItemAdd(new GenericEvent($this->command(1)));

        self::assertSame([], $this->pending->take());
    }

    public function testTaggingOrEventOffQueuesNothing(): void
    {
        $this->listener(enabled: false)->onItemAdd(new GenericEvent($this->command(1)));
        $this->listener(events: ['product_add' => false])->onItemAdd(new GenericEvent($this->command(1)));
        $this->listener(events: ['product_remove' => false])->onItemRemove(new GenericEvent($this->item(1)));

        self::assertSame([], $this->pending->take());
    }

    public function testOtherSubjectsAreIgnored(): void
    {
        $listener = $this->listener();
        $listener->onItemAdd(new GenericEvent('x'));
        $listener->onItemRemove(new GenericEvent(null));

        self::assertSame([], $this->pending->take());
    }

    public function testAFailureNeverStopsTheCart(): void
    {
        $command = $this->createStub(AddToCartCommandInterface::class);
        $command->method('getCartItem')->willThrowException(new \RuntimeException('broken'));

        $this->listener()->onItemAdd(new GenericEvent($command));

        self::assertSame([], $this->pending->take());
    }

    /**
     * @param array<string, bool> $events
     */
    private function listener(bool $enabled = true, bool $consent = true, bool $handover = true, array $events = []): CartEventListener
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);

        $this->store = new HandoverStore($stack);
        if ($handover) {
            $this->store->save(new HandoverToken($consent, false, null, 4102444800));
        }
        $this->pending = new PendingEvents($stack, new MockClock('2026-12-05 12:00:00'));

        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);
        $prices = $this->createStub(ProductVariantPricesCalculatorInterface::class);
        $prices->method('calculate')->willReturn(1990);

        return new CartEventListener(
            new TaggingSwitch($enabled, []),
            $channelContext,
            $this->store,
            $this->pending,
            new ProductData($prices),
            new CheckoutTagger(new AttributeBuilder(), 'SO-'),
            new NullLogger(),
            $events,
        );
    }

    private function command(int $quantity): AddToCartCommandInterface
    {
        $command = $this->createStub(AddToCartCommandInterface::class);
        $command->method('getCartItem')->willReturn($this->item($quantity));

        return $command;
    }

    private function item(int $quantity): OrderItemInterface
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getCode')->willReturn('TSHIRT-001');
        $product->method('getName')->willReturn('T-Shirt');
        $variant = $this->createStub(ProductVariantInterface::class);
        $variant->method('getCode')->willReturn('TSHIRT-001-L');
        $variant->method('getProduct')->willReturn($product);
        $item = $this->createStub(OrderItemInterface::class);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getProduct')->willReturn($product);
        $item->method('getProductName')->willReturn('T-Shirt');
        $item->method('getQuantity')->willReturn($quantity);
        $item->method('getTotal')->willReturn(1990 * $quantity);

        return $item;
    }
}
