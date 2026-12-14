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
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;

final class ChannelSettingsTest extends TestCase
{
    public function testUnknownChannelAndNullGetTheDefaults(): void
    {
        $settings = $this->settings();

        self::assertSame('https://collect.example.com/walker.js', $settings->for('NOPE')['walker_url']);
        self::assertSame('https://collect.example.com/walker.js', $settings->for(null)['walker_url']);
    }

    public function testChannelOverridesOnlyWhatItSets(): void
    {
        $b = $this->settings()->for('SHOP_B');

        self::assertSame('https://collect.example.org/walker.js', $b['walker_url']);
        self::assertSame('G-DEFAULT1', $b['ga4_measurement_id']);
        self::assertTrue($b['meta_server']);
        self::assertFalse($b['pinterest_server']);
    }

    public function testUnknownKeysAreIgnored(): void
    {
        $merged = (new ChannelSettings($this->defaults(), ['X' => ['evil' => 'y']]))->for('X');

        self::assertArrayNotHasKey('evil', $merged);
    }

    private function settings(): ChannelSettings
    {
        return new ChannelSettings($this->defaults(), [
            'SHOP_B' => ['walker_url' => 'https://collect.example.org/walker.js', 'meta_server' => true, 'ga4_measurement_id' => null],
        ]);
    }

    /**
     * @return array{walker_url: ?string, ga4_measurement_id: ?string, meta_pixel_id: ?string, pinterest_tag_id: ?string, meta_server: bool, pinterest_server: bool, sulu_url: ?string}
     */
    private function defaults(): array
    {
        return [
            'walker_url' => 'https://collect.example.com/walker.js',
            'ga4_measurement_id' => 'G-DEFAULT1',
            'meta_pixel_id' => null,
            'pinterest_tag_id' => null,
            'meta_server' => false,
            'pinterest_server' => false,
            'sulu_url' => null,
        ];
    }
}
