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

namespace WSC\SyliusWalkerOSBundle\Tagging;

/**
 * Addresses and IDs per channel. Every shop domain has its own collector and its own IDs
 * (shop.domain1.example, shop.domain2.example, ...), so a channel can override each value of
 * the defaults. A key that is not set (null) in the channel falls back to the default.
 *
 * @phpstan-type Settings array{walker_url: ?string, ga4_measurement_id: ?string, meta_pixel_id: ?string, pinterest_tag_id: ?string, meta_server: bool, pinterest_server: bool, sulu_url: ?string, server_url?: ?string, server_token?: ?string}
 */
final class ChannelSettings
{
    /**
     * @param Settings                                $defaults
     * @param array<string, array<string, mixed>>     $channels per channel code, only the keys that differ
     */
    public function __construct(
        private readonly array $defaults,
        private readonly array $channels = [],
    ) {
    }

    /**
     * @return Settings
     */
    public function for(?string $channelCode): array
    {
        if (null === $channelCode || !isset($this->channels[$channelCode])) {
            return $this->defaults;
        }

        $merged = $this->defaults;
        foreach ($this->channels[$channelCode] as $key => $value) {
            if (null !== $value && \array_key_exists($key, $merged)) {
                $merged[$key] = $value;
            }
        }

        /** @var Settings $merged */
        return $merged;
    }
}
