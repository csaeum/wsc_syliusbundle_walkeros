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

namespace WSC\SyliusWalkerOSBundle\Cart;

namespace WSC\SyliusWalkerOSBundle\Tests\Server;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\Event\CompletedEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;
use WSC\SyliusWalkerOSBundle\Server\RefundedListener;
use WSC\SyliusWalkerOSBundle\Server\SendOrderRefund;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;

final class RefundedListenerTest extends TestCase
{
    use BuildsOrder;

    public function testRefundedOrderIsDispatched(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::once())->method('dispatch')
            ->with(self::callback(static fn (object $m): bool => $m instanceof SendOrderRefund && 42 === $m->orderId))
            ->willReturn(new Envelope(new SendOrderRefund(42)));

        (new RefundedListener($bus, new NullLogger(), true))($this->event());
    }

    public function testOffDispatchesNothing(): void
    {
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects(self::never())->method('dispatch');

        (new RefundedListener($bus, new NullLogger(), false))($this->event());
    }

    public function testFailingBusDoesNotBreakTheRefund(): void
    {
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willThrowException(new \RuntimeException('down'));

        (new RefundedListener($bus, new NullLogger(), true))($this->event());

        $this->addToAssertionCount(1);
    }

    private function event(): CompletedEvent
    {
        return new CompletedEvent($this->paidOrder('refunded'), new Marking(), new Transition('refund', 'paid', 'refunded'), $this->createStub(WorkflowInterface::class));
    }
}
