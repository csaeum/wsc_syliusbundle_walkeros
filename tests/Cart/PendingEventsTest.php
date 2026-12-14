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

namespace WSC\SyliusWalkerOSBundle\Tests\Cart;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use WSC\SyliusWalkerOSBundle\Cart\PendingEvents;

final class PendingEventsTest extends TestCase
{
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-05 12:00:00');
    }

    public function testQueueIsTakenOnceAndThenEmpty(): void
    {
        $pending = $this->pending();
        $pending->add('add', ['id' => 'A', 'quantity' => 2]);
        $pending->add('remove', ['id' => 'B']);

        self::assertSame(
            [['action' => 'add', 'product' => ['id' => 'A', 'quantity' => 2]], ['action' => 'remove', 'product' => ['id' => 'B']]],
            $pending->take(),
        );
        self::assertSame([], $pending->take());
    }

    public function testOldEntriesAreDropped(): void
    {
        $pending = $this->pending();
        $pending->add('add', ['id' => 'OLD']);
        $this->clock->sleep(1801);
        $pending->add('add', ['id' => 'NEW']);

        self::assertSame([['action' => 'add', 'product' => ['id' => 'NEW']]], $pending->take());
    }

    public function testQueueIsCapped(): void
    {
        $pending = $this->pending();
        for ($i = 1; $i <= 25; ++$i) {
            $pending->add('add', ['id' => 'P' . $i]);
        }

        $events = $pending->take();
        self::assertCount(20, $events);
        self::assertSame('P6', $events[0]['product']['id']);
    }

    public function testUnknownActionAndBrokenSessionDataAreIgnored(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $pending = $this->pending($session);
        $pending->add('purchase', ['id' => 'A']);
        $session->set(PendingEvents::SESSION_KEY, ['x', ['action' => 'add'], ['action' => 'bogus', 'product' => [], 'at' => $this->clock->now()->getTimestamp()]]);

        self::assertSame([], $pending->take());
    }

    public function testWithoutASessionNothingHappens(): void
    {
        $stack = new RequestStack();
        $stack->push(new Request());
        $pending = new PendingEvents($stack, $this->clock);
        $pending->add('add', ['id' => 'A']);

        self::assertSame([], $pending->take());
    }

    private function pending(?Session $session = null): PendingEvents
    {
        $request = new Request();
        $request->setSession($session ?? new Session(new MockArraySessionStorage()));
        $stack = new RequestStack();
        $stack->push($request);

        return new PendingEvents($stack, $this->clock);
    }
}
