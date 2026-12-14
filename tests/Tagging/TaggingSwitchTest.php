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

use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

final class TaggingSwitchTest extends TestCase
{
    public function testOffByDefault(): void
    {
        $switch = new TaggingSwitch(false, []);

        self::assertFalse($switch->isEnabled('FASHION_WEB'));
        self::assertFalse($switch->isEnabled(null));
    }

    public function testDefaultOnAppliesToEveryChannel(): void
    {
        self::assertTrue((new TaggingSwitch(true, []))->isEnabled('FASHION_WEB'));
    }

    public function testChannelOverridesTheDefaultInBothDirections(): void
    {
        $on = new TaggingSwitch(false, ['FASHION_WEB' => true]);
        $off = new TaggingSwitch(true, ['FASHION_WEB' => false]);

        self::assertTrue($on->isEnabled('FASHION_WEB'));
        self::assertFalse($on->isEnabled('OTHER'));
        self::assertFalse($off->isEnabled('FASHION_WEB'));
        self::assertTrue($off->isEnabled('OTHER'));
    }
}
