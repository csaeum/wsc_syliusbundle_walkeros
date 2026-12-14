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

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Order\Context\CartContextInterface;
use Sylius\Component\Order\Context\CartNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Twig\CheckoutExtension;

final class CheckoutExtensionTest extends TestCase
{
    public function testFunctionsAreRegisteredAsSafeHtml(): void
    {
        $names = array_map(static fn ($f) => $f->getName(), $this->extension('sylius_shop_checkout_address')->getFunctions());

        self::assertSame(['wsc_walkeros_checkout', 'wsc_walkeros_order_complete', 'wsc_walkeros_cart_view'], $names);
    }

    public function testCheckoutPageGetsTheTag(): void
    {
        self::assertStringContainsString('data-elbaction="load:start"', $this->extension('sylius_shop_checkout_address')->checkout());
    }

    public function testOtherRoutesNeverTouchTheCart(): void
    {
        $cart = $this->createMock(CartContextInterface::class);
        $cart->expects(self::never())->method('getCart');

        self::assertSame('', $this->extension('sylius_shop_homepage', true, $cart)->checkout());
        self::assertSame('', $this->extension(null, true, $cart)->checkout());
    }

    public function testTaggingOffGivesNothing(): void
    {
        self::assertSame('', $this->extension('sylius_shop_checkout_address', false)->checkout());
        self::assertSame('', $this->extension('sylius_shop_order_thank_you', false)->orderComplete($this->order()));
    }

    public function testMissingCartGivesNothing(): void
    {
        $cart = $this->createStub(CartContextInterface::class);
        $cart->method('getCart')->willThrowException(new CartNotFoundException());

        self::assertSame('', $this->extension('sylius_shop_checkout_address', true, $cart)->checkout());
    }

    public function testThankYouPageGetsTheCompleteTag(): void
    {
        self::assertStringContainsString('data-elbaction="load:complete"', $this->extension('sylius_shop_order_thank_you')->orderComplete($this->order()));
    }

    public function testCartPageGetsTheCartViewTag(): void
    {
        self::assertStringContainsString('data-elb="cart"', $this->extension('sylius_shop_cart_summary')->cartView($this->order()));
        self::assertSame('', $this->extension('sylius_shop_cart_summary', false)->cartView($this->order()));
        self::assertSame('', $this->extension('sylius_shop_cart_summary')->cartView(null));
    }

    public function testSomethingThatIsNoOrderGivesNothing(): void
    {
        self::assertSame('', $this->extension('sylius_shop_order_thank_you')->orderComplete(null));
        self::assertSame('', $this->extension('sylius_shop_order_thank_you')->orderComplete('x'));
    }

    private function extension(?string $route, bool $enabled = true, ?CartContextInterface $cartContext = null): CheckoutExtension
    {
        $request = new Request();
        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }
        $stack = new RequestStack();
        $stack->push($request);

        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);

        if (null === $cartContext) {
            $cartContext = $this->createStub(CartContextInterface::class);
            $cartContext->method('getCart')->willReturn($this->order());
        }

        return new CheckoutExtension(
            new TaggingSwitch($enabled, []),
            $channelContext,
            $stack,
            $cartContext,
            new CheckoutTagger(new AttributeBuilder(), 'SO-'),
            [],
        );
    }

    private function order(): OrderInterface
    {
        $order = $this->createStub(OrderInterface::class);
        $order->method('getItems')->willReturn(new ArrayCollection([$this->createStub(OrderItemInterface::class)]));
        $order->method('getShipments')->willReturn(new ArrayCollection());
        $order->method('getNumber')->willReturn('000000001');
        $order->method('getCurrencyCode')->willReturn('EUR');

        return $order;
    }
}
