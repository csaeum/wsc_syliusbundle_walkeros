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

namespace WSC\SyliusWalkerOSBundle\Twig;

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Order\Context\CartContextInterface;
use Sylius\Component\Order\Context\CartNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * wsc_walkeros_checkout(): tag of the checkout page (order start, checkout step), taken from the
 * cart. It does nothing on other routes, so no cart is created for ordinary pages.
 * wsc_walkeros_order_complete(order): tag of the thank-you page.
 * wsc_walkeros_cart_view(cart): tag of the cart page.
 * Both are empty when the tagging is off for the channel.
 */
final class CheckoutExtension extends AbstractExtension
{
    /**
     * @param array<string, bool> $events
     */
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly RequestStack $requestStack,
        private readonly CartContextInterface $cartContext,
        private readonly CheckoutTagger $tagger,
        private readonly array $events,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wsc_walkeros_checkout', $this->checkout(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_walkeros_order_complete', $this->orderComplete(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_walkeros_cart_view', $this->cartView(...), ['is_safe' => ['html']]),
        ];
    }

    public function checkout(): string
    {
        $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route');
        if (!\is_string($route) || !str_starts_with($route, 'sylius_shop_checkout_') || !$this->enabled()) {
            return '';
        }

        try {
            $cart = $this->cartContext->getCart();
        } catch (CartNotFoundException) {
            return '';
        }

        return $cart instanceof OrderInterface ? $this->tagger->forRoute($route, $cart, $this->events) : '';
    }

    public function orderComplete(mixed $order): string
    {
        if (!$order instanceof OrderInterface || !$this->enabled()) {
            return '';
        }

        return $this->tagger->orderComplete($order, $this->events);
    }

    public function cartView(mixed $cart): string
    {
        if (!$cart instanceof OrderInterface || !$this->enabled()) {
            return '';
        }

        return $this->tagger->cartView($cart, $this->events);
    }

    private function enabled(): bool
    {
        try {
            $code = $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            $code = null;
        }

        return $this->switch->isEnabled($code);
    }
}
