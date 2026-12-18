<?php

namespace App\Http\Controllers;

use App\Jobs\CaptureLeadSquaredInquiry;
use App\Models\Inquiry;
use App\Support\InquiryProtection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class InquiryController extends Controller
{
    public function store(Request $request, InquiryProtection $protection): RedirectResponse|JsonResponse
    {
        $newsletter = $request->input('submission_type') === 'newsletter';

        if ($request->filled('contact_fax')) {
            return $this->received($request, newsletter: $newsletter);
        }

        if ($newsletter) {
            $data = $request->validate([
                'email' => ['required', 'email', 'max:255'],
                'cf-turnstile-response' => ['nullable', 'string', 'max:2048'],
            ]);
            $protection->verify($request);

            return $this->saveInquiry($request, $protection, [
                'email' => strtolower(trim($data['email'])),
                'name' => '',
                'message' => 'Newsletter signup',
                'page_source' => 'newsletter',
            ], newsletter: true);
        }

        $data = $request->validate([
            'cf-turnstile-response' => ['nullable', 'string', 'max:2048'],
            'page_source' => ['nullable', 'string', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'max:255'],
            'country_other' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:10000'],
            'product_types' => ['nullable', 'array'],
            'pre_process' => ['nullable', 'array'],
            'freezing_equipment' => ['nullable', 'array'],
            'heating_equipment' => ['nullable', 'array'],
            'equipment_options' => ['nullable', 'array'],
            'product_type' => ['nullable', 'string', 'max:255'],
            'equipment_interest' => ['nullable', 'string', 'max:255'],
            'business_type' => ['nullable', 'string', 'max:255'],
            'production' => ['nullable', 'string', 'max:255'],
            'referral' => ['nullable', 'string', 'max:255'],
            'machine_serial_no' => ['nullable', 'string', 'max:255'],
            'others_specify' => ['nullable', 'string', 'max:255'],
            'part_serial_no' => ['nullable', 'array'],
            'part_serial_no.*' => ['nullable', 'string', 'max:255'],
            'quantity_required' => ['nullable', 'array'],
            'quantity_required.*' => ['nullable', 'integer', 'min:1'],
        ]);

        $protection->verify($request);
        unset($data['cf-turnstile-response']);
        $data['email'] = strtolower(trim($data['email']));

        $partLines = collect($data['part_serial_no'] ?? [])
            ->map(fn ($serial, $i) => [
                'serial_no' => $serial,
                'quantity' => $data['quantity_required'][$i] ?? null,
            ])
            ->filter(fn ($line) => filled($line['serial_no']))
            ->values()
            ->all();

        unset($data['part_serial_no'], $data['quantity_required']);

        $data['part_lines'] = $partLines ?: null;

        if (filled($data['others_specify'] ?? null)) {
            $data['message'] = trim(($data['message'] ?? '')."\nOthers: ".$data['others_specify']);
        }

        unset($data['others_specify']);

        if (blank($data['message'] ?? null) && empty($partLines) && blank($data['machine_serial_no'] ?? null)) {
            throw ValidationException::withMessages(['message' => 'Please describe your requirement or add the part details you need.']);
        }
        $data['message'] = $data['message'] ?? '';

        return $this->saveInquiry($request, $protection, $data);
    }

    private function saveInquiry(Request $request, InquiryProtection $protection, array $data, bool $newsletter = false): RedirectResponse|JsonResponse
    {
        $duplicateKey = $protection->duplicateKey($data);
        if (! Cache::add($duplicateKey, true, 600)) {
            return $this->received($request, true, $newsletter);
        }

        try {
            $inquiry = Inquiry::create($data);
        } catch (\Throwable $exception) {
            Cache::forget($duplicateKey);
            throw $exception;
        }

        if (filled(config('services.leadsquared.access_key')) && filled(config('services.leadsquared.secret_key'))) {
            try {
                CaptureLeadSquaredInquiry::dispatch($inquiry->id)
                    ->onConnection('database')
                    ->onQueue('leadsquared');
            } catch (\Throwable) {
                Log::error('Could not queue LeadSquared capture.', ['inquiry_id' => $inquiry->id]);
            }
        }

        return $this->received($request, newsletter: $newsletter);
    }

    private function received(Request $request, bool $duplicate = false, bool $newsletter = false): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => match (true) {
                    $newsletter => 'Thank you for signing up for updates.',
                    $duplicate => 'We have already received this enquiry. There is no need to resend it.',
                    default => 'Thank you — your enquiry has been received. Our team will get back to you shortly.',
                },
            ]);
        }

        return back()->with($newsletter ? 'newsletter_sent' : 'inquiry_sent', true);
    }
}
