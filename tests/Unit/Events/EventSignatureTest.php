<?php

declare(strict_types=1);

namespace Abeon\SDK\Tests\Unit\Events;

use Abeon\SDK\Auth\AuthContext;
use Abeon\SDK\Auth\JwksClient;
use Abeon\SDK\Auth\JwtValidator;
use Abeon\SDK\Client\ServiceTokenProvider;
use Abeon\SDK\Config\AbeonConfig;
use Abeon\SDK\Events\Event;
use Abeon\SDK\Events\EventConsumer;
use Abeon\SDK\Events\EventHandler;
use Abeon\SDK\Events\EventSignature;
use Abeon\SDK\Events\ProcessedEvents;
use Abeon\SDK\Events\RabbitMq;
use Abeon\SDK\Exceptions\AuthException;
use Abeon\SDK\Logging\CorrelationContext;
use Abeon\SDK\Tenancy\TenantContext;
use Firebase\JWT\JWT;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class EventSignatureTest extends TestCase
{
    /** @var array<string, array{pem: string, jwk: array<string, mixed>}> */
    private static array $keys = [];

    protected function tearDown(): void
    {
        JWT::$leeway = 0;

        parent::tearDown();
    }

    public function test_a_signed_envelope_verifies_to_its_publisher_and_organisation(): void
    {
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7));

        $this->assertIsString($envelope['signature']);
        $this->assertSame(['source' => 'crm', 'org_id' => 7], $this->verifier()->verify($envelope));
    }

    public function test_signing_leaves_the_rest_of_the_envelope_alone(): void
    {
        $original = $this->envelope('crm', 7);
        $signed = $this->signer('crm', 'crm-kid')->sign($original);

        unset($signed['signature']);

        $this->assertSame($original, $signed);
    }

    public function test_a_signature_survives_the_wire(): void
    {
        $signed = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7, ['amount' => 10.0, 'url' => 'https://x/ł', 'nested' => ['b' => 1, 'a' => []]]));
        $received = json_decode((string) json_encode($signed, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);

        $this->assertSame(['source' => 'crm', 'org_id' => 7], $this->verifier()->verify($received));
    }

    public function test_a_platform_service_signs_without_an_organisation(): void
    {
        $envelope = $this->signer('unified', 'unified-kid')->sign($this->envelope('unified', null));

        $this->assertSame(['source' => 'unified', 'org_id' => null], $this->verifier()->verify($envelope));
    }

    public function test_an_unsigned_envelope_is_not_verified(): void
    {
        $this->assertNull($this->verifier()->verify($this->envelope('crm', 7)));
    }

    public function test_without_a_service_key_the_envelope_goes_out_unsigned(): void
    {
        $signer = new EventSignature(new AbeonConfig(new Repository(['abeon' => ['service' => ['name' => 'crm']]])));

        $this->assertArrayNotHasKey('signature', $signer->sign($this->envelope('crm', 7)));
    }

    public function test_tampered_data_is_rejected(): void
    {
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7));
        $envelope['data']['target']['user_id'] = 99;

        $this->expectRejection($envelope, 'content');
    }

    public function test_a_tampered_organisation_is_rejected(): void
    {
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7));
        $envelope['org_id'] = null;

        $this->expectRejection($envelope, 'org_id');
    }

    public function test_a_tampered_source_is_rejected(): void
    {
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7));
        $envelope['source'] = 'auth';

        $this->expectRejection($envelope, 'source');
    }

    public function test_a_key_of_another_owner_is_rejected(): void
    {
        $envelope = $this->signer('auth', 'crm-kid')->sign($this->envelope('auth', 7));

        $this->expectRejection($envelope, "belongs to 'crm'");
    }

    public function test_an_organisation_bound_key_cannot_claim_another_organisation(): void
    {
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 8));

        $this->expectRejection($envelope, 'bound to organisation 7');
    }

    public function test_an_organisation_bound_key_cannot_claim_platform(): void
    {
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', null));

        $this->expectRejection($envelope, 'bound to organisation 7');
    }

    public function test_a_service_token_is_not_an_event_signature(): void
    {
        $token = (new ServiceTokenProvider($this->signingConfig('crm', 'crm-kid')))->token(7);
        $envelope = $this->envelope('crm', 7) + ['signature' => $token];

        $this->expectRejection($envelope, 'aud');
    }

    public function test_the_consumer_hands_a_verified_event_to_its_handler(): void
    {
        $handler = $this->recordingHandler();
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7));

        $this->deliver($this->consumer($handler), $envelope, 'basic_ack');

        $this->assertTrue($handler->event?->isVerified());
        $this->assertSame('crm', $handler->event?->verifiedSource);
        $this->assertSame(7, $handler->event?->verifiedOrgId);
    }

    public function test_the_consumer_dead_letters_a_tampered_event(): void
    {
        $handler = $this->recordingHandler();
        $envelope = $this->signer('crm', 'crm-kid')->sign($this->envelope('crm', 7));
        $envelope['data']['target']['user_id'] = 99;

        $this->deliver($this->consumer($handler), $envelope, 'basic_nack');

        $this->assertNull($handler->event);
    }

    public function test_the_consumer_passes_an_unsigned_event_as_unverified(): void
    {
        $handler = $this->recordingHandler();

        $this->deliver($this->consumer($handler), $this->envelope('crm', 7), 'basic_ack');

        $this->assertFalse($handler->event?->isVerified());
        $this->assertNull($handler->event?->verifiedOrgId);
    }

    public function test_the_consumer_dead_letters_an_unsigned_event_when_signatures_are_required(): void
    {
        $handler = $this->recordingHandler();

        $this->deliver($this->consumer($handler, requireSignature: true), $this->envelope('crm', 7), 'basic_nack');

        $this->assertNull($handler->event);
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    private function expectRejection(array $envelope, string $reason): void
    {
        try {
            $this->verifier()->verify($envelope);
            $this->fail('verified a forged envelope');
        } catch (AuthException $e) {
            $this->assertStringContainsString($reason, $e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function envelope(string $source, ?int $orgId, array $data = ['target' => ['user_id' => 5]]): array
    {
        return [
            'event_id'   => 'e1',
            'event_type' => $source.'.notification.requested',
            'timestamp'  => '2026-12-28T10:00:00.000Z',
            'source'     => $source,
            'version'    => '1.0',
            'org_id'     => $orgId,
            'actor'      => ['type' => 'system'],
            'data'       => $data,
            'metadata'   => ['correlation_id' => 'c1'],
        ];
    }

    private function signer(string $service, string $kid): EventSignature
    {
        return new EventSignature($this->signingConfig($service, $kid));
    }

    private function signingConfig(string $service, string $kid): AbeonConfig
    {
        return new AbeonConfig(new Repository(['abeon' => [
            'service' => ['name' => $service],
            'auth'    => ['audience' => 'abeon', 'service_jwt' => ['private_key' => self::key($kid)['pem'], 'kid' => $kid]],
        ]]));
    }

    private function verifier(): EventSignature
    {
        $config = new AbeonConfig(new Repository(['abeon' => ['auth' => ['issuer' => 'abeon-auth', 'audience' => 'abeon']]]));

        return new EventSignature($config, new JwtValidator($this->jwks(), $config));
    }

    private function jwks(): JwksClient
    {
        $keys = [
            'crm-kid'     => self::key('crm-kid')['jwk'] + [JwtValidator::JWK_OWNER => 'crm', JwtValidator::JWK_ORG => 7],
            'unified-kid' => self::key('unified-kid')['jwk'] + [JwtValidator::JWK_OWNER => 'unified'],
        ];

        return new class($keys) extends JwksClient
        {
            /**
             * @param  array<string, array<string, mixed>>  $fixed
             */
            public function __construct(private readonly array $fixed)
            {
            }

            public function findKey(string $kid): ?array
            {
                return $this->fixed[$kid] ?? null;
            }

            public function flush(): void
            {
            }
        };
    }

    /**
     * @return array{pem: string, jwk: array<string, mixed>}
     */
    private static function key(string $kid): array
    {
        if (! isset(self::$keys[$kid])) {
            $res = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            self::assertNotFalse($res);
            openssl_pkey_export($res, $pem);
            $rsa = openssl_pkey_get_details($res)['rsa'];
            $b64u = static fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');

            self::$keys[$kid] = ['pem' => $pem, 'jwk' => [
                'kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $kid,
                'n' => $b64u($rsa['n']), 'e' => $b64u($rsa['e']),
            ]];
        }

        return self::$keys[$kid];
    }

    private function recordingHandler(): object
    {
        return new class implements EventHandler
        {
            public ?Event $event = null;

            public function subscribesTo(): array
            {
                return ['*.notification.requested'];
            }

            public function handle(Event $event): void
            {
                $this->event = $event;
            }
        };
    }

    private function consumer(EventHandler $handler, bool $requireSignature = false): EventConsumer
    {
        $processed = $this->createMock(ProcessedEvents::class);
        $processed->method('isProcessed')->willReturn(false);

        $config = new AbeonConfig(new Repository(['abeon' => [
            'service' => ['name' => 'unified'],
            'auth'    => ['issuer' => 'abeon-auth', 'audience' => 'abeon'],
            'events'  => ['require_signature' => $requireSignature],
        ]]));

        return (new EventConsumer(
            rabbit:      $this->createMock(RabbitMq::class),
            processed:   $processed,
            correlation: new CorrelationContext(),
            tenants:     new TenantContext(new AuthContext()),
            container:   new Container(),
            config:      $config,
            signatures:  new EventSignature($config, new JwtValidator($this->jwks(), $config)),
        ))->withHandlers([$handler]);
    }

    /**
     * @param  array<string, mixed>  $envelope
     */
    private function deliver(EventConsumer $consumer, array $envelope, string $expected): void
    {
        $channel = $this->createMock(AMQPChannel::class);
        $channel->expects($this->once())->method($expected);
        $channel->expects($this->never())->method($expected === 'basic_ack' ? 'basic_nack' : 'basic_ack');

        $message = new AMQPMessage((string) json_encode($envelope));
        $message->setDeliveryTag(1);

        (new ReflectionMethod(EventConsumer::class, 'onMessage'))->invoke($consumer, $message, $channel);
    }
}
