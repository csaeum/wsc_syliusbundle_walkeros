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
 * Builds the <script> tag of the loader (walkeros-shop.js). Addresses and IDs travel as data
 * attributes, there is no inline JavaScript (CSP without 'unsafe-inline'). Nothing personal is in
 * the HTML: the script reads the consent cookie itself, so pages stay cacheable.
 */
final class LoaderRenderer
{
    public const ASSET_PATH = '/bundles/wscsyliuswalkeros/walkeros-shop.js';

    public function __construct(
        private readonly ChannelSettings $settings,
        private readonly string $assetFile,
    ) {
    }

    public function render(?string $channelCode = null): string
    {
        $settings = $this->settings->for($channelCode);
        $walkerUrl = $settings['walker_url'];
        if (null === $walkerUrl || '' === $walkerUrl) {
            return '';
        }

        $attributes = [
            'src' => self::ASSET_PATH . $this->version(),
            'data-walker' => $walkerUrl,
        ];
        if (null !== $this->matching($settings['ga4_measurement_id'], '/^G-[A-Z0-9]{4,20}$/')) {
            $attributes['data-ga4'] = (string) $settings['ga4_measurement_id'];
        }
        if (null !== $this->matching($settings['meta_pixel_id'], '/^[0-9]{5,20}$/')) {
            $attributes['data-meta'] = (string) $settings['meta_pixel_id'];
        }
        if (null !== $this->matching($settings['pinterest_tag_id'], '/^[0-9]{5,20}$/')) {
            $attributes['data-pinterest'] = (string) $settings['pinterest_tag_id'];
        }
        if ($settings['meta_server']) {
            $attributes['data-meta-server'] = '1';
        }
        if ($settings['pinterest_server']) {
            $attributes['data-pinterest-server'] = '1';
        }

        $html = '<script defer';
        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . htmlspecialchars($value, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8') . '"';
        }

        return $html . '></script>';
    }

    private function matching(?string $value, string $pattern): ?string
    {
        return null !== $value && 1 === preg_match($pattern, $value) ? $value : null;
    }

    /**
     * Content hash as ?v=, so browsers load the new script after an update.
     */
    private function version(): string
    {
        $hash = is_file($this->assetFile) ? md5_file($this->assetFile) : false;

        return false === $hash ? '' : '?v=' . substr($hash, 0, 12);
    }
}
