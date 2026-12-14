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

use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\LoaderRenderer;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * wsc_walkeros_loader(): the script tag that loads walker.js after consent.
 * wsc_walkeros_settings_link(): footer link to the cookie settings on the Sulu website.
 * Both are empty when the tagging is off for the channel, then the HTML is the same as without
 * the bundle. The loader is also empty on pages with personal content (see PersonalPages).
 */
final class WalkerOSExtension extends AbstractExtension
{
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly LoaderRenderer $loader,
        private readonly ChannelContextInterface $channelContext,
        private readonly ChannelSettings $settings,
        private readonly RequestStack $requestStack,
        private readonly PersonalPages $personalPages,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wsc_walkeros_loader', $this->loader(...), ['is_safe' => ['html']]),
            new TwigFunction('wsc_walkeros_settings_link', $this->settingsLink(...), ['is_safe' => ['html']]),
        ];
    }

    public function loader(): string
    {
        $code = $this->channelCode();
        $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route');
        if ($this->personalPages->matches(\is_string($route) ? $route : null)) {
            return '';
        }

        return $this->switch->isEnabled($code) ? $this->loader->render($code) : '';
    }

    /**
     * Link "cookie settings" back to the Sulu website, where the visitor can change or withdraw
     * the consent (the shop has no banner). Empty when the tagging is off or no sulu_url is set.
     */
    public function settingsLink(): string
    {
        $code = $this->channelCode();
        $suluUrl = $this->settings->for($code)['sulu_url'];
        if (null === $suluUrl || '' === $suluUrl || !$this->switch->isEnabled($code)) {
            return '';
        }
        $label = null === $this->translator ? 'Cookie settings' : $this->translator->trans('settings_link', [], 'WSCSyliusWalkerOS');

        return '<a href="' . htmlspecialchars($suluUrl, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8')
            . '" class="wsc-walkeros-settings-link" rel="noopener">'
            . htmlspecialchars($label, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8') . '</a>';
    }

    private function channelCode(): ?string
    {
        try {
            return $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            return null;
        }
    }
}
