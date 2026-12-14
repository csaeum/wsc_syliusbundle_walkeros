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

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\HandoverToken;
use WSC\SyliusWalkerOSBundle\Server\OrderContext;
use WSC\SyliusWalkerOSBundle\Server\OrderContextRecorder;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;

final class OrderContextRecorderTest extends TestCase
{
    use BuildsOrder;

    /** @var list<object> */
    private array $persisted = [];

    public function testStoresConsentDeviceAndClickCookiesOfTheHandover(): void
    {
        $this->recorder(new HandoverToken(true, true, 'dev123', 9999999999), ['_fbp' => 'fb.1.1.2', '_fbc' => 'bad value;', '_epik' => 'epik1'])($this->event());

        self::assertCount(1, $this->persisted);
        $context = $this->persisted[0];
        self::assertInstanceOf(OrderContext::class, $context);
        self::assertSame(42, $context->getOrderId());
        self::assertSame('dev123', $context->getDeviceId());
        self::assertSame('fb.1.1.2', $context->getFbp());
        self::assertNull($context->getFbc(), 'cookie values with odd characters are dropped');
        self::assertSame('epik1', $context->getEpik());
    }

    public function testClickCookiesNeedMarketingConsentButTheBrowserStringOnlyAnyConsent(): void
    {
        $this->recorder(new HandoverToken(true, false, 'dev123', 9999999999), ['_fbp' => 'fb.1.1.2'], true, 'Mozilla/5.0 Test')($this->event());

        $context = $this->persisted[0];
        self::assertInstanceOf(OrderContext::class, $context);
        self::assertNull($context->getFbp());
        self::assertSame('Mozilla/5.0 Test', $context->getUserAgent());
    }

    public function testBrowserStringIsStoredWithMarketingConsentAndCleaned(): void
    {
        $this->recorder(new HandoverToken(true, true, 'dev123', 9999999999), [], true, "Mozilla/5.0\r\nX-Evil: 1 " . str_repeat('a', 400))($this->event());

        $context = $this->persisted[0];
        self::assertInstanceOf(OrderContext::class, $context);
        $agent = $context->getUserAgent();
        self::assertNotNull($agent);
        self::assertSame(255, mb_strlen($agent));
        self::assertStringStartsWith('Mozilla/5.0X-Evil: 1 a', $agent);
        self::assertStringNotContainsString("\n", $agent);
    }

    public function testConsentCookieWithoutHandoverIsEnough(): void
    {
        // Sylius without Sulu: the banner of the shop sets the cookie, there is no handover in the session
        $this->recorder(null, ['wsc_walkeros_consent' => 'a1m0', 'elbDeviceId' => 'dev-solo-1', '_fbp' => 'fb.1.1.2'], true, 'Mozilla/5.0 Test')($this->event());

        self::assertCount(1, $this->persisted);
        $context = $this->persisted[0];
        self::assertInstanceOf(OrderContext::class, $context);
        self::assertSame('dev-solo-1', $context->getDeviceId());
        self::assertNull($context->getFbp(), 'click cookies need marketing consent');
        self::assertSame('Mozilla/5.0 Test', $context->getUserAgent());
    }

    public function testConsentCookieOverridesAnOlderHandover(): void
    {
        // the visitor withdrew consent in the shop banner after arriving from Sulu with consent
        $this->recorder(new HandoverToken(true, true, 'dev123', 9999999999), ['wsc_walkeros_consent' => 'a0m0', 'elbDeviceId' => 'dev123'])($this->event());

        self::assertSame([], $this->persisted);
    }

    public function testBrokenConsentCookieFallsBackToTheHandover(): void
    {
        $this->recorder(new HandoverToken(true, false, 'dev123', 9999999999), ['wsc_walkeros_consent' => 'a9m;'])($this->event());

        self::assertCount(1, $this->persisted);
    }

    public function testConsentCookieWithoutAnyConsentStoresNothing(): void
    {
        $this->recorder(null, ['wsc_walkeros_consent' => 'a0m0', 'elbDeviceId' => 'dev-solo-1'])($this->event());

        self::assertSame([], $this->persisted);
    }

    public function testNoHandoverOrNoConsentStoresNothing(): void
    {
        $this->recorder(null)($this->event());
        $this->recorder(new HandoverToken(false, false, null, 9999999999))($this->event());

        self::assertSame([], $this->persisted);
    }

    public function testOffStoresNothing(): void
    {
        $this->recorder(new HandoverToken(true, true, 'dev123', 9999999999), [], false)($this->event());

        self::assertSame([], $this->persisted);
    }

    /**
     * @param array<string, string> $cookies
     */
    private function recorder(?HandoverToken $token, array $cookies = [], bool $enabled = true, ?string $userAgent = null): OrderContextRecorder
    {
        $request = new Request([], [], [], $cookies);
        if (null !== $userAgent) {
            $request->headers->set('User-Agent', $userAgent);
        }
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);
        $store = new HandoverStore($stack);
        if (null !== $token) {
            $store->save($token);
        }

        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn(null);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $defaults = ['walker_url' => null, 'ga4_measurement_id' => null, 'meta_pixel_id' => null, 'pinterest_tag_id' => null, 'meta_server' => false, 'pinterest_server' => false, 'sulu_url' => null, 'server_url' => 'https://collect.example.com/purchase', 'server_token' => 'x'];

        return new OrderContextRecorder($entityManager, $store, new TaggingSwitch(true, []), new ChannelSettings($defaults), $stack, new MockClock('@1700000000'), $enabled);
    }

    private function event(): CompletedEvent
    {
        $workflow = $this->createStub(\Symfony\Component\Workflow\WorkflowInterface::class);

        return new CompletedEvent($this->paidOrder(), new Marking(), new Transition('complete', 'cart', 'new'), $workflow);
    }
}
