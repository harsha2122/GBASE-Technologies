<?php

namespace App\Jobs;

use App\Models\Inquiry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class CaptureLeadSquaredInquiry implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public int $timeout = 20;

    public function __construct(public int $inquiryId) {}

    public function handle(): void
    {
        $inquiry = Inquiry::findOrFail($this->inquiryId);
        $accessKey = config('services.leadsquared.access_key');
        $secretKey = config('services.leadsquared.secret_key');

        if (blank($accessKey) || blank($secretKey)) {
            $this->fail(new RuntimeException('LeadSquared credentials are missing.'));

            return;
        }

        $attributes = [
            'SearchBy' => 'EmailAddress',
            'EmailAddress' => $inquiry->email,
            'FirstName' => $inquiry->name,
            'Phone' => $inquiry->phone,
            'Company' => $inquiry->company,
        ];
        $payload = [];
        foreach ($attributes as $attribute => $value) {
            if (filled($value)) {
                $payload[] = ['Attribute' => $attribute, 'Value' => $value];
            }
        }

        try {
            $response = Http::acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(5)
                ->timeout(12)
                ->withQueryParameters(['accessKey' => $accessKey, 'secretKey' => $secretKey])
                ->post('https://api-in21.leadsquared.com/v2/LeadManagement.svc/Lead.Capture', $payload);
        } catch (ConnectionException) {
            throw new RuntimeException('LeadSquared connection failed.');
        }

        if ($response->successful() && $response->json('Status') === 'Success') {
            return;
        }

        $error = new RuntimeException('LeadSquared capture failed (HTTP '.$response->status().').');

        if ($response->serverError() || $response->status() === 429) {
            throw $error;
        }

        $this->fail($error);
    }
}
