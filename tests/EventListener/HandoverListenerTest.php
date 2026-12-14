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

namespace WSC\SyliusWalkerOSBundle\Tests\EventListener;

use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Channel\Model\ChannelInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use WSC\SyliusWalkerOSBundle\EventListener\HandoverListener;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Handover\TokenVerifier;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

final class HandoverListenerTest extends TestCase
{
    private const SECRET = 'test-secret-not-real';
    private const NOW = 1_800_000_000;

    public function testValidTokenIsStoredAndRemovedFromTheUrl(): void
    {
        [$event, $store] = $this->handle('/products/mug', ['wsc_t' => $this->token(), 'page' => '2']);

        $response = $event->getResponse();
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/products/mug?page=2', $response->headers->get('Location'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('no-referrer', (string) $response->headers->get('Referrer-Policy'));

        $state = $store->get();
        self::assertNotNull($state);
        self::assertTrue($state->analytics);
        self::assertSame('AbC123xyZ9', $state->deviceId);

        $cookies = [];
        foreach ($response->headers->getCookies() as $cookie) {
            $cookies[$cookie->getName()] = $cookie;
        }
        self::assertSame('a1m0', $cookies['wsc_walkeros_consent']->getValue());
        self::assertSame(0, $cookies['wsc_walkeros_consent']->getExpiresTime());
        self::assertFalse($cookies['wsc_walkeros_consent']->isHttpOnly());
        self::assertSame('AbC123xyZ9', $cookies['elbDeviceId']->getValue());
        self::assertSame(self::NOW + 30 * 86400, $cookies['elbDeviceId']->getExpiresTime());
        self::assertSame('lax', $cookies['elbDeviceId']->getSameSite());
    }

    public function testRedirectWithoutOtherParametersHasNoQuery(): void
    {
        [$event] = $this->handle('/', ['wsc_t' => $this->token()]);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame('/', $response->headers->get('Location'));
    }

    public function testInvalidTokenIsDroppedAndChangesNothing(): void
    {
        [$event, $store] = $this->handle('/cart', ['wsc_t' => $this->token(secret: 'other-secret')]);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame('/cart', $response->headers->get('Location'));
        self::assertSame([], $response->headers->getCookies());
        self::assertNull($store->get());
    }

    public function testInvalidTokenDoesNotOverwriteAnEarlierState(): void
    {
        [$event, $store] = $this->handle('/', ['wsc_t' => 'garbage'], function (HandoverStore $store): void {
            $store->save(new \WSC\SyliusWalkerOSBundle\Handover\HandoverToken(true, true, null, 1));
        });

        self::assertNotNull($event->getResponse());
        self::assertNotNull($store->get());
    }

    public function testArrayParameterIsDropped(): void
    {
        [$event, $store] = $this->handle('/', ['wsc_t' => ['a', 'b']]);

        self::assertNotNull($event->getResponse());
        self::assertNull($store->get());
    }

    public function testRequestWithoutTokenIsLeftAlone(): void
    {
        [$event] = $this->handle('/', ['page' => '2']);

        self::assertNull($event->getResponse());
    }

    public function testPostRequestIsLeftAlone(): void
    {
        [$event] = $this->handle('/', ['wsc_t' => $this->token()], null, 'POST');

        self::assertNull($event->getResponse());
    }

    public function testSubRequestIsLeftAlone(): void
    {
        [$event] = $this->handle('/', ['wsc_t' => $this->token()], null, 'GET', HttpKernelInterface::SUB_REQUEST);

        self::assertNull($event->getResponse());
    }

    public function testTaggingOffMeansNothingHappens(): void
    {
        [$event, $store] = $this->handle('/', ['wsc_t' => $this->token()], null, 'GET', HttpKernelInterface::MAIN_REQUEST, false);

        self::assertNull($event->getResponse());
        self::assertNull($store->get());
    }

    public function testRedirectCannotLeaveTheShop(): void
    {
        [$event] = $this->handle('//evil.example.com/x', ['wsc_t' => $this->token()]);

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame('/x', $response->headers->get('Location'));
    }

    /**
     * @param array<string, mixed>              $query
     * @param (callable(HandoverStore): void)|null $prepare
     *
     * @return array{RequestEvent, HandoverStore}
     */
    private function handle(
        string $path,
        array $query,
        ?callable $prepare = null,
        string $method = 'GET',
        int $type = HttpKernelInterface::MAIN_REQUEST,
        bool $enabled = true,
    ): array {
        $request = Request::create($path . '?' . http_build_query($query), $method);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);
        $store = new HandoverStore($stack);
        if (null !== $prepare) {
            $prepare($store);
        }

        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willReturn($channel);

        $listener = new HandoverListener(
            new TokenVerifier([self::SECRET], new MockClock('@' . self::NOW)),
            $store,
            new TaggingSwitch($enabled, []),
            $context,
            'wsc_t',
            new MockClock('@' . self::NOW),
        );
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, $type);
        $listener->onKernelRequest($event);

        return [$event, $store];
    }

    public function testUnknownChannelUsesTheDefaultSwitch(): void
    {
        $request = Request::create('/?wsc_t=x');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);
        $context = $this->createStub(ChannelContextInterface::class);
        $context->method('getChannel')->willThrowException(new ChannelNotFoundException());

        $listener = new HandoverListener(
            new TokenVerifier([self::SECRET], new MockClock('@' . self::NOW)),
            new HandoverStore($stack),
            new TaggingSwitch(true, []),
            $context,
            'wsc_t',
            new MockClock('@' . self::NOW),
        );
        $event = new RequestEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST);
        $listener->onKernelRequest($event);

        self::assertNotNull($event->getResponse());
    }

    private function token(string $secret = self::SECRET): string
    {
        $body = rtrim(strtr(base64_encode((string) json_encode([
            'v' => 1,
            'consent' => ['analytics' => true, 'marketing' => false],
            'exp' => self::NOW + 120,
            'ids' => ['walkeros' => 'AbC123xyZ9'],
        ])), '+/', '-_'), '=');
        $signature = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, $secret, true)), '+/', '-_'), '=');

        return $body . '.' . $signature;
    }
}
