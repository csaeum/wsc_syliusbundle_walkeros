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

namespace WSC\SyliusWalkerOSBundle\Tests\Checkout;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Core\Model\PaymentInterface;
use Sylius\Component\Core\Model\PaymentMethodInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Model\PromotionCouponInterface;
use Sylius\Component\Core\Model\ShipmentInterface;
use Sylius\Component\Core\Model\ShippingMethodInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

final class CheckoutTaggerTest extends TestCase
{
    public function testOrderStartOnTheAddressPage(): void
    {
        $html = $this->tagger()->forRoute('sylius_shop_checkout_address', $this->order());

        self::assertStringStartsWith('<div hidden data-elb="order" data-elb-order="value:119.9;currency:EUR" data-elbaction="load:start">', $html);
        self::assertStringContainsString('<span data-elb="product" data-elb-product="id:TSHIRT-001;name:T-Shirt;price:39.97;variant:TSHIRT-001-M;category:Shirts;quantity:3"></span>', $html);
        self::assertStringEndsWith('</div>', $html);
    }

    public function testShippingStepComesWhenThePaymentPageLoads(): void
    {
        $html = $this->tagger()->forRoute('sylius_shop_checkout_select_payment', $this->order());

        self::assertStringContainsString('data-elb="checkout" data-elb-checkout="step:shipping;method:dhl;value:119.9;currency:EUR" data-elbaction="load:step"', $html);
    }

    public function testPaymentStepComesWhenTheSummaryLoads(): void
    {
        $html = $this->tagger()->forRoute('sylius_shop_checkout_complete', $this->order());

        self::assertStringContainsString('data-elb-checkout="step:payment;method:stripe;value:119.9;currency:EUR"', $html);
    }

    public function testNoEventOnTheShippingChoicePageOrOtherRoutes(): void
    {
        self::assertSame('', $this->tagger()->forRoute('sylius_shop_checkout_select_shipping', $this->order()));
        self::assertSame('', $this->tagger()->forRoute('sylius_shop_homepage', $this->order()));
    }

    public function testSingleEventsCanBeSwitchedOff(): void
    {
        self::assertSame('', $this->tagger()->forRoute('sylius_shop_checkout_address', $this->order(), ['order_start' => false]));
        self::assertNotSame('', $this->tagger()->forRoute('sylius_shop_checkout_address', $this->order(), ['checkout_step' => false]));
        self::assertSame('', $this->tagger()->forRoute('sylius_shop_checkout_complete', $this->order(), ['checkout_step' => false]));
    }

    public function testEmptyOrderGivesNothing(): void
    {
        self::assertSame('', $this->tagger()->forRoute('sylius_shop_checkout_address', $this->order(items: false)));
        self::assertSame('', $this->tagger()->orderComplete($this->order(items: false)));
    }

    public function testOrderCompleteCarriesIdTotalsAndCouponCode(): void
    {
        $html = $this->tagger()->orderComplete($this->order());

        self::assertStringContainsString('data-elb="order" data-elb-order="id:SO-000000123;value:119.9;tax:19.14;shipping:5;currency:EUR;coupon:SOMMER10" data-elbaction="load:complete"', $html);
        self::assertStringContainsString('data-elb-product="id:TSHIRT-001;', $html);
    }

    public function testOrderIdAlwaysContainsANonDigit(): void
    {
        self::assertSame('SO-000000123', $this->tagger()->orderId($this->order()));
        self::assertSame(1, preg_match('/\D/', $this->tagger()->orderId($this->order())));
    }

    public function testOrderCompleteCanBeSwitchedOff(): void
    {
        self::assertSame('', $this->tagger()->orderComplete($this->order(), ['order_complete' => false]));
    }

    public function testCartViewCarriesTotalsAndTheItems(): void
    {
        $html = $this->tagger()->cartView($this->order());

        self::assertStringStartsWith('<div hidden data-elb="cart" data-elb-cart="value:119.9;currency:EUR" data-elbaction="load:view">', $html);
        self::assertStringContainsString('<span data-elb="product" data-elb-product="id:TSHIRT-001;name:T-Shirt;price:39.97;variant:TSHIRT-001-M;category:Shirts;quantity:3"></span>', $html);
    }

    public function testCartViewIsEmptyForAnEmptyCartOrWhenSwitchedOff(): void
    {
        self::assertSame('', $this->tagger()->cartView($this->order(false)));
        self::assertSame('', $this->tagger()->cartView($this->order(), ['cart_view' => false]));
    }

    public function testNoPersonalDataInTheMarkup(): void
    {
        $html = $this->tagger()->orderComplete($this->order()) . $this->tagger()->forRoute('sylius_shop_checkout_complete', $this->order());

        self::assertStringNotContainsString('@', $html);
        self::assertStringNotContainsString('Max', $html);
    }

    private function tagger(): CheckoutTagger
    {
        return new CheckoutTagger(new AttributeBuilder(), 'SO-');
    }

    private function order(bool $items = true): OrderInterface
    {
        $taxon = $this->createStub(TaxonInterface::class);
        $taxon->method('getName')->willReturn('Shirts');
        $product = $this->createStub(ProductInterface::class);
        $product->method('getCode')->willReturn('TSHIRT-001');
        $product->method('getName')->willReturn('T-Shirt');
        $product->method('getMainTaxon')->willReturn($taxon);
        $variant = $this->createStub(ProductVariantInterface::class);
        $variant->method('getCode')->willReturn('TSHIRT-001-M');
        $item = $this->createStub(OrderItemInterface::class);
        $item->method('getProduct')->willReturn($product);
        $item->method('getVariant')->willReturn($variant);
        $item->method('getProductName')->willReturn('T-Shirt');
        $item->method('getQuantity')->willReturn(3);
        $item->method('getTotal')->willReturn(11991);

        $shippingMethod = $this->createStub(ShippingMethodInterface::class);
        $shippingMethod->method('getCode')->willReturn('dhl');
        $shipment = $this->createStub(ShipmentInterface::class);
        $shipment->method('getMethod')->willReturn($shippingMethod);

        $paymentMethod = $this->createStub(PaymentMethodInterface::class);
        $paymentMethod->method('getCode')->willReturn('stripe');
        $payment = $this->createStub(PaymentInterface::class);
        $payment->method('getMethod')->willReturn($paymentMethod);

        $coupon = $this->createStub(PromotionCouponInterface::class);
        $coupon->method('getCode')->willReturn('SOMMER10');

        $order = $this->createStub(OrderInterface::class);
        $order->method('getItems')->willReturn(new ArrayCollection($items ? [$item] : []));
        $order->method('getShipments')->willReturn(new ArrayCollection([$shipment]));
        $order->method('getLastPayment')->willReturn($payment);
        $order->method('getPromotionCoupon')->willReturn($coupon);
        $order->method('getNumber')->willReturn('000000123');
        $order->method('getTotal')->willReturn(11990);
        $order->method('getTaxTotal')->willReturn(1914);
        $order->method('getShippingTotal')->willReturn(500);
        $order->method('getCurrencyCode')->willReturn('EUR');

        return $order;
    }
}
