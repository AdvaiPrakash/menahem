<?php

namespace App\Http\Controllers;

use App\Models\Inquiry;
use App\Rules\PhoneNumber;
use App\Services\CustomerLeadService;
use App\Services\InquiryReplyService;
use App\Support\PhoneNumberNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InquirySubmissionController extends Controller
{
    public function __construct(
        protected InquiryReplyService $replyService,
        protected CustomerLeadService $leadService
    ) {}

    /**
     * Handle public form submissions (newsletter, curtain measurements, contact).
     */
    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:255'],
            'phone' => ['required_without:email', 'nullable', 'string', 'max:30', new PhoneNumber],
            'type' => ['nullable', 'string', 'max:50'],
            'subject' => ['nullable', 'string', 'max:255'],
            'product_name' => ['nullable', 'string', 'max:255'],
            'message' => ['nullable', 'string', 'max:2000'],
            'details' => ['nullable', 'array', 'max:20'],
            'details.*' => ['nullable', 'string', 'max:500'],
        ], [
            'email.required_without' => 'Please provide an email address or a valid mobile number.',
            'phone.required_without' => 'Please provide a valid mobile number or an email address.',
        ]);

        $normalizedPhone = ! empty($validated['phone'])
            ? (PhoneNumberNormalizer::normalize($validated['phone']) ?? trim((string) $validated['phone']))
            : null;

        // Name fallback for newsletter/quick subscribes
        $name = ! empty(trim((string) ($validated['name'] ?? '')))
            ? trim((string) $validated['name'])
            : (! empty($validated['email']) ? explode('@', $validated['email'])[0] : 'Website Visitor');

        $inquiry = Inquiry::create([
            'name' => $name,
            'email' => ! empty($validated['email']) ? strtolower(trim((string) $validated['email'])) : null,
            'phone' => $normalizedPhone,
            'type' => $validated['type'] ?? 'general',
            'subject' => $validated['subject'] ?? null,
            'product_name' => $validated['product_name'] ?? null,
            'message' => $validated['message'] ?? null,
            'details' => $validated['details'] ?? null,
            'status' => 'new',
            'notification_status' => 'pending',
        ]);

        $this->leadService->recordLeadFromInquiry($inquiry);
        $this->replyService->sendAdminNotification($inquiry);

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Thank you! Your inquiry has been received. Our team will get back to you shortly.',
                'inquiry_id' => $inquiry->id,
            ]);
        }

        return back()->with('success', 'Thank you! Your inquiry has been received. Our team will get back to you shortly.');
    }
}
