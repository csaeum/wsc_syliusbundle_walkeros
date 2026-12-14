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
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

final class AttributeBuilderTest extends TestCase
{
    public function testEntityWithDataAndAction(): void
    {
        $html = (new AttributeBuilder())->entity('order', ['value' => 119.9, 'currency' => 'EUR', 'quantity' => 2, 'x' => null], 'load:start');

        self::assertSame('data-elb="order" data-elb-order="value:119.9;currency:EUR;quantity:2" data-elbaction="load:start"', $html);
    }

    public function testSpecialCharactersAreProtectedForWalkerAndHtml(): void
    {
        $html = (new AttributeBuilder())->entity('product', ['name' => "A;B 'C' \\ \"D\" <E>\n"]);

        self::assertSame('data-elb="product" data-elb-product="name:A\;B \&apos;C\&apos; \\\\ &quot;D&quot; &lt;E&gt; "', $html);
    }

    public function testFloatsUseADecimalPointWithoutThousandsSeparator(): void
    {
        self::assertStringContainsString('price:1234.5;', (new AttributeBuilder())->entity('product', ['price' => 1234.5, 'k' => 1]));
    }

    public function testInvalidNamesAndActionsAreRejected(): void
    {
        $builder = new AttributeBuilder();

        $this->expectException(\InvalidArgumentException::class);
        $builder->entity('shopping cart');
    }

    public function testInvalidActionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new AttributeBuilder())->entity('order', [], 'load:"><script>');
    }

    public function testInvalidKeyIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new AttributeBuilder())->entity('order', ['a b' => 1]);
    }
}
