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

namespace WSC\SyliusWalkerOSBundle\Server;

use Sylius\Component\Core\Model\OrderInterface;

/**
 * The event "order complete" as walkerOS event (JSON body for the collector). Fields and order id
 * come from CheckoutTagger, so browser and server event carry the same id and the same values.
 *
 * The consent keys are the ones walker.js sends in the browser (analytics, marketing, ga4, meta,
 * pinterest, metaServer, pinterestServer), the destinations in the stack listen to them. The
 * server path needs no pixel, so only the "…Server" keys and the category keys are set.
 */
final class ServerEventBuilder
{
    public function __construct(
        private readonly \WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger $tagger,
    ) {
    }

    /**
     * @param array{ga4_measurement_id?: ?string, meta_server?: bool, pinterest_server?: bool} $settings
     *
     * Empty records are objects, so they become {} in JSON (walkerOS expects records, not lists).
     *
     * @return array<string, mixed>
     */
    public function build(OrderInterface $order, OrderContext $context, array $settings, int $now, string $action = 'complete'): array
    {
        $marketing = $context->isMarketing();

        // IP address and browser string go out in two cases: with analytics consent (Matomo ignores a hit
        // without the browser string), or with marketing consent and the server path for Meta or Pinterest
        // switched on (they match a purchase with both). Meta and Pinterest still only get the event with
        // their own server keys below, which need marketing consent.
        $matching = $context->isAnalytics() || ($marketing && (($settings['meta_server'] ?? false) || ($settings['pinterest_server'] ?? false)));
        $ip = $order->getCustomerIp();

        $user = array_filter([
            'device' => $context->getDeviceId(),
            'ip' => $matching && null !== $ip && false !== filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null,
            'userAgent' => $matching ? $context->getUserAgent() : null,
            'language' => $matching ? $this->language($order->getLocaleCode()) : null,
            'fbp' => $marketing ? $context->getFbp() : null,
            'fbc' => $marketing ? $context->getFbc() : null,
            'epik' => $marketing ? $context->getEpik() : null,
        ], static fn (?string $value): bool => null !== $value && '' !== $value);

        $nested = [];
        foreach ($this->tagger->products($order) as $product) {
            $nested[] = ['entity' => 'product', 'data' => array_filter($product, static fn (mixed $v): bool => null !== $v), 'nested' => [], 'context' => new \stdClass()];
        }

        return [
            'name' => 'order ' . $action,
            'data' => array_filter($this->tagger->orderData($order), static fn (mixed $v): bool => null !== $v),
            'nested' => $nested,
            'context' => new \stdClass(),
            'globals' => new \stdClass(),
            'custom' => new \stdClass(),
            'user' => (object) $user,
            'consent' => [
                'analytics' => $context->isAnalytics(),
                'marketing' => $marketing,
                'ga4' => false,
                'meta' => false,
                'pinterest' => false,
                'metaServer' => $marketing && ($settings['meta_server'] ?? false),
                'pinterestServer' => $marketing && ($settings['pinterest_server'] ?? false),
            ],
            'trigger' => 'server',
            'entity' => 'order',
            'action' => $action,
            'timestamp' => $now * 1000,
            'source' => ['type' => 'server', 'id' => 'wsc_sylius_walkeros', 'previous_id' => ''],
        ];
    }

    /**
     * The shop locale as a language tag for Matomo ("en_US" becomes "en-US"), so a purchase that opens a visit
     * of its own still has a language. Nothing for a value that is not a plain locale code.
     */
    private function language(?string $locale): ?string
    {
        if (null === $locale || 1 !== preg_match('/^[a-z]{2,3}(?:_[A-Za-z0-9]{2,4})?$/', $locale)) {
            return null;
        }

        return str_replace('_', '-', $locale);
    }
}
