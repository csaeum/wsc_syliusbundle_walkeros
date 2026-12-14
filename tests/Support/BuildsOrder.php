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

namespace WSC\SyliusWalkerOSBundle\Tests\Support;

use Doctrine\Common\Collections\ArrayCollection;
use Sylius\Component\Core\Model\AddressInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\CustomerInterface;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Model\PromotionCouponInterface;
use Sylius\Component\Core\Model\TaxonInterface;

trait BuildsOrder
{
    private function paidOrder(string $paymentState = 'paid', string $channelCode = 'WEB', ?string $customerIp = '203.0.113.7', ?string $localeCode = 'de_DE'): OrderInterface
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
        $coupon = $this->createStub(PromotionCouponInterface::class);
        $coupon->method('getCode')->willReturn('SOMMER10');
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn($channelCode);

        // Personal data the events must never carry (see PrivacyTest)
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getEmail')->willReturn(PersonalData::EMAIL);
        $customer->method('getFirstName')->willReturn(PersonalData::FIRST_NAME);
        $customer->method('getLastName')->willReturn(PersonalData::LAST_NAME);
        $customer->method('getPhoneNumber')->willReturn(PersonalData::PHONE);
        $address = $this->createStub(AddressInterface::class);
        $address->method('getFirstName')->willReturn(PersonalData::FIRST_NAME);
        $address->method('getLastName')->willReturn(PersonalData::LAST_NAME);
        $address->method('getStreet')->willReturn(PersonalData::STREET);
        $address->method('getCity')->willReturn(PersonalData::CITY);
        $address->method('getPostcode')->willReturn(PersonalData::POSTCODE);
        $address->method('getPhoneNumber')->willReturn(PersonalData::PHONE);
        $address->method('getCompany')->willReturn(PersonalData::COMPANY);

        $order = $this->createStub(OrderInterface::class);
        $order->method('getCustomer')->willReturn($customer);
        $order->method('getBillingAddress')->willReturn($address);
        $order->method('getShippingAddress')->willReturn($address);
        $order->method('getNotes')->willReturn(PersonalData::NOTE);
        $order->method('getId')->willReturn(42);
        $order->method('getChannel')->willReturn($channel);
        $order->method('getItems')->willReturn(new ArrayCollection([$item]));
        $order->method('getShipments')->willReturn(new ArrayCollection());
        $order->method('getPromotionCoupon')->willReturn($coupon);
        $order->method('getNumber')->willReturn('000000123');
        $order->method('getTotal')->willReturn(11990);
        $order->method('getTaxTotal')->willReturn(1914);
        $order->method('getShippingTotal')->willReturn(500);
        $order->method('getCurrencyCode')->willReturn('EUR');
        $order->method('getPaymentState')->willReturn($paymentState);
        $order->method('getCustomerIp')->willReturn($customerIp);
        $order->method('getLocaleCode')->willReturn($localeCode);

        return $order;
    }
}
