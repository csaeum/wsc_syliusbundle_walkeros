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

namespace WSC\SyliusWalkerOSBundle\Tests\DependencyInjection;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use WSC\SyliusWalkerOSBundle\DependencyInjection\Configuration;

final class ConfigurationTest extends TestCase
{
    public function testDefaultsAreSafe(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), []);

        self::assertFalse($config['enabled']);
        self::assertSame([], $config['channels']);
        self::assertSame([], $config['handover']['secrets']);
        self::assertSame('wsc_t', $config['handover']['token_parameter']);
        self::assertSame(30, $config['handover']['clock_skew']);
        self::assertNull($config['handover']['sulu_url']);
        self::assertNull($config['loader']['walker_url']);
        self::assertFalse($config['loader']['meta_server']);
    }

    public function testWalkerUrlMustBeHttps(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new Configuration(), [['loader' => ['walker_url' => 'http://collect.example.com/walker.js']]]);
    }

    public function testSuluUrlMustBeHttps(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new Configuration(), [['handover' => ['sulu_url' => 'javascript:alert(1)']]]);
    }

    public function testChannelSettingsAreTakenAndValidated(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['channel_settings' => ['SHOP_B' => ['walker_url' => 'https://collect.example.org/walker.js', 'meta_server' => true]]]]);

        self::assertSame('https://collect.example.org/walker.js', $config['channel_settings']['SHOP_B']['walker_url']);
        self::assertTrue($config['channel_settings']['SHOP_B']['meta_server']);
        self::assertNull($config['channel_settings']['SHOP_B']['pinterest_server']);

        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['channel_settings' => ['SHOP_B' => ['walker_url' => 'http://x.example.org/w.js']]]]);
    }

    public function testEventsAreOnExceptUserDataAndOrderIdPrefixHasADefault(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), []);

        self::assertSame(['order_start' => true, 'checkout_step' => true, 'order_complete' => true, 'product_view' => true, 'list_view' => true, 'search_view' => true, 'product_click' => true, 'product_impression' => true, 'cart_view' => true, 'product_add' => true, 'product_remove' => true, 'login' => true, 'sign_up' => true, 'user_data' => false], $config['events']);
        self::assertSame('SO-', $config['order_id_prefix']);
    }

    public function testOrderIdPrefixMustStartWithALetter(): void
    {
        $this->expectException(\Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class);

        (new Processor())->processConfiguration(new Configuration(), [['order_id_prefix' => '1-']]);
    }

    public function testHttpsWalkerUrlIsTaken(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [['loader' => ['walker_url' => 'https://collect.example.com/walker.js']]]);

        self::assertSame('https://collect.example.com/walker.js', $config['loader']['walker_url']);
    }

    public function testChannelsAndSecretsAreTaken(): void
    {
        $config = (new Processor())->processConfiguration(new Configuration(), [[
            'enabled' => true,
            'channels' => ['FASHION_WEB' => false],
            'handover' => ['secrets' => ['current', 'old']],
        ]]);

        self::assertTrue($config['enabled']);
        self::assertSame(['FASHION_WEB' => false], $config['channels']);
        self::assertSame(['current', 'old'], $config['handover']['secrets']);
    }
}
