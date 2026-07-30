<?php

declare(strict_types=1);

namespace Filecheck\Webhook;

use Filecheck\Data\WebhookEvent;
use Filecheck\Exception\WebhookSignatureException;

/**
 * Webhook helper.
 *
 * IMPORTANT — signing status: Filecheck's per-job `job.completed` webhooks
 * are delivered UNSIGNED today; the signature scheme is not finalized. This
 * helper is structured so that when signing ships (expected:
 * `x-filecheck-signature: <hex>` = HMAC-SHA256 over the raw body),
 * verification becomes the default without breaking changes. Until then,
 * pass `['verify' => false]` — an explicit, temporary escape hatch.
 *
 * Always pass the RAW request body (`file_get_contents('php://input')`,
 * `$request->getContent()` in Laravel/Symfony) — never a re-serialized
 * parsed object.
 */
final class Webhooks
{
    /**
     * @param array{verify?: bool} $options
     */
    public static function constructEvent(
        string $rawBody,
        ?string $signatureHeader = null,
        ?string $secret = null,
        array $options = [],
    ): WebhookEvent {
        $verified = false;
        if ($secret !== null && $secret !== '' && $signatureHeader !== null && $signatureHeader !== '') {
            $expected = self::computeSignature($secret, $rawBody);
            if (!hash_equals($expected, trim($signatureHeader))) {
                throw new WebhookSignatureException('Webhook signature verification failed');
            }
            $verified = true;
        } elseif (($options['verify'] ?? true) !== false) {
            throw new WebhookSignatureException(
                'Webhook payload has no verifiable signature. Filecheck webhooks are not yet signed — '
                . "pass ['verify' => false] to accept unsigned payloads (temporary until the signing scheme ships).",
            );
        }

        $payload = json_decode($rawBody, true);
        if (!\is_array($payload)) {
            throw new WebhookSignatureException('Webhook body is not valid JSON');
        }

        // Payloads carry no event-type envelope; detect from shape.
        if (\is_array($payload['taskIds'] ?? null) && isset($payload['finalized']) && \is_array($payload['tasks'] ?? null)) {
            return new WebhookEvent(WebhookEvent::TYPE_JOB_COMPLETED, $payload, $verified);
        }
        if (\is_int($payload['taskCount'] ?? null)) {
            return new WebhookEvent(WebhookEvent::TYPE_JOB_CREATED, $payload, $verified);
        }

        return new WebhookEvent(WebhookEvent::TYPE_UNKNOWN, $payload, $verified);
    }

    public static function computeSignature(string $secret, string $rawBody): string
    {
        return hash_hmac('sha256', $rawBody, $secret);
    }
}
