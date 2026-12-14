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

namespace WSC\SyliusWalkerOSBundle\Tests\Server;

use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Server\OrderContext;
use WSC\SyliusWalkerOSBundle\Server\ServerEventBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;

final class ServerEventBuilderTest extends TestCase
{
    use BuildsOrder;

    public function testEventCarriesTheSameIdAndValuesAsTheBrowserEvent(): void
    {
        $event = $this->builder()->build($this->paidOrder(), new OrderContext(42, true, true, 'dev123', 'fb.1.1.2', 'fb.1.1.3', 'epik1', 100), ['meta_server' => true, 'pinterest_server' => false], 1700000000);

        self::assertSame('order complete', $event['name']);
        self::assertSame(['id' => 'SO-000000123', 'value' => 119.9, 'tax' => 19.14, 'shipping' => 5.0, 'currency' => 'EUR', 'coupon' => 'SOMMER10'], $event['data']);
        self::assertSame('product', $event['nested'][0]['entity']);
        self::assertSame('TSHIRT-001', $event['nested'][0]['data']['id']);
        self::assertSame(3, $event['nested'][0]['data']['quantity']);
        self::assertSame(1700000000000, $event['timestamp']);
        self::assertSame('server', $event['source']['type']);
    }

    public function testMarketingConsentSetsTheServerKeysAndClickCookies(): void
    {
        $event = $this->builder()->build($this->paidOrder(), new OrderContext(42, true, true, 'dev123', 'fb.1.1.2', 'fb.1.1.3', 'epik1', 100, null, 'Mozilla/5.0 Test'), ['meta_server' => true, 'pinterest_server' => true], 1);

        self::assertSame(['analytics' => true, 'marketing' => true, 'ga4' => false, 'meta' => false, 'pinterest' => false, 'metaServer' => true, 'pinterestServer' => true], $event['consent']);
        self::assertEquals((object) ['device' => 'dev123', 'ip' => '203.0.113.7', 'userAgent' => 'Mozilla/5.0 Test', 'language' => 'de-DE', 'fbp' => 'fb.1.1.2', 'fbc' => 'fb.1.1.3', 'epik' => 'epik1'], $event['user']);
    }

    public function testLanguageComesFromTheShopLocaleAndOnlyWithMatchingData(): void
    {
        $context = new OrderContext(42, true, false, 'dev123', null, null, null, 100, null, 'Mozilla/5.0 Test');

        self::assertSame('en-US', $this->builder()->build($this->paidOrder(localeCode: 'en_US'), $context, [], 1)['user']->language);
        self::assertObjectNotHasProperty('language', $this->builder()->build($this->paidOrder(localeCode: 'broken;'), $context, [], 1)['user']);
        self::assertObjectNotHasProperty('language', $this->builder()->build($this->paidOrder(localeCode: null), $context, [], 1)['user']);
        self::assertObjectNotHasProperty('language', $this->builder()->build($this->paidOrder(), new OrderContext(42, false, false, 'dev123', null, null, null, 100), [], 1)['user']);
    }

    public function testAnalyticsOnlyHasNoServerKeysNoClickCookiesButIpAndBrowserString(): void
    {
        $event = $this->builder()->build($this->paidOrder(), new OrderContext(42, true, false, 'dev123', 'fb.1.1.2', null, null, 100, null, 'Mozilla/5.0 Test'), ['meta_server' => true, 'pinterest_server' => true], 1);

        self::assertFalse($event['consent']['metaServer']);
        self::assertFalse($event['consent']['pinterestServer']);
        self::assertEquals((object) ['device' => 'dev123', 'ip' => '203.0.113.7', 'userAgent' => 'Mozilla/5.0 Test', 'language' => 'de-DE'], $event['user'], 'analytics consent sends IP and browser string for Matomo, but no click cookies');
    }

    public function testIpAndBrowserStringNeedAnalyticsOrTheServerPathOfMetaOrPinterest(): void
    {
        $context = new OrderContext(42, false, true, 'dev123', null, null, null, 100, null, 'Mozilla/5.0 Test');

        $off = $this->builder()->build($this->paidOrder(), $context, ['meta_server' => false, 'pinterest_server' => false], 1);
        $pinterest = $this->builder()->build($this->paidOrder(), $context, ['meta_server' => false, 'pinterest_server' => true], 1);

        self::assertEquals((object) ['device' => 'dev123'], $off['user']);
        self::assertEquals((object) ['device' => 'dev123', 'ip' => '203.0.113.7', 'userAgent' => 'Mozilla/5.0 Test', 'language' => 'de-DE'], $pinterest['user']);
    }

    public function testNoIpOrAnInvalidOneLeavesItOut(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100, null, null);

        $none = $this->builder()->build($this->paidOrder(customerIp: null), $context, ['meta_server' => true], 1);
        $invalid = $this->builder()->build($this->paidOrder(customerIp: 'not an ip'), $context, ['meta_server' => true], 1);

        self::assertEquals((object) ['language' => 'de-DE'], $none['user']);
        self::assertEquals((object) ['language' => 'de-DE'], $invalid['user']);
    }

    public function testEmptyRecordsAreJsonObjects(): void
    {
        $json = json_encode($this->builder()->build($this->paidOrder(), new OrderContext(42, false, false, null, null, null, null, 100), [], 1), JSON_THROW_ON_ERROR);

        self::assertStringContainsString('"user":{}', $json);
        self::assertStringContainsString('"context":{}', $json);
        self::assertStringContainsString('"globals":{}', $json);
    }

    public function testNoPersonalDataInTheEvent(): void
    {
        $json = json_encode($this->builder()->build($this->paidOrder(), new OrderContext(42, true, true, 'dev123', null, null, null, 100), [], 1), JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('@', $json);
    }

    private function builder(): ServerEventBuilder
    {
        return new ServerEventBuilder(new CheckoutTagger(new AttributeBuilder(), 'SO-'));
    }
}
