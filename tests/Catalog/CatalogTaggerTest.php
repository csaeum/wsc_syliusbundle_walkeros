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

namespace WSC\SyliusWalkerOSBundle\Tests\Catalog;

use PHPUnit\Framework\TestCase;
use WSC\SyliusWalkerOSBundle\Catalog\CatalogTagger;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

final class CatalogTaggerTest extends TestCase
{
    public function testProductViewCarriesTheFieldsOfTheCatalog(): void
    {
        $html = $this->tagger()->productView(['id' => 'TSHIRT-001', 'name' => 'T-Shirt', 'price' => 19.9, 'variant' => 'TSHIRT-001-M', 'category' => 'Shirts']);

        self::assertSame('<div hidden data-elb="product" data-elb-product="id:TSHIRT-001;name:T-Shirt;price:19.9;variant:TSHIRT-001-M;category:Shirts" data-elbaction="load:view"></div>', $html);
    }

    public function testMissingValuesAreLeftOut(): void
    {
        self::assertSame(
            '<div hidden data-elb="product" data-elb-product="id:A;name:B" data-elbaction="load:view"></div>',
            $this->tagger()->productView(['id' => 'A', 'name' => 'B', 'price' => null, 'variant' => null]),
        );
    }

    public function testProductWithoutIdGivesNothing(): void
    {
        self::assertSame('', $this->tagger()->productView(['name' => 'B']));
        self::assertSame('', $this->tagger()->productView(['id' => ' ']));
    }

    public function testListViewCarriesTheName(): void
    {
        self::assertSame('<div hidden data-elb="list" data-elb-list="name:T-Shirts" data-elbaction="load:view"></div>', $this->tagger()->listView('T-Shirts'));
        self::assertSame('', $this->tagger()->listView('  '));
    }

    public function testSearchViewCarriesTermAndHits(): void
    {
        self::assertSame(
            '<div hidden data-elb="search" data-elb-search="term:T-Shirt;hits:3" data-elbaction="load:view"></div>',
            $this->tagger()->searchView('T-Shirt', 3),
        );
        self::assertStringContainsString('hits:0', $this->tagger()->searchView('zzz', 0));
        self::assertStringNotContainsString('hits', $this->tagger()->searchView('zzz'));
    }

    public function testSearchViewCleansTheTermAndSkipsAnEmptyOne(): void
    {
        self::assertSame('', $this->tagger()->searchView(''));
        self::assertSame('', $this->tagger()->searchView(" \t\n "));
        self::assertStringContainsString('term:rot blau', $this->tagger()->searchView("  rot \n  blau "));
        $long = $this->tagger()->searchView(str_repeat('ä', 300));
        self::assertSame(100, preg_match_all('/ä/u', $long));
    }

    public function testSearchTermWithSeparatorsAndQuotesStaysInsideTheAttribute(): void
    {
        $html = $this->tagger()->searchView('a;b:"c"<d>', 1);

        self::assertStringNotContainsString('"c"', $html);
        self::assertStringNotContainsString('<d>', $html);
        self::assertSame(1, substr_count($html, 'data-elbaction='));
    }

    public function testCardMarkerHasNoWalkerAttributes(): void
    {
        $html = $this->tagger()->cardMarker(['id' => 'P-1', 'name' => 'Tee "A"', 'price' => 9.5, 'variant' => null, 'category' => ''], ['click', 'impression']);

        self::assertStringStartsWith('<div hidden data-wsc-card="', $html);
        self::assertStringNotContainsString('data-elb', $html);
        self::assertStringContainsString('data-wsc-card-events="impression click"', $html);
        self::assertStringContainsString('Tee \u0022A\u0022', str_replace(['&quot;', '\\"'], ['"', '\u0022'], $html));
        self::assertStringNotContainsString('variant', $html);
        self::assertStringNotContainsString('category', $html);
    }

    public function testCardMarkerNeedsAnIdAndAnEvent(): void
    {
        self::assertSame('', $this->tagger()->cardMarker(['name' => 'x'], ['click']));
        self::assertSame('', $this->tagger()->cardMarker(['id' => ' '], ['click']));
        self::assertSame('', $this->tagger()->cardMarker(['id' => 'P-1'], []));
        self::assertSame('', $this->tagger()->cardMarker(['id' => 'P-1'], ['hover']));
    }

    private function tagger(): CatalogTagger
    {
        return new CatalogTagger(new AttributeBuilder());
    }
}
