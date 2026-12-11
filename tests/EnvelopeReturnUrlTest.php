<?php

declare(strict_types=1);

use DKBSign\DKBSign;
use DKBSign\Enums\FieldType;
use DKBSign\Enums\SignatureLevel;
use DKBSign\Enums\SignatureOrder;
use DKBSign\Support\Position;
use DKBSign\Support\Signer;
use PHPUnit\Framework\TestCase;

final class EnvelopeReturnUrlTest extends TestCase
{
    public function test_return_url_is_included_in_envelope_payload(): void
    {
        $payload = $this->envelopePayload(
            returnUrl: 'https://integrator.example/after-sign',
        );

        $this->assertSame('https://integrator.example/after-sign', $payload['return_url']);
        $this->assertSame('NDA', $payload['title']);
        $this->assertSame(SignatureOrder::ORDERED->value, $payload['signing_order']);
        $this->assertSame(SignatureLevel::ADVANCED->value, $payload['signature_level']);
        $this->assertCount(1, $payload['signers']);
    }

    public function test_blank_return_url_is_omitted_from_payload(): void
    {
        $payload = $this->envelopePayload(returnUrl: '   ');

        $this->assertArrayNotHasKey('return_url', $payload);
    }

    public function test_null_return_url_is_omitted_from_payload(): void
    {
        $payload = $this->envelopePayload(returnUrl: null);

        $this->assertArrayNotHasKey('return_url', $payload);
    }

    /**
     * @return array<string, mixed>
     */
    private function envelopePayload(?string $returnUrl): array
    {
        $client = new DKBSign('https://example.test', 'test-token')
            ->setEnvelopeTitle('NDA')
            ->setEnvelopeDescription('Please sign')
            ->setSignatureOrder(SignatureOrder::ORDERED->value)
            ->setSignatureLevel(SignatureLevel::ADVANCED->value)
            ->setReturnUrl($returnUrl)
            ->setSigners([
                new Signer(
                    firstName: 'Jane',
                    lastName: 'Doe',
                    email: 'jane@example.com',
                    phone: '+2250700000001',
                    priority: 1,
                    positions: [
                        new Position(
                            x: 120,
                            y: 200,
                            width: 200,
                            height: 70,
                            page: 0,
                            fieldType: FieldType::SIGNATURE->value,
                        ),
                    ],
                ),
            ]);

        $method = new ReflectionMethod(DKBSign::class, 'buildEnvelopePayload');

        /** @var array<string, mixed> $payload */
        $payload = $method->invoke($client);

        return $payload;
    }
}
