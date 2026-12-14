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

use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;

/**
 * Markup for the catalog events of Sylius' own pages (docs/events.md): "product view" on the
 * product page and "list view" on a category page. Same names and fields as the Sulu bundle, so
 * the stack has one mapping. Both are hidden marker elements, the page templates stay untouched.
 */
final class CatalogTagger
{
    public const EVENT_PRODUCT_VIEW = 'product_view';
    public const EVENT_LIST_VIEW = 'list_view';
    public const EVENT_SEARCH_VIEW = 'search_view';
    public const EVENT_PRODUCT_CLICK = 'product_click';
    public const EVENT_PRODUCT_IMPRESSION = 'product_impression';
    public const SEARCH_TERM_MAX_LENGTH = 100;

    public function __construct(private readonly AttributeBuilder $attributes)
    {
    }

    /**
     * @param array<string, mixed> $product id, name, price, variant, category
     */
    public function productView(array $product): string
    {
        if (!isset($product['id']) || '' === trim((string) $product['id'])) {
            return '';
        }

        return '<div hidden ' . $this->attributes->entity('product', $product, 'load:view') . '></div>';
    }

    /**
     * Marker of a product card in a list ("product click", "product impression"). It carries no data-elb:
     * the card sits in a link that the hooks cannot wrap, so walkeros-shop.js reads the marker, watches the
     * card and reports the events with the position of the card in its list (only with consent).
     *
     * @param array<string, mixed> $product id, name, price, variant, category
     * @param list<string>         $events  "click" and/or "impression"
     */
    public function cardMarker(array $product, array $events): string
    {
        $events = array_values(array_intersect(['impression', 'click'], $events));
        if (!isset($product['id']) || '' === trim((string) $product['id']) || [] === $events) {
            return '';
        }

        $json = json_encode(array_filter($product, static fn (mixed $v): bool => null !== $v && '' !== $v), \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR);

        return \sprintf(
            '<div hidden data-wsc-card="%s" data-wsc-card-events="%s"></div>',
            htmlspecialchars($json, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'),
            implode(' ', $events),
        );
    }

    /**
     * "product add" or "product remove" that happened on an earlier request (see PendingEvents).
     *
     * @param array<string, mixed> $product id, name, price, variant, category, quantity
     */
    public function productAction(array $product, string $action): string
    {
        if (!isset($product['id']) || '' === trim((string) $product['id']) || !\in_array($action, ['add', 'remove'], true)) {
            return '';
        }

        return '<div hidden ' . $this->attributes->entity('product', $product, 'load:' . $action) . '></div>';
    }

    /**
     * "search view" on a result page: the term as typed (trimmed, cut to a safe length) and the number of
     * hits. No event for an empty term. A search term can contain personal data, see docs/events.md.
     */
    public function searchView(string $term, ?int $hits = null): string
    {
        $term = trim(preg_replace('/\s+/u', ' ', $term) ?? '');
        if ('' === $term) {
            return '';
        }

        return '<div hidden ' . $this->attributes->entity('search', [
            'term' => mb_substr($term, 0, self::SEARCH_TERM_MAX_LENGTH),
            'hits' => null === $hits ? null : max(0, $hits),
        ], 'load:view') . '></div>';
    }

    public function listView(string $name): string
    {
        if ('' === trim($name)) {
            return '';
        }

        return '<div hidden ' . $this->attributes->entity('list', ['name' => $name], 'load:view') . '></div>';
    }
}
