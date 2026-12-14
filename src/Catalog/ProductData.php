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

namespace WSC\SyliusWalkerOSBundle\Catalog;

use Sylius\Component\Core\Calculator\ProductVariantPricesCalculatorInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;

/**
 * The fields of the entity "product" for a product (and one of its variants) that is not on an order
 * yet: product page and cart actions. The price is the one the shop shows for the channel, in units
 * (Sylius counts cents). Items that are already on an order use CheckoutTagger::product().
 */
final class ProductData
{
    public function __construct(private readonly ProductVariantPricesCalculatorInterface $prices)
    {
    }

    /**
     * @return array<string, mixed> id, name, price, variant, category
     */
    public function forProduct(ProductInterface $product, ?ProductVariantInterface $variant, ?ChannelInterface $channel): array
    {
        return [
            'id' => $product->getCode(),
            'name' => $product->getName(),
            'price' => null === $variant || null === $channel ? null : round($this->prices->calculate($variant, ['channel' => $channel]) / 100, 2),
            'variant' => $variant?->getCode(),
            'category' => $product->getMainTaxon()?->getName(),
        ];
    }
}
