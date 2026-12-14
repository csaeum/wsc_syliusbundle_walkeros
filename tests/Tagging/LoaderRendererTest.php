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
use WSC\SyliusWalkerOSBundle\Tagging\LoaderRenderer;

final class LoaderRendererTest extends TestCase
{
    public function testNoWalkerUrlMeansNoTag(): void
    {
        self::assertSame('', $this->renderer([])->render());
        self::assertSame('', $this->renderer(['walker_url' => ''])->render());
    }

    public function testTagCarriesAddressAndValidIds(): void
    {
        $html = $this->renderer([
            'walker_url' => 'https://collect.example.com/walker.js',
            'ga4_measurement_id' => 'G-ABC12345',
            'meta_pixel_id' => '1234567890',
            'pinterest_tag_id' => '98765432',
            'meta_server' => true,
        ])->render();

        self::assertStringStartsWith('<script defer src="/bundles/wscsyliuswalkeros/walkeros-shop.js', $html);
        self::assertStringContainsString('data-walker="https://collect.example.com/walker.js"', $html);
        self::assertStringContainsString('data-ga4="G-ABC12345"', $html);
        self::assertStringContainsString('data-meta="1234567890"', $html);
        self::assertStringContainsString('data-pinterest="98765432"', $html);
        self::assertStringContainsString('data-meta-server="1"', $html);
        self::assertStringNotContainsString('data-pinterest-server', $html);
        self::assertStringEndsWith('></script>', $html);
    }

    public function testInvalidIdsAreLeftOut(): void
    {
        $html = $this->renderer([
            'walker_url' => 'https://collect.example.com/walker.js',
            'ga4_measurement_id' => 'G-"><script>',
            'meta_pixel_id' => 'abc',
            'pinterest_tag_id' => '12',
        ])->render();

        self::assertStringNotContainsString('data-ga4', $html);
        self::assertStringNotContainsString('data-meta', $html);
        self::assertStringNotContainsString('data-pinterest', $html);
    }

    public function testAddressIsEscaped(): void
    {
        $html = $this->renderer(['walker_url' => 'https://collect.example.com/walker.js?a=1&b="x"'])->render();

        self::assertStringContainsString('data-walker="https://collect.example.com/walker.js?a=1&amp;b=&quot;x&quot;"', $html);
    }

    public function testEveryChannelGetsItsOwnCollectorAndIds(): void
    {
        $renderer = new LoaderRenderer(new ChannelSettings(
            $this->settings(['walker_url' => 'https://collect.example.com/walker.js', 'ga4_measurement_id' => 'G-DEFAULT1']),
            [
                'SHOP_B' => ['walker_url' => 'https://collect.example.org/walker.js', 'ga4_measurement_id' => 'G-SHOPB123', 'meta_server' => true],
                'SHOP_C' => ['walker_url' => null],
            ],
        ), '/does/not/exist.js');

        self::assertStringContainsString('data-walker="https://collect.example.com/walker.js"', $renderer->render('SHOP_A'));
        self::assertStringContainsString('data-walker="https://collect.example.com/walker.js"', $renderer->render(null));

        $b = $renderer->render('SHOP_B');
        self::assertStringContainsString('data-walker="https://collect.example.org/walker.js"', $b);
        self::assertStringContainsString('data-ga4="G-SHOPB123"', $b);
        self::assertStringContainsString('data-meta-server="1"', $b);

        // null in the channel means: take the default
        self::assertStringContainsString('data-walker="https://collect.example.com/walker.js"', $renderer->render('SHOP_C'));
    }

    public function testScriptAddressGetsAContentHash(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'wsc');
        self::assertNotFalse($file);
        file_put_contents($file, 'x');
        $html = (new LoaderRenderer(new ChannelSettings($this->settings(['walker_url' => 'https://collect.example.com/walker.js'])), $file))->render();
        unlink($file);

        self::assertMatchesRegularExpression('#walkeros-shop\.js\?v=[0-9a-f]{12}"#', $html);
    }

    /**
     * @param array<string, mixed> $override
     */
    private function renderer(array $override): LoaderRenderer
    {
        return new LoaderRenderer(new ChannelSettings($this->settings($override)), '/does/not/exist.js');
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array{walker_url: ?string, ga4_measurement_id: ?string, meta_pixel_id: ?string, pinterest_tag_id: ?string, meta_server: bool, pinterest_server: bool, sulu_url: ?string}
     */
    private function settings(array $override): array
    {
        /** @var array{walker_url: ?string, ga4_measurement_id: ?string, meta_pixel_id: ?string, pinterest_tag_id: ?string, meta_server: bool, pinterest_server: bool, sulu_url: ?string} */
        return $override + [
            'walker_url' => null,
            'ga4_measurement_id' => null,
            'meta_pixel_id' => null,
            'pinterest_tag_id' => null,
            'meta_server' => false,
            'pinterest_server' => false,
            'sulu_url' => null,
        ];
    }
}
