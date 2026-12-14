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
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;

final class HandoverStoreTest extends TestCase
{
    public function testSavedStateComesBack(): void
    {
        [$store] = $this->store();
        $store->save(new HandoverToken(true, false, 'AbC123xyZ9', 1_800_000_120));

        $state = $store->get();

        self::assertNotNull($state);
        self::assertTrue($state->analytics);
        self::assertFalse($state->marketing);
        self::assertSame('AbC123xyZ9', $state->deviceId);
    }

    public function testNothingStoredMeansNull(): void
    {
        [$store] = $this->store();

        self::assertNull($store->get());
    }

    public function testBrokenSessionDataIsIgnored(): void
    {
        [$store, $session] = $this->store();
        $session->set(HandoverStore::SESSION_KEY, ['analytics' => 'yes', 'marketing' => true, 'expiresAt' => 1]);

        self::assertNull($store->get());
    }

    public function testWithoutSessionNothingHappens(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());
        $store = new HandoverStore($stack);

        $store->save(new HandoverToken(true, true, null, 1));

        self::assertNull($store->get());
    }

    public function testConsentCookieWorksWithoutAnyHandover(): void
    {
        [$store] = $this->store(['wsc_walkeros_consent' => 'a1m0', 'elbDeviceId' => 'dev-1']);

        $state = $store->get();

        self::assertNotNull($state);
        self::assertTrue($state->analytics);
        self::assertFalse($state->marketing);
        self::assertSame('dev-1', $state->deviceId);
    }

    public function testConsentCookieBeatsTheSavedHandover(): void
    {
        [$store] = $this->store(['wsc_walkeros_consent' => 'a0m0']);
        $store->save(new HandoverToken(true, true, 'dev-1', 1_800_000_120));

        $state = $store->get();

        self::assertNotNull($state);
        self::assertFalse($state->allowsTracking());
    }

    public function testBrokenConsentCookieFallsBackToTheHandover(): void
    {
        [$store] = $this->store(['wsc_walkeros_consent' => 'a9m;', 'elbDeviceId' => 'bad value']);
        $store->save(new HandoverToken(true, false, 'dev-2', 1_800_000_120));

        self::assertSame('dev-2', $store->get()?->deviceId);
    }

    /**
     * @param array<string, string> $cookies
     *
     * @return array{HandoverStore, Session}
     */
    private function store(array $cookies = []): array
    {
        $session = new Session(new MockArraySessionStorage());
        $request = new Request([], [], [], $cookies);
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);

        return [new HandoverStore($stack), $session];
    }
}
