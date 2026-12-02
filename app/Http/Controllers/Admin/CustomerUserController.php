<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class CustomerUserController extends Controller
{
    /**
     * Display a paginated list of registered customer users.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $type = trim((string) $request->query('type', ''));

        $query = User::query()
            ->where('role', UserRole::Customer)
            ->withCount('orders');

        if ($search !== '') {
            $query->where(function ($sub) use ($search): void {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if (in_array($type, ['registered', 'google'], true)) {
            $query->where('customer_type', $type);
        }

        $customers = $query->latest('created_at')->paginate(20)->withQueryString();

        return view('admin.customers.index', [
            'customers' => $customers,
            'search' => $search,
            'type' => $type,
        ]);
    }

    /**
     * Display a dedicated User Profile Details page for a registered customer.
     */
    public function show(User $user): View
    {
        abort_unless($user->isCustomer(), 404);

        $user->load([
            'customerLead',
            'orders' => fn ($query) => $query->latest('created_at')->take(15),
        ]);
        $user->loadCount('orders');

        return view('admin.customers.show', [
            'customer' => $user,
        ]);
    }

    /**
     * Securely reset/change a registered customer's password (Administrator only).
     */
    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isCustomer(), 404);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $admin = Auth::guard('admin')->user();
        $adminName = $admin?->name ?? 'Administrator';

        Log::info('Admin reset customer account password', [
            'admin_id' => $admin?->id,
            'admin_email' => $admin?->email,
            'customer_id' => $user->id,
            'customer_email' => $user->email,
            'ip' => $request->ip(),
        ]);

        AdminNotification::create([
            'event_key' => 'customer_password_reset:'.$user->id.':'.Carbon::now()->timestamp,
            'type' => 'security',
            'event_name' => 'customer_password_reset',
            'subject_type' => User::class,
            'subject_id' => $user->id,
            'title' => 'Customer Password Reset',
            'message' => "Password updated for {$user->email} by {$adminName}.",
            'url' => route('admin.customers.show', $user),
            'payload' => [
                'admin_id' => $admin?->id,
                'customer_id' => $user->id,
                'customer_email' => $user->email,
                'ip' => $request->ip(),
            ],
            'occurred_at' => Carbon::now(),
        ]);

        return redirect()->route('admin.customers.show', $user)
            ->with('success', "Password for '{$user->email}' has been updated securely.");
    }
}
