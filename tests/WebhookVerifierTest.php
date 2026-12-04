<?php

declare(strict_types=1);

use DKBSign\Support\WebhookVerifier;
use PHPUnit\Framework\TestCase;

final class WebhookVerifierTest extends TestCase
{
    public function test_accepts_a_valid_signature(): void
    {
        $secret = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
        $body = '{"event":"envelope.completed","batch_id":"b1"}';
        $t = 1_700_000_000;
        $v1 = hash_hmac('sha256', $t.'.'.$body, $secret);
        $header = 't='.$t.',v1='.$v1;

        $this->assertTrue(WebhookVerifier::verify($secret, $body, $header, 300, $t));
    }

    public function test_rejects_tampered_body(): void
    {
        $secret = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
        $t = 1_700_000_000;
        $v1 = hash_hmac('sha256', $t.'.{"ok":true}', $secret);

        $this->assertFalse(
            WebhookVerifier::verify($secret, '{"ok":false}', 't='.$t.',v1='.$v1, 300, $t)
        );
    }

    public function test_rejects_skewed_timestamp(): void
    {
        $secret = 's';
        $t = 1_700_000_000;
        $body = '{}';
        $v1 = hash_hmac('sha256', $t.'.'.$body, $secret);

        $this->assertFalse(
            WebhookVerifier::verify($secret, $body, 't='.$t.',v1='.$v1, 60, $t + 120)
        );
    }

    public function test_parse_header_requires_t_and_v1(): void
    {
        $this->assertNull(WebhookVerifier::parseHeader('v1=abc'));
        $this->assertSame(
            ['t' => 12, 'v1' => 'abc'],
            WebhookVerifier::parseHeader('t=12,v1=abc')
        );
    }
}
