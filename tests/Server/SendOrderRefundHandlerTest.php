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

namespace WSC\SyliusWalkerOSBundle\Tests\Server;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Sylius\Component\Core\Model\OrderInterface;
use Sylius\Component\Core\Repository\OrderRepositoryInterface;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use WSC\SyliusWalkerOSBundle\Checkout\CheckoutTagger;
use WSC\SyliusWalkerOSBundle\Server\OrderContext;
use WSC\SyliusWalkerOSBundle\Server\SendOrderRefund;
use WSC\SyliusWalkerOSBundle\Server\SendOrderRefundHandler;
use WSC\SyliusWalkerOSBundle\Server\ServerEventBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;

final class SendOrderRefundHandlerTest extends TestCase
{
    use BuildsOrder;

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $requests = [];

    public function testRefundedOrderOfASentPurchaseIsSentAsOrderRefund(): void
    {
        $context = new OrderContext(42, true, true, 'dev123', null, null, null, 100);
        $context->markSent(200);
        $handler = $this->handler($context, $this->paidOrder('refunded'), [new MockResponse('{"success":true}')]);

        $handler(new SendOrderRefund(42));

        self::assertCount(1, $this->requests);
        self::assertContains('Authorization: Bearer secret-token', $this->requests[0][2]['headers']);
        $body = (string) $this->requests[0][2]['body'];
        self::assertStringContainsString('"name":"order refund"', $body);
        self::assertStringContainsString('"action":"refund"', $body);
        self::assertStringContainsString('"id":"SO-000000123"', $body);
    }

    public function testPurchaseThatNeverWentOutSendsNoRefund(): void
    {
        $handler = $this->handler(new OrderContext(42, true, true, null, null, null, null, 100), $this->paidOrder('refunded'), [new MockResponse('')]);

        $handler(new SendOrderRefund(42));

        self::assertSame([], $this->requests);
    }

    public function testOrderThatIsNotRefundedSendsNothing(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100);
        $context->markSent(200);

        $this->handler($context, $this->paidOrder('paid'), [new MockResponse('')])(new SendOrderRefund(42));

        self::assertSame([], $this->requests);
    }

    public function testNoContextMeansNoConsent(): void
    {
        $this->handler(null, $this->paidOrder('refunded'), [new MockResponse('')])(new SendOrderRefund(42));

        self::assertSame([], $this->requests);
    }

    public function testRefusedRefundThrowsSoTheTransportRetries(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100);
        $context->markSent(200);
        $handler = $this->handler($context, $this->paidOrder('refunded'), [new MockResponse('', ['http_code' => 500])]);

        $this->expectException(\RuntimeException::class);
        $handler(new SendOrderRefund(42));
    }

    public function testOffSendsNothing(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100);
        $context->markSent(200);

        $this->handler($context, $this->paidOrder('refunded'), [new MockResponse('')], [], false)(new SendOrderRefund(42));

        self::assertSame([], $this->requests);
    }

    /**
     * @param list<MockResponse>   $responses
     * @param array<string, mixed> $override
     */
    private function handler(?OrderContext $context, OrderInterface $order, array $responses, array $override = [], bool $enabled = true): SendOrderRefundHandler
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($context);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $orders = $this->createStub(OrderRepositoryInterface::class);
        $orders->method('find')->willReturn($order);

        $defaults = ['walker_url' => null, 'ga4_measurement_id' => null, 'meta_pixel_id' => null, 'pinterest_tag_id' => null, 'meta_server' => true, 'pinterest_server' => false, 'sulu_url' => null, 'server_url' => 'https://collect.example.com/purchase', 'server_token' => 'secret-token'];

        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = [$method, $url, $options];

            return array_shift($responses) ?? new MockResponse('');
        });

        return new SendOrderRefundHandler(
            $orders,
            $entityManager,
            new ServerEventBuilder(new CheckoutTagger(new AttributeBuilder(), 'SO-')),
            new ChannelSettings($override + $defaults),
            new TaggingSwitch(true, []),
            $client,
            new MockClock('@1700000000'),
            new NullLogger(),
            $enabled,
        );
    }
}
