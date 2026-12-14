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

use PHPUnit\Framework\TestCase;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Channel\Model\ChannelInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\LoaderRenderer;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Twig\WalkerOSExtension;

final class WalkerOSExtensionTest extends TestCase
{
    public function testFunctionIsRegisteredAsSafeHtml(): void
    {
        $functions = $this->extension(true, 'WEB')->getFunctions();

        self::assertCount(2, $functions);
        self::assertSame('wsc_walkeros_loader', $functions[0]->getName());
        self::assertSame('wsc_walkeros_settings_link', $functions[1]->getName());
        self::assertContains('html', (array) $functions[0]->getSafe(new \Twig\Node\Expression\ConstantExpression('x', 1)));
    }

    public function testTaggingOnGivesTheTag(): void
    {
        self::assertStringStartsWith('<script defer', $this->extension(true, 'WEB')->loader());
    }

    public function testTaggingOffGivesNothing(): void
    {
        self::assertSame('', $this->extension(false, 'WEB')->loader());
    }

    public function testUnknownChannelUsesTheDefault(): void
    {
        self::assertStringStartsWith('<script defer', $this->extension(true, null)->loader());
        self::assertSame('', $this->extension(false, null)->loader());
    }

    public function testPagesWithPersonalContentGetNoLoader(): void
    {
        foreach (['sylius_shop_password_reset', 'sylius_shop_user_verification', 'sylius_shop_order_show', 'sylius_shop_account_dashboard'] as $route) {
            self::assertSame('', $this->extension(true, 'WEB', null, $route)->loader(), $route);
        }
        self::assertStringStartsWith('<script defer', $this->extension(true, 'WEB', null, 'sylius_shop_checkout_address')->loader());
    }

    public function testSettingsLinkStaysOnPagesWithPersonalContent(): void
    {
        self::assertStringContainsString('href=', $this->extension(true, 'WEB', 'https://www.example.com/datenschutz', 'sylius_shop_account_dashboard')->settingsLink());
    }

    public function testSettingsLinkPointsToSulu(): void
    {
        $html = $this->extension(true, 'WEB', 'https://www.example.com/datenschutz')->settingsLink();

        self::assertSame('<a href="https://www.example.com/datenschutz" class="wsc-walkeros-settings-link" rel="noopener">Cookie settings</a>', $html);
    }

    public function testSettingsLinkEscapesTheAddress(): void
    {
        $html = $this->extension(true, 'WEB', 'https://www.example.com/a?b=1&c="x"')->settingsLink();

        self::assertStringContainsString('href="https://www.example.com/a?b=1&amp;c=&quot;x&quot;"', $html);
    }

    public function testSettingsLinkIsEmptyWithoutAddressOrWithTaggingOff(): void
    {
        self::assertSame('', $this->extension(true, 'WEB')->settingsLink());
        self::assertSame('', $this->extension(true, 'WEB', '')->settingsLink());
        self::assertSame('', $this->extension(false, 'WEB', 'https://www.example.com/')->settingsLink());
    }

    public function testSettingsLinkCanDifferPerChannel(): void
    {
        self::assertStringContainsString('href="https://www.example.org/datenschutz"', $this->extension(true, 'SHOP_B')->settingsLink());
        self::assertSame('', $this->extension(true, 'SHOP_A')->settingsLink());
    }

    private function extension(bool $enabled, ?string $channelCode, ?string $suluUrl = null, ?string $route = 'sylius_shop_homepage'): WalkerOSExtension
    {
        $context = $this->createStub(ChannelContextInterface::class);
        if (null === $channelCode) {
            $context->method('getChannel')->willThrowException(new ChannelNotFoundException());
        } else {
            $channel = $this->createStub(ChannelInterface::class);
            $channel->method('getCode')->willReturn($channelCode);
            $context->method('getChannel')->willReturn($channel);
        }

        $settings = new ChannelSettings([
            'walker_url' => 'https://collect.example.com/walker.js',
            'ga4_measurement_id' => null,
            'meta_pixel_id' => null,
            'pinterest_tag_id' => null,
            'meta_server' => false,
            'pinterest_server' => false,
            'sulu_url' => $suluUrl,
        ], [
            'SHOP_B' => ['sulu_url' => 'https://www.example.org/datenschutz'],
        ]);
        $renderer = new LoaderRenderer($settings, '/does/not/exist.js');

        $request = new Request();
        if (null !== $route) {
            $request->attributes->set('_route', $route);
        }
        $stack = new RequestStack();
        $stack->push($request);

        return new WalkerOSExtension(new TaggingSwitch($enabled, []), $renderer, $context, $settings, $stack, new PersonalPages());
    }
}
