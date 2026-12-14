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

use Doctrine\ORM\Mapping as ORM;

/**
 * What the shop needs to send the purchase later, when the payment is "paid" and the visitor is
 * no longer there: the consent of the website, the walkerOS device id and the click cookies.
 * Written once when the order is placed. No name, no address, no e-mail. The browser string (user agent) is kept only with marketing consent, for the Conversions API of Meta and Pinterest. The IP address stays where Sylius already has it (customerIp of the order).
 */
#[ORM\Entity]
#[ORM\Table(name: 'wsc_walkeros_order_context')]
class OrderContext
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    // set by Doctrine through reflection
    /** @phpstan-ignore property.unusedType */
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(name: 'order_id', type: 'integer', unique: true)]
        private readonly int $orderId,
        #[ORM\Column(type: 'boolean')]
        private readonly bool $analytics,
        #[ORM\Column(type: 'boolean')]
        private readonly bool $marketing,
        #[ORM\Column(name: 'device_id', type: 'string', length: 64, nullable: true)]
        private readonly ?string $deviceId,
        #[ORM\Column(type: 'string', length: 255, nullable: true)]
        private readonly ?string $fbp = null,
        #[ORM\Column(type: 'string', length: 255, nullable: true)]
        private readonly ?string $fbc = null,
        #[ORM\Column(type: 'string', length: 255, nullable: true)]
        private readonly ?string $epik = null,
        #[ORM\Column(name: 'created_at', type: 'integer')]
        private readonly int $createdAt = 0,
        #[ORM\Column(name: 'sent_at', type: 'integer', nullable: true)]
        private ?int $sentAt = null,
        #[ORM\Column(name: 'user_agent', type: 'string', length: 255, nullable: true)]
        private readonly ?string $userAgent = null,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOrderId(): int
    {
        return $this->orderId;
    }

    public function isAnalytics(): bool
    {
        return $this->analytics;
    }

    public function isMarketing(): bool
    {
        return $this->marketing;
    }

    public function getDeviceId(): ?string
    {
        return $this->deviceId;
    }

    public function getFbp(): ?string
    {
        return $this->fbp;
    }

    public function getFbc(): ?string
    {
        return $this->fbc;
    }

    public function getEpik(): ?string
    {
        return $this->epik;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    public function getSentAt(): ?int
    {
        return $this->sentAt;
    }

    public function markSent(int $timestamp): void
    {
        $this->sentAt = $timestamp;
    }
}
