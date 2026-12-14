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
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;
use WSC\SyliusWalkerOSBundle\Server\PaidListener;
use WSC\SyliusWalkerOSBundle\Server\SendOrderComplete;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;

final class PaidListenerTest extends TestCase
{
    use BuildsOrder;

    public function testPaidOrderIsDispatched(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->with(self::callback(static fn (object $m): bool => $m instanceof SendOrderComplete && 42 === $m->orderId))
            ->willReturn(new Envelope(new SendOrderComplete(42)));

        (new PaidListener($bus, new NullLogger(), true))($this->event());
    }

    public function testOffDispatchesNothing(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        (new PaidListener($bus, new NullLogger(), false))($this->event());
    }

    public function testFailingBusDoesNotBreakThePayment(): void
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new \RuntimeException('down'));

        (new PaidListener($bus, new NullLogger(), true))($this->event());

        $this->addToAssertionCount(1);
    }

    private function event(): CompletedEvent
    {
        return new CompletedEvent($this->paidOrder(), new Marking(), new Transition('pay', 'awaiting_payment', 'paid'), $this->createStub(WorkflowInterface::class));
    }
}
