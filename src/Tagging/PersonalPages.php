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
 * Pages that carry something personal in the address or in the content: a token that opens an
 * account or an order (password reset, e-mail verification, registration after checkout, order by
 * token, payment retry), an order number, or the customer account itself. walker.js sends the
 * path of every page in "page view", so these pages get no loader and no markup at all.
 *
 * Decided by the name of the route, never by the address.
 */
final class PersonalPages
{
    private const ROUTES = [
        'sylius_shop_password_reset',
        'sylius_shop_user_verification',
        'sylius_shop_register_after_checkout',
        'sylius_shop_order_show',
        'sylius_shop_order_pay',
    ];

    private const PREFIXES = [
        'sylius_shop_account_',
    ];

    public function matches(?string $route): bool
    {
        if (null === $route) {
            return false;
        }
        if (\in_array($route, self::ROUTES, true)) {
            return true;
        }
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($route, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
