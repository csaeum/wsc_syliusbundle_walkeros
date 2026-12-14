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

namespace WSC\SyliusWalkerOSBundle\Twig;

use Pagerfanta\PagerfantaInterface;
use Psr\Log\LoggerInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Calculator\ProductVariantPricesCalculatorInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Grid\View\GridView;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Locale\Context\LocaleNotFoundException;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SyliusWalkerOSBundle\Catalog\CatalogTagger;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * wsc_walkeros_product(product, variant): marker of the product page (event "product view").
 * wsc_walkeros_list(taxon): marker of a category page (event "list view").
 * wsc_walkeros_search(products): marker of a category page with a search term (event "search view").
 * wsc_walkeros_card(product, variant): marker of a product card (events "product click" and "product impression").
 * All are empty when the tagging or the event is off. A failure never breaks the page: the
 * output stays empty and the error goes to the log.
 */
final class CatalogExtension extends AbstractExtension
{
    /**
     * @param array<string, bool>                          $events
     * @param TaxonRepositoryInterface<TaxonInterface>     $taxons
     */
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly RequestStack $requestStack,
        private readonly ProductVariantPricesCalculatorInterface $prices,
        private readonly TaxonRepositoryInterface $taxons,
        private readonly CatalogTagger $tagger,
        private readonly LoggerInterface $logger,
        private readonly array $events,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wsc_walkeros_product', $this->product(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_walkeros_list', $this->list(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_walkeros_card', $this->card(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_walkeros_search', $this->search(...), ['is_safe' => ['html']]),
        ];
    }

    public function product(mixed $product, mixed $variant = null): string
    {
        if (!$product instanceof ProductInterface || !$this->enabled(CatalogTagger::EVENT_PRODUCT_VIEW)) {
            return '';
        }

        try {
            return $this->tagger->productView($this->productData($product, $variant));
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS product view skipped: ' . $e->getMessage());

            return '';
        }
    }

    public function card(mixed $product, mixed $variant = null): string
    {
        if (!$product instanceof ProductInterface) {
            return '';
        }
        $events = [];
        if ($this->enabled(CatalogTagger::EVENT_PRODUCT_IMPRESSION)) {
            $events[] = 'impression';
        }
        if ($this->enabled(CatalogTagger::EVENT_PRODUCT_CLICK)) {
            $events[] = 'click';
        }
        if ([] === $events) {
            return '';
        }

        try {
            return $this->tagger->cardMarker($this->productData($product, $variant), $events);
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS product card skipped: ' . $e->getMessage());

            return '';
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function productData(ProductInterface $product, mixed $variant): array
    {
        $variant = $variant instanceof ProductVariantInterface ? $variant : $this->firstVariant($product);

        return [
            'id' => $product->getCode(),
            'name' => $product->getName(),
            'price' => null === $variant ? null : $this->price($variant),
            'variant' => $variant?->getCode(),
            'category' => $product->getMainTaxon()?->getName(),
        ];
    }

    public function list(mixed $taxon = null): string
    {
        if (!$this->enabled(CatalogTagger::EVENT_LIST_VIEW)) {
            return '';
        }

        try {
            $taxon = $taxon instanceof TaxonInterface ? $taxon : $this->taxonOfRequest();

            return null === $taxon ? '' : $this->tagger->listView((string) $taxon->getName());
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS list view skipped: ' . $e->getMessage());

            return '';
        }
    }

    /**
     * @param mixed $products the grid view of the product list (for the number of hits), or null
     */
    public function search(mixed $products = null): string
    {
        if (!$this->enabled(CatalogTagger::EVENT_SEARCH_VIEW)) {
            return '';
        }

        try {
            $criteria = $this->requestStack->getCurrentRequest()?->query->all('criteria');
            $search = $criteria['search'] ?? null;
            $term = \is_array($search) ? ($search['value'] ?? null) : null;
            if (!\is_string($term)) {
                return '';
            }
            $data = $products instanceof GridView ? $products->getData() : null;

            return $this->tagger->searchView($term, $data instanceof PagerfantaInterface ? $data->getNbResults() : null);
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS search view skipped: ' . $e->getMessage());

            return '';
        }
    }

    private function firstVariant(ProductInterface $product): ?ProductVariantInterface
    {
        $variant = $product->getEnabledVariants()->first();

        return $variant instanceof ProductVariantInterface ? $variant : null;
    }

    /**
     * Price as the shop shows it, in units (Sylius counts cents).
     */
    private function price(ProductVariantInterface $variant): ?float
    {
        $channel = $this->channelContext->getChannel();
        if (!$channel instanceof ChannelInterface) {
            return null;
        }

        return round($this->prices->calculate($variant, ['channel' => $channel]) / 100, 2);
    }

    private function taxonOfRequest(): ?TaxonInterface
    {
        $slug = $this->requestStack->getCurrentRequest()?->attributes->get('slug');
        if (!\is_string($slug) || '' === $slug) {
            return null;
        }
        try {
            $locale = $this->localeContext->getLocaleCode();
        } catch (LocaleNotFoundException) {
            return null;
        }

        return $this->taxons->findOneBySlug($slug, $locale);
    }

    private function enabled(string $event): bool
    {
        try {
            $code = $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            $code = null;
        }

        return $this->switch->isEnabled($code) && ($this->events[$event] ?? true);
    }
}
