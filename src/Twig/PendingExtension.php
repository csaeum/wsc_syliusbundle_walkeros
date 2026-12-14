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
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
use WSC\SyliusWalkerOSBundle\Account\AccountTagger;
use WSC\SyliusWalkerOSBundle\Cart\PendingEvents;
use WSC\SyliusWalkerOSBundle\Catalog\CatalogTagger;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Tagging\PersonalPages;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * wsc_walkeros_pending(): the markers for cart actions that wait in the session ("product add",
 * "product remove"), once, on the next full page. Pages with personal content keep the queue for the
 * page after. Without consent or with the tagging off the queue is emptied and nothing is sent.
 */
final class PendingExtension extends AbstractExtension
{
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly RequestStack $requestStack,
        private readonly HandoverStore $store,
        private readonly PendingEvents $pending,
        private readonly PersonalPages $personalPages,
        private readonly CatalogTagger $tagger,
        private readonly AccountTagger $account,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('wsc_walkeros_pending', $this->pending(...), ['is_safe' => ['html']]),
        ];
    }

    public function pending(): string
    {
        $route = $this->requestStack->getCurrentRequest()?->attributes->get('_route');
        if ($this->personalPages->matches(\is_string($route) ? $route : null)) {
            return '';
        }

        $events = $this->pending->take();
        if ([] === $events || !$this->allowed()) {
            return '';
        }

        $html = '';
        foreach ($events as $event) {
            $html .= \in_array($event['action'], AccountTagger::ACTIONS, true)
                ? $this->account->action($event['action'], $event['product'])
                : $this->tagger->productAction($event['product'], $event['action']);
        }

        return $html;
    }

    private function allowed(): bool
    {
        try {
            $code = $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            $code = null;
        }

        return $this->switch->isEnabled($code) && true === $this->store->get()?->allowsTracking();
    }
}
