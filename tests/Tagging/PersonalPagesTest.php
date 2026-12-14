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

namespace WSC\SyliusWalkerOSBundle\Tests\Tagging;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;

final class PersonalPagesTest extends TestCase
{
    #[DataProvider('routes')]
    public function testMatchesByRouteName(?string $route, bool $expected): void
    {
        self::assertSame($expected, (new PersonalPages())->matches($route));
    }

    /**
     * @return iterable<string, array{0: ?string, 1: bool}>
     */
    public static function routes(): iterable
    {
        yield 'no route' => [null, false];
        yield 'password reset token' => ['sylius_shop_password_reset', true];
        yield 'verification token' => ['sylius_shop_user_verification', true];
        yield 'registration after checkout' => ['sylius_shop_register_after_checkout', true];
        yield 'order by token' => ['sylius_shop_order_show', true];
        yield 'payment retry' => ['sylius_shop_order_pay', true];
        yield 'account dashboard' => ['sylius_shop_account_dashboard', true];
        yield 'account order' => ['sylius_shop_account_order_show', true];
        yield 'home' => ['sylius_shop_homepage', false];
        yield 'cart' => ['sylius_shop_cart_summary', false];
        yield 'checkout address' => ['sylius_shop_checkout_address', false];
        yield 'thank you without token' => ['sylius_shop_order_thank_you', false];
        yield 'login' => ['sylius_shop_login', false];
        yield 'request password reset (form)' => ['sylius_shop_request_password_reset_token', false];
    }
}
