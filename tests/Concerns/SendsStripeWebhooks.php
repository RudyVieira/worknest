<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

trait SendsStripeWebhooks
{
    protected function configureStripe(): void
    {
        config([
            'services.stripe.key' => 'pk_test_x',
            'services.stripe.secret' => 'sk_test_x',
            'services.stripe.webhook.secret' => 'whsec_test',
        ]);
    }

    /**
     * Send an event signed the way Stripe does it.
     */
    protected function sendWebhook(string $type, array $object, string $secret = 'whsec_test'): TestResponse
    {
        $payload = json_encode(['id' => 'evt_1', 'object' => 'event', 'type' => $type, 'data' => ['object' => $object]]);
        $timestamp = time();

        return $this->call('POST', '/webhook/stripe', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$payload}", $secret),
        ], content: $payload);
    }
}
