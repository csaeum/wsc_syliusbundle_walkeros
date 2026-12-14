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

namespace WSC\SyliusWalkerOSBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use WSC\SyliusWalkerOSBundle\Server\OrderContextRecorder;

final class ListenerPriorityTest extends TestCase
{
    /**
     * Sylius resolves the payment state of the order at priority 200 when the order is placed. An order
     * without payment (value 0, skipped payment) becomes "paid" right there. The recorder has to run first,
     * otherwise the paid event finds no context and the purchase is never sent.
     */
    public function testRecorderRunsBeforeSyliusResolvesThePaymentState(): void
    {
        $services = Yaml::parseFile(__DIR__ . '/../../src/Resources/config/services.yaml')['services'];
        $tags = $services[OrderContextRecorder::class]['tags'];

        $priorities = [];
        foreach ($tags as $tag) {
            if ('workflow.sylius_order_checkout.completed.complete' === ($tag['event'] ?? null)) {
                $priorities[] = $tag['priority'];
            }
        }

        self::assertCount(1, $priorities);
        self::assertGreaterThan(200, $priorities[0]);
    }
}
