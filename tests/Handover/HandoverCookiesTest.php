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

namespace WSC\SyliusWalkerOSBundle\Tests\Handover;

use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Handover\HandoverCookies;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;

final class HandoverCookiesTest extends TestCase
{
    public function testConsentValueEncodesBothCategories(): void
    {
        self::assertSame('a1m0', HandoverCookies::consentValue(new HandoverToken(true, false, null, 1)));
        self::assertSame('a0m1', HandoverCookies::consentValue(new HandoverToken(false, true, null, 1)));
        self::assertSame('a0m0', HandoverCookies::consentValue(new HandoverToken(false, false, null, 1)));
    }

    public function testWithoutConsentTheStoredIdsAreExpired(): void
    {
        $cookies = HandoverCookies::for(new HandoverToken(false, false, 'AbC123xyZ9', 1), true, 1000);

        self::assertCount(5, $cookies);
        self::assertSame('wsc_walkeros_consent', $cookies[0]->getName());
        self::assertSame('a0m0', $cookies[0]->getValue());
        self::assertTrue($cookies[0]->isSecure());

        $expired = \array_slice($cookies, 1);
        self::assertSame(['elbDeviceId', '_fbc', '_fbp', '_epik'], array_map(static fn ($c): string => $c->getName(), $expired));
        foreach ($expired as $cookie) {
            self::assertNull($cookie->getValue());
            self::assertTrue($cookie->isCleared());
            self::assertSame('/', $cookie->getPath());
            self::assertTrue($cookie->isSecure());
        }
    }

    public function testWithConsentNothingIsExpired(): void
    {
        foreach ([new HandoverToken(true, false, null, 1), new HandoverToken(false, true, null, 1)] as $token) {
            foreach (HandoverCookies::for($token, true, 1000) as $cookie) {
                self::assertFalse($cookie->isCleared());
            }
        }
    }

    public function testWithConsentAndIdTheDeviceCookieIsSetForThirtyDays(): void
    {
        $cookies = HandoverCookies::for(new HandoverToken(false, true, 'AbC123xyZ9', 1), false, 1000);

        self::assertCount(2, $cookies);
        self::assertSame('elbDeviceId', $cookies[1]->getName());
        self::assertSame(1000 + 2_592_000, $cookies[1]->getExpiresTime());
        self::assertSame('/', $cookies[1]->getPath());
        self::assertFalse($cookies[1]->isSecure());
    }

    public function testWithConsentButWithoutIdNoDeviceCookie(): void
    {
        self::assertCount(1, HandoverCookies::for(new HandoverToken(true, true, null, 1), true, 1000));
    }
}
