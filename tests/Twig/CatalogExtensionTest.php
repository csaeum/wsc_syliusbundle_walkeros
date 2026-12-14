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

namespace WSC\SyliusWalkerOSBundle\Tests\Twig;

use Doctrine\Common\Collections\ArrayCollection;
use Pagerfanta\Adapter\FixedAdapter;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Calculator\ProductVariantPricesCalculatorInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Grid\Definition\Grid;
use Sylius\Component\Grid\Parameters;
use Sylius\Component\Grid\View\GridView;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use WSC\SyliusWalkerOSBundle\Catalog\CatalogTagger;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Twig\CatalogExtension;

final class CatalogExtensionTest extends TestCase
{
    public function testFunctionsAreRegistered(): void
    {
        $names = array_map(static fn ($f) => $f->getName(), $this->extension()->getFunctions());

        self::assertSame(['wsc_walkeros_product', 'wsc_walkeros_list', 'wsc_walkeros_card', 'wsc_walkeros_search'], $names);
    }

    public function testProductPageUsesTheShopPriceInUnits(): void
    {
        $html = $this->extension()->product($this->product());

        self::assertSame('<div hidden data-elb="product" data-elb-product="id:TSHIRT-001;name:T-Shirt;price:19.9;variant:TSHIRT-001-M;category:Shirts" data-elbaction="load:view"></div>', $html);
    }

    public function testChosenVariantWinsOverTheFirstOne(): void
    {
        $other = $this->createStub(ProductVariantInterface::class);
        $other->method('getCode')->willReturn('TSHIRT-001-L');

        self::assertStringContainsString('variant:TSHIRT-001-L', $this->extension()->product($this->product(), $other));
    }

    public function testSomethingThatIsNoProductGivesNothing(): void
    {
        self::assertSame('', $this->extension()->product(null));
        self::assertSame('', $this->extension()->product('x'));
    }

    public function testTaggingOrEventOffGivesNothing(): void
    {
        self::assertSame('', $this->extension(enabled: false)->product($this->product()));
        self::assertSame('', $this->extension(events: ['product_view' => false])->product($this->product()));
        self::assertSame('', $this->extension(events: ['list_view' => false])->list($this->taxon('T-Shirts')));
    }

    public function testAFailingPriceNeverBreaksThePage(): void
    {
        $prices = $this->createStub(ProductVariantPricesCalculatorInterface::class);
        $prices->method('calculate')->willThrowException(new \RuntimeException('no price'));

        self::assertSame('', $this->extension(prices: $prices)->product($this->product()));
    }

    public function testListViewTakesTheTaxonOfThePage(): void
    {
        self::assertStringContainsString('data-elb-list="name:T-Shirts"', $this->extension()->list($this->taxon('T-Shirts')));
    }

    public function testListViewFindsTheTaxonBySlugOfTheRoute(): void
    {
        $taxons = $this->createStub(TaxonRepositoryInterface::class);
        $taxons->method('findOneBySlug')->willReturnCallback(fn (string $slug, string $locale) => 't-shirts' === $slug && 'en_US' === $locale ? $this->taxon('T-Shirts') : null);

        self::assertStringContainsString('name:T-Shirts', $this->extension(taxons: $taxons, slug: 't-shirts')->list());
        self::assertSame('', $this->extension(taxons: $taxons, slug: 'unknown')->list());
        self::assertSame('', $this->extension(taxons: $taxons, slug: null)->list());
    }

    public function testCardMarkerCarriesTheProductAndBothEvents(): void
    {
        $html = $this->extension()->card($this->product());

        self::assertSame('<div hidden data-wsc-card="{&quot;id&quot;:&quot;TSHIRT-001&quot;,&quot;name&quot;:&quot;T-Shirt&quot;,&quot;price&quot;:19.9,&quot;variant&quot;:&quot;TSHIRT-001-M&quot;,&quot;category&quot;:&quot;Shirts&quot;}" data-wsc-card-events="impression click"></div>', $html);
    }

    public function testCardEventsCanBeSwitchedOffOneByOne(): void
    {
        self::assertStringContainsString('data-wsc-card-events="click"', $this->extension(events: ['product_impression' => false])->card($this->product()));
        self::assertStringContainsString('data-wsc-card-events="impression"', $this->extension(events: ['product_click' => false])->card($this->product()));
        self::assertSame('', $this->extension(events: ['product_click' => false, 'product_impression' => false])->card($this->product()));
        self::assertSame('', $this->extension(enabled: false)->card($this->product()));
        self::assertSame('', $this->extension()->card(null));
    }

    public function testAFailingPriceNeverBreaksTheCard(): void
    {
        $prices = $this->createStub(ProductVariantPricesCalculatorInterface::class);
        $prices->method('calculate')->willThrowException(new \RuntimeException('boom'));

        self::assertSame('', $this->extension(prices: $prices)->card($this->product()));
    }

    public function testSearchViewTakesTheTermFromTheRequestAndTheHitsFromTheGrid(): void
    {
        $html = $this->extension(search: 'shirt')->search($this->gridView(12));

        self::assertSame('<div hidden data-elb="search" data-elb-search="term:shirt;hits:12" data-elbaction="load:view"></div>', $html);
    }

    public function testSearchViewWithoutTermOrWithOtherCriteriaGivesNothing(): void
    {
        self::assertSame('', $this->extension()->search($this->gridView(5)));
        self::assertSame('', $this->extension(search: '   ')->search($this->gridView(5)));
    }

    public function testSearchViewWithoutAGridHasNoHitsButStillTheTerm(): void
    {
        $html = $this->extension(search: 'shirt')->search(null);

        self::assertStringContainsString('term:shirt', $html);
        self::assertStringNotContainsString('hits', $html);
    }

    public function testSearchViewCanBeSwitchedOff(): void
    {
        self::assertSame('', $this->extension(enabled: false, search: 'shirt')->search($this->gridView(1)));
        self::assertSame('', $this->extension(events: ['search_view' => false], search: 'shirt')->search($this->gridView(1)));
    }

    /**
     * @param array<string, bool>                              $events
     * @param TaxonRepositoryInterface<\Sylius\Component\Taxonomy\Model\TaxonInterface>|null $taxons
     */
    private function extension(
        bool $enabled = true,
        array $events = [],
        ?ProductVariantPricesCalculatorInterface $prices = null,
        ?TaxonRepositoryInterface $taxons = null,
        ?string $slug = null,
        ?string $search = null,
    ): CatalogExtension {
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);
        $locale = $this->createStub(LocaleContextInterface::class);
        $locale->method('getLocaleCode')->willReturn('en_US');

        $request = new Request();
        if (null !== $slug) {
            $request->attributes->set('slug', $slug);
        }
        if (null !== $search) {
            $request->query->set('criteria', ['search' => ['value' => $search]]);
        }
        $stack = new RequestStack();
        $stack->push($request);

        if (null === $prices) {
            $prices = $this->createStub(ProductVariantPricesCalculatorInterface::class);
            $prices->method('calculate')->willReturn(1990);
        }

        return new CatalogExtension(
            new TaggingSwitch($enabled, []),
            $channelContext,
            $locale,
            $stack,
            $prices,
            $taxons ?? $this->createStub(TaxonRepositoryInterface::class),
            new CatalogTagger(new AttributeBuilder()),
            new NullLogger(),
            $events,
        );
    }

    private function gridView(int $hits): GridView
    {
        return new GridView(new Pagerfanta(new FixedAdapter($hits, [])), Grid::fromCodeAndDriverConfiguration('sylius_shop_product', 'doctrine/orm', []), new Parameters());
    }

    private function product(): ProductInterface
    {
        $variant = $this->createStub(ProductVariantInterface::class);
        $variant->method('getCode')->willReturn('TSHIRT-001-M');
        $product = $this->createStub(ProductInterface::class);
        $product->method('getCode')->willReturn('TSHIRT-001');
        $product->method('getName')->willReturn('T-Shirt');
        $product->method('getMainTaxon')->willReturn($this->taxon('Shirts'));
        $product->method('getEnabledVariants')->willReturn(new ArrayCollection([$variant]));

        return $product;
    }

    private function taxon(string $name): TaxonInterface
    {
        $taxon = $this->createStub(TaxonInterface::class);
        $taxon->method('getName')->willReturn($name);

        return $taxon;
    }
}
