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

namespace WSC\SyliusWalkerOSBundle\Tests\Account;

use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Account\AccountTagger;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

final class AccountTaggerTest extends TestCase
{
    public function testKnownActionsBecomeMarkers(): void
    {
        $tagger = new AccountTagger(new AttributeBuilder());

        self::assertSame('<div hidden data-elb="user" data-elb-user="method:password" data-elbaction="load:login"></div>', $tagger->action('login', ['method' => 'password']));
    }

    public function testUnknownActionGivesNothing(): void
    {
        self::assertSame('', (new AccountTagger(new AttributeBuilder()))->action('delete', []));
    }
}
