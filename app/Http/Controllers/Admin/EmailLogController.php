<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Services\EmailDispatchService;
use App\Services\EmailQuotaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EmailLogController extends Controller
{
    public function __construct(
        protected EmailQuotaService $quotaService,
        protected EmailDispatchService $dispatchService,
    ) {}

    /**
     * Display the Email Delivery & Hostinger Quota Dashboard.
     */
    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $emailType = trim((string) $request->query('email_type', ''));
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));
        $search = trim((string) $request->query('search', ''));

        $query = EmailLog::with('emailable')->latest('id');

        if ($status !== '' && in_array($status, [
            EmailLog::STATUS_PENDING,
            EmailLog::STATUS_SENDING,
            EmailLog::STATUS_ACCEPTED,
            EmailLog::STATUS_FAILED,
            EmailLog::STATUS_UNCERTAIN,
        ], true)) {
            $query->where('status', $status);
        }

        if ($emailType !== '') {
            $query->where('email_type', $emailType);
        }

        if ($dateFrom !== '') {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== '') {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('recipient_email', 'like', "%{$search}%")
                    ->orWhere('subject', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate(25)->withQueryString();

        $counts = [
            'all' => EmailLog::count(),
            'pending' => EmailLog::whereIn('status', [EmailLog::STATUS_PENDING, EmailLog::STATUS_SENDING])->count(),
            'accepted' => EmailLog::where('status', EmailLog::STATUS_ACCEPTED)->count(),
            'failed' => EmailLog::where('status', EmailLog::STATUS_FAILED)->count(),
            'uncertain' => EmailLog::where('status', EmailLog::STATUS_UNCERTAIN)->count(),
        ];

        $emailTypes = [
            'order_new_admin' => 'New Order (Admin)',
            'invoice' => 'Paid Invoice + PDF',
            'order_status' => 'Order Status Update',
            'inquiry_new_admin' => 'New Enquiry (Admin)',
            'inquiry_reply' => 'Enquiry Reply',
            'admin_otp' => 'Admin Login OTP',
            'customer_otp' => 'Customer Signup OTP',
        ];

        return view('admin.email-logs.index', [
            'logs' => $logs,
            'counts' => $counts,
            'quota' => $this->quotaService->getUsageSummary(),
            'emailTypes' => $emailTypes,
            'filters' => [
                'status' => $status,
                'email_type' => $emailType,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'search' => $search,
            ],
        ]);
    }

    /**
     * Manually retry a failed (or explicitly confirmed uncertain) email.
     */
    public function retry(Request $request, EmailLog $emailLog): RedirectResponse
    {
        $confirmUncertain = $request->boolean('confirm_uncertain');

        $result = $this->dispatchService->retryEmailLog($emailLog, confirmUncertain: $confirmUncertain);

        if (! $result['success']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }
}
