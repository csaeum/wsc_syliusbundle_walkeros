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
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\GlobalsTagger;

final class GlobalsTaggerTest extends TestCase
{
    public function testGlobalsAttributeHoldsThePairs(): void
    {
        self::assertSame(
            'data-elbglobals="channel:WEB;currency:EUR"',
            (new AttributeBuilder())->globals(['channel' => 'WEB', 'language' => null, 'currency' => 'EUR']),
        );
    }

    public function testGlobalsAttributeIsEmptyWithoutPairs(): void
    {
        self::assertSame('', (new AttributeBuilder())->globals([]));
        self::assertSame('', (new AttributeBuilder())->globals(['channel' => null]));
    }

    public function testGlobalsAttributeProtectsValues(): void
    {
        $html = (new AttributeBuilder())->globals(['channel' => 'a;b"c']);

        self::assertSame('data-elbglobals="channel:a\;b&quot;c"', $html);
    }

    public function testPageCarriesChannelLanguageCurrencyAndPageType(): void
    {
        $html = $this->tagger()->forPage('sylius_shop_checkout_address', 'WEB', 'en_US', 'USD');

        self::assertSame('<div hidden data-elbglobals="channel:WEB;language:en_US;currency:USD;pagetype:checkout"></div>', $html);
    }

    public function testMissingContextsLeaveTheirKeyOut(): void
    {
        $html = $this->tagger()->forPage('sylius_shop_homepage', null, null, null);

        self::assertSame('<div hidden data-elbglobals="pagetype:home"></div>', $html);
    }

    #[DataProvider('routes')]
    public function testPageTypeFollowsTheRoute(?string $route, string $expected): void
    {
        self::assertSame($expected, $this->tagger()->pageType($route));
    }

    /**
     * @return iterable<string, array{0: ?string, 1: string}>
     */
    public static function routes(): iterable
    {
        yield 'no route' => [null, 'other'];
        yield 'home' => ['sylius_shop_homepage', 'home'];
        yield 'category' => ['sylius_shop_product_index', 'category'];
        yield 'product' => ['sylius_shop_product_show', 'product'];
        yield 'cart' => ['sylius_shop_cart_summary', 'cart'];
        yield 'address' => ['sylius_shop_checkout_address', 'checkout'];
        yield 'shipping' => ['sylius_shop_checkout_select_shipping', 'checkout'];
        yield 'payment' => ['sylius_shop_checkout_select_payment', 'checkout'];
        yield 'summary' => ['sylius_shop_checkout_complete', 'checkout'];
        yield 'pay again' => ['sylius_shop_order_pay', 'checkout'];
        yield 'thank you' => ['sylius_shop_order_thank_you', 'thankyou'];
        yield 'login' => ['sylius_shop_login', 'account'];
        yield 'dashboard' => ['sylius_shop_account_dashboard', 'account'];
        yield 'order of the account' => ['sylius_shop_order_show', 'account'];
        yield 'unknown' => ['app_something', 'other'];
    }

    private function tagger(): GlobalsTagger
    {
        return new GlobalsTagger(new AttributeBuilder());
    }
}
