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

namespace WSC\SyliusWalkerOSBundle\Tagging;

/**
 * The globals of a shop page (data-elbglobals, see docs/events.md): channel, language, currency and
 * page type. walker.js adds them to every event of the page. Nothing personal goes in here.
 *
 * The page type comes from the route, one per page, same idea as "pagetype" in the Sulu bundle:
 * home, category, product, cart, checkout, thankyou, account, other.
 */
final class GlobalsTagger
{
    public function __construct(private readonly AttributeBuilder $attributes)
    {
    }

    /**
     * The element that carries the globals, or '' when there is nothing to say.
     */
    public function forPage(?string $route, ?string $channel, ?string $language, ?string $currency): string
    {
        $attribute = $this->attributes->globals([
            'channel' => $channel,
            'language' => $language,
            'currency' => $currency,
            'pagetype' => $this->pageType($route),
        ]);

        return '' === $attribute ? '' : '<div hidden ' . $attribute . '></div>';
    }

    public function pageType(?string $route): string
    {
        return match (true) {
            null === $route => 'other',
            'sylius_shop_homepage' === $route => 'home',
            'sylius_shop_product_index' === $route => 'category',
            'sylius_shop_product_show' === $route => 'product',
            'sylius_shop_cart_summary' === $route => 'cart',
            'sylius_shop_order_thank_you' === $route => 'thankyou',
            'sylius_shop_order_pay' === $route, str_starts_with($route, 'sylius_shop_checkout_') => 'checkout',
            \in_array($route, ['sylius_shop_login', 'sylius_shop_login_check', 'sylius_shop_register', 'sylius_shop_register_after_checkout', 'sylius_shop_register_thank_you', 'sylius_shop_order_show'], true),
            str_starts_with($route, 'sylius_shop_account_') => 'account',
            default => 'other',
        };
    }
}
