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

namespace WSC\SyliusWalkerOSBundle\Cart;

use Psr\Log\LoggerInterface;
use Sylius\Bundle\OrderBundle\Controller\AddToCartCommandInterface;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Channel\Context\ChannelNotFoundException;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\OrderItemInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Symfony\Component\EventDispatcher\GenericEvent;
use WSC\SyliusWalkerOSBundle\Catalog\ProductData;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Handover\HandoverStore;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;

/**
 * Puts "product add" and "product remove" into the queue when Sylius adds an item to the cart
 * (sylius.cart_item_add) or removes one (sylius.cart_item_remove). Only with consent from the handover
 * token, only when the tagging and the event are on for the channel. A failure here must never stop the
 * visitor from using the cart: it is logged and the cart goes on.
 */
final class CartEventListener
{
    public const EVENT_PRODUCT_ADD = 'product_add';
    public const EVENT_PRODUCT_REMOVE = 'product_remove';

    /**
     * @param array<string, bool> $events
     */
    public function __construct(
        private readonly TaggingSwitch $switch,
        private readonly ChannelContextInterface $channelContext,
        private readonly HandoverStore $store,
        private readonly PendingEvents $pending,
        private readonly ProductData $productData,
        private readonly CheckoutTagger $tagger,
        private readonly LoggerInterface $logger,
        private readonly array $events,
    ) {
    }

    public function onItemAdd(GenericEvent $event): void
    {
        $command = $event->getSubject();
        if (!$command instanceof AddToCartCommandInterface || !$this->active(self::EVENT_PRODUCT_ADD)) {
            return;
        }

        try {
            $item = $command->getCartItem();
            $variant = $item instanceof OrderItemInterface ? $item->getVariant() : null;
            $product = $variant?->getProduct();
            if (null === $variant || !$product instanceof ProductInterface) {
                return;
            }
            $channel = $this->channelContext->getChannel();
            $this->pending->add('add', $this->withQuantity(
                $this->productData->forProduct($product, $variant, $channel instanceof ChannelInterface ? $channel : null),
                $item->getQuantity(),
            ));
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS product add skipped: ' . $e->getMessage());
        }
    }

    public function onItemRemove(GenericEvent $event): void
    {
        $item = $event->getSubject();
        if (!$item instanceof OrderItemInterface || !$this->active(self::EVENT_PRODUCT_REMOVE)) {
            return;
        }

        try {
            $this->pending->add('remove', $this->tagger->product($item));
        } catch (\Throwable $e) {
            $this->logger->warning('walkerOS product remove skipped: ' . $e->getMessage());
        }
    }

    private function active(string $event): bool
    {
        try {
            $code = $this->channelContext->getChannel()->getCode();
        } catch (ChannelNotFoundException) {
            $code = null;
        }
        if (!$this->switch->isEnabled($code) || !($this->events[$event] ?? true)) {
            return false;
        }

        return true === $this->store->get()?->allowsTracking();
    }

    /**
     * @param array<string, mixed> $product
     *
     * @return array<string, mixed>
     */
    private function withQuantity(array $product, int $quantity): array
    {
        $product['quantity'] = max(1, $quantity);

        return $product;
    }
}
