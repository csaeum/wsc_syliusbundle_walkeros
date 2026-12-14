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
use WSC\SyliusWalkerOSBundle\Server\SendOrderComplete;
use WSC\SyliusWalkerOSBundle\Server\SendOrderCompleteHandler;
use WSC\SyliusWalkerOSBundle\Server\ServerEventBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\AttributeBuilder;
use WSC\SyliusWalkerOSBundle\Tagging\ChannelSettings;
use WSC\SyliusWalkerOSBundle\Tagging\TaggingSwitch;
use WSC\SyliusWalkerOSBundle\Tests\Support\BuildsOrder;

final class SendOrderCompleteHandlerTest extends TestCase
{
    use BuildsOrder;

    /** @var list<array{string, string, array<string, mixed>}> */
    private array $requests = [];

    public function testPaidOrderIsSentOnceWithTokenAndMarkedAsSent(): void
    {
        $context = new OrderContext(42, true, true, 'dev123', null, null, null, 100);
        $handler = $this->handler($context, $this->paidOrder(), [new MockResponse('{"success":true}')]);

        $handler(new SendOrderComplete(42));
        $handler(new SendOrderComplete(42));

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0][0]);
        self::assertSame('https://collect.example.com/purchase', $this->requests[0][1]);
        self::assertContains('Authorization: Bearer secret-token', $this->requests[0][2]['headers']);
        self::assertSame(1700000000, $context->getSentAt());
        self::assertStringContainsString('"id":"SO-000000123"', (string) $this->requests[0][2]['body']);
    }

    public function testUnpaidOrderIsNotSent(): void
    {
        $handler = $this->handler(new OrderContext(42, true, true, null, null, null, null, 100), $this->paidOrder('awaiting_payment'), [new MockResponse('')]);

        $handler(new SendOrderComplete(42));

        self::assertSame([], $this->requests);
    }

    public function testNoContextMeansNoConsentAndNothingIsSent(): void
    {
        $handler = $this->handler(null, $this->paidOrder(), [new MockResponse('')]);

        $handler(new SendOrderComplete(42));

        self::assertSame([], $this->requests);
    }

    public function testRefusalThrowsSoTheTransportRetriesAndNothingIsMarked(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100);
        $handler = $this->handler($context, $this->paidOrder(), [new MockResponse('no', ['http_code' => 401])]);

        try {
            $handler(new SendOrderComplete(42));
            self::fail('Expected an exception.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('401', $exception->getMessage());
        }
        self::assertNull($context->getSentAt());
    }

    public function testNoUrlOrNoTokenSendsNothing(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100);
        $handler = $this->handler($context, $this->paidOrder(), [new MockResponse('')], ['server_token' => null]);

        $handler(new SendOrderComplete(42));

        self::assertSame([], $this->requests);
    }

    public function testOffMeansNothing(): void
    {
        $context = new OrderContext(42, true, true, null, null, null, null, 100);
        $handler = $this->handler($context, $this->paidOrder(), [new MockResponse('')], [], false);

        $handler(new SendOrderComplete(42));

        self::assertSame([], $this->requests);
    }

    public function testPrivateCustomerIpWarnsAboutTrustedProxiesWithoutLoggingTheIp(): void
    {
        $logger = new class () extends \Psr\Log\AbstractLogger {
            /** @var list<array{string, array<mixed>}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = [(string) $message, $context];
            }
        };
        $handler = $this->handler(new OrderContext(42, true, true, null, null, null, null, 100), $this->paidOrder('paid', 'WEB', '172.18.0.0'), [new MockResponse('{}')], [], true, $logger);

        $handler(new SendOrderComplete(42));

        self::assertCount(1, $logger->records);
        self::assertStringContainsString('SYMFONY_TRUSTED_PROXIES', $logger->records[0][0]);
        self::assertStringNotContainsString('172.18', json_encode($logger->records, JSON_THROW_ON_ERROR));
        self::assertCount(1, $this->requests);
    }

    public function testPublicCustomerIpDoesNotWarn(): void
    {
        $logger = new class () extends \Psr\Log\AbstractLogger {
            public int $count = 0;

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                ++$this->count;
            }
        };
        $handler = $this->handler(new OrderContext(42, true, true, null, null, null, null, 100), $this->paidOrder(), [new MockResponse('{}')], [], true, $logger);

        $handler(new SendOrderComplete(42));

        self::assertSame(0, $logger->count);
    }

    /**
     * @param list<MockResponse>   $responses
     * @param array<string, mixed> $override
     */
    private function handler(?OrderContext $context, OrderInterface $order, array $responses, array $override = [], bool $enabled = true, ?\Psr\Log\LoggerInterface $logger = null): SendOrderCompleteHandler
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

        return new SendOrderCompleteHandler(
            $orders,
            $entityManager,
            new ServerEventBuilder(new CheckoutTagger(new AttributeBuilder(), 'SO-')),
            new ChannelSettings($override + $defaults),
            new TaggingSwitch(true, []),
            $client,
            new MockClock('@1700000000'),
            $logger ?? new NullLogger(),
            $enabled,
        );
    }
}
