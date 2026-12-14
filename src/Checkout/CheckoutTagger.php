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

namespace WSC\SyliusWalkerOSBundle\Checkout;

use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

/**
 * Markup for the checkout events of the catalog (docs/events.md in wsc_sulubundle_walkeros):
 *
 *  - order start     (entity order, action start)     page "address"
 *  - checkout step   (entity checkout, action step)   step "shipping" when the payment page loads,
 *                                                     step "payment" when the summary page loads
 *  - order complete  (entity order, action complete)  thank-you page, once per order
 *
 * The step names the information that was just given: GA4 add_shipping_info belongs after the
 * shipping method was chosen, not when the choice is shown. Amounts are decimal, gross, in units
 * (Sylius counts cents). Nothing personal goes out: no names, addresses, e-mail, coupon text.
 * Items are nested "product" entities, so walker.js sends them with the event.
 */
final class CheckoutTagger
{
    public const EVENT_ORDER_START = 'order_start';
    public const EVENT_CHECKOUT_STEP = 'checkout_step';
    public const EVENT_ORDER_COMPLETE = 'order_complete';
    public const EVENT_CART_VIEW = 'cart_view';

    public function __construct(
        private readonly AttributeBuilder $attributes,
        private readonly string $orderIdPrefix = 'SO-',
    ) {
    }

    /**
     * The tag for a checkout page, or '' for a route without an event or an empty order.
     *
     * @param array<string, bool> $events switch per event, a missing key counts as on
     */
    public function forRoute(string $route, OrderInterface $order, array $events = []): string
    {
        [$key, $entity, $action, $extra] = match ($route) {
            'sylius_shop_checkout_address' => [self::EVENT_ORDER_START, 'order', 'load:start', []],
            'sylius_shop_checkout_select_payment' => [self::EVENT_CHECKOUT_STEP, 'checkout', 'load:step', ['step' => 'shipping', 'method' => $this->shippingMethod($order)]],
            'sylius_shop_checkout_complete' => [self::EVENT_CHECKOUT_STEP, 'checkout', 'load:step', ['step' => 'payment', 'method' => $this->paymentMethod($order)]],
            default => [null, '', '', []],
        };
        if (null === $key || !($events[$key] ?? true) || $order->getItems()->isEmpty()) {
            return '';
        }

        return $this->element($entity, $action, $extra + $this->totals($order), $order);
    }

    /**
     * Thank-you page. The caller makes sure it is rendered once per order.
     *
     * @param array<string, bool> $events
     */
    public function orderComplete(OrderInterface $order, array $events = []): string
    {
        if (!($events[self::EVENT_ORDER_COMPLETE] ?? true) || $order->getItems()->isEmpty()) {
            return '';
        }

        return $this->element('order', 'load:complete', $this->orderData($order), $order);
    }

    /**
     * Cart page: event "cart view" with the items as nested products, same fields as in the Sulu bundle.
     *
     * @param array<string, bool> $events
     */
    public function cartView(OrderInterface $cart, array $events = []): string
    {
        if (!($events[self::EVENT_CART_VIEW] ?? true) || $cart->getItems()->isEmpty()) {
            return '';
        }

        return $this->element('cart', 'load:view', $this->totals($cart), $cart);
    }

    /**
     * Fields of the event "order complete", the same for the thank-you page and the server event.
     *
     * @return array<string, mixed>
     */
    public function orderData(OrderInterface $order): array
    {
        return [
            'id' => $this->orderId($order),
            'value' => $this->units($order->getTotal()),
            'tax' => $this->units($order->getTaxTotal()),
            'shipping' => $this->units($order->getShippingTotal()),
            'currency' => $order->getCurrencyCode(),
            'coupon' => $order->getPromotionCoupon()?->getCode(),
        ];
    }

    /**
     * One entry per order item with the fields of the entity "product".
     *
     * @return list<array<string, mixed>>
     */
    public function products(OrderInterface $order): array
    {
        $products = [];
        foreach ($order->getItems() as $item) {
            $products[] = $this->product($item);
        }

        return $products;
    }

    /**
     * The order id for walkerOS and the server event. The prefix makes sure it holds a non-digit
     * character: walker.js turns pure digits into a number and "000000123" would become 123.
     */
    public function orderId(OrderInterface $order): string
    {
        return $this->orderIdPrefix . (string) $order->getNumber();
    }

    /**
     * @param array<string, mixed> $data
     */
    private function element(string $entity, string $action, array $data, OrderInterface $order): string
    {
        $html = '<div hidden ' . $this->attributes->entity($entity, $data, $action) . '>';
        foreach ($order->getItems() as $item) {
            $html .= '<span ' . $this->attributes->entity('product', $this->product($item)) . '></span>';
        }

        return $html . '</div>';
    }

    /**
     * @return array<string, mixed>
     */
    private function totals(OrderInterface $order): array
    {
        return ['value' => $this->units($order->getTotal()), 'currency' => $order->getCurrencyCode()];
    }

    /**
     * The fields of the entity "product" for one order item (unit price gross, with discounts).
     *
     * @return array<string, mixed>
     */
    public function product(OrderItemInterface $item): array
    {
        $product = $item->getProduct();
        $quantity = max(1, $item->getQuantity());

        return [
            'id' => $product?->getCode(),
            'name' => $item->getProductName() ?? $product?->getName(),
            // gross unit price: item total includes tax and discounts
            'price' => $this->units((int) round($item->getTotal() / $quantity)),
            'variant' => $item->getVariant()?->getCode(),
            'category' => $product?->getMainTaxon()?->getName(),
            'quantity' => $item->getQuantity(),
        ];
    }

    private function shippingMethod(OrderInterface $order): ?string
    {
        $shipment = $order->getShipments()->first();

        return false === $shipment ? null : $shipment->getMethod()?->getCode();
    }

    private function paymentMethod(OrderInterface $order): ?string
    {
        return $order->getLastPayment()?->getMethod()?->getCode();
    }

    private function units(int $cents): float
    {
        return round($cents / 100, 2);
    }
}
