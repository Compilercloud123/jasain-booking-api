<?php

namespace App\Services;

use Aws\Sqs\SqsClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Config;

class SQSService
{
    protected ?SqsClient $client = null;
    protected string $queueUrl;

    public function __construct()
    {
        $this->queueUrl = config('services.sqs.queue_url');
        $region = config('services.sqs.region', 'ap-southeast-3');
        $key = config('services.sqs.key');
        $secret = config('services.sqs.secret');

        $this->client = new SqsClient([
            'version' => 'latest',
            'region' => $region,
            'credentials' => [
                'key' => $key,
                'secret' => $secret,
            ],
        ]);
    }

    public function sendBookingEvent(array $event): bool
    {
        try {
            $result = $this->client->sendMessage([
                'QueueUrl' => $this->queueUrl,
                'MessageBody' => json_encode([
                    'event_type' => 'booking_created',
                    'timestamp' => now()->toIso8601String(),
                    'data' => $event,
                ]),
                'MessageGroupId' => 'booking-events',
            ]);

            Log::info('Booking event sent to SQS', [
                'message_id' => $result->get('MessageId'),
                'booking_id' => $event['booking_id'] ?? 'unknown',
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send booking event to SQS', [
                'error' => $e->getMessage(),
                'event' => $event,
            ]);
            return false;
        }
    }
}
