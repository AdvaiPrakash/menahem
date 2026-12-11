<?php

use App\Http\Controllers\Admin\AccountsController as AdminAccountsController;
use App\Http\Controllers\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\ClearanceSaleController as AdminClearanceSaleController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\CustomerLeadController as AdminCustomerLeadController;
use App\Http\Controllers\Admin\CustomerUserController as AdminCustomerUserController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EmailLogController as AdminEmailLogController;
use App\Http\Controllers\Admin\InfluencerController as AdminInfluencerController;
use App\Http\Controllers\Admin\InquiryController as AdminInquiryController;
use App\Http\Controllers\Admin\ManualBillingController as AdminManualBillingController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PaymentSettingController as AdminPaymentSettingController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\PurchaseRecordController as AdminPurchaseRecordController;
use App\Http\Controllers\Admin\ShippingSettingController as AdminShippingSettingController;
use App\Http\Controllers\Admin\StockController as AdminStockController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\WebsiteManagementController as AdminWebsiteManagementController;
use App\Http\Controllers\Auth\CustomerAuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerAccountController;
use App\Http\Controllers\InquirySubmissionController;
use App\Http\Controllers\InvoiceDownloadController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RazorpayWebhookController;
use App\Http\Controllers\WishlistController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public Storefront Routes
|--------------------------------------------------------------------------
*/

Route::get('/', [LandingPageController::class, 'index'])->name('home');
Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
Route::get('/categories/{path}', [CategoryController::class, 'show'])->where('path', '.*')->name('categories.show');
Route::get('/products', [ProductController::class, 'index'])->name('products.index');
Route::get('/products/search', [ProductController::class, 'search'])->middleware('throttle:60,1')->name('products.search');
Route::get('/products/{id}', [ProductController::class, 'show'])->name('products.show');
Route::post('/inquiries', [InquirySubmissionController::class, 'store'])->middleware('throttle:15,1')->name('inquiries.store');

/*
|--------------------------------------------------------------------------
| Shopping Cart & Wishlist Routes
|--------------------------------------------------------------------------
*/

Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::patch('/cart/{id}', [CartController::class, 'update'])->name('cart.update');
Route::delete('/cart/{id}', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');
Route::post('/cart/sync', [CartController::class, 'sync'])->name('cart.sync');

Route::get('/wishlist', [WishlistController::class, 'index'])->name('wishlist.index');
Route::post('/wishlist/toggle', [WishlistController::class, 'toggle'])->name('wishlist.toggle');
Route::get('/wishlist/status', [WishlistController::class, 'status'])->name('wishlist.status');

/*
|--------------------------------------------------------------------------
| Customer Checkout & Razorpay Integration
|--------------------------------------------------------------------------
*/

Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
Route::get('/checkout/pincode-lookup', [CheckoutController::class, 'lookupPincode'])->middleware('throttle:60,1')->name('checkout.pincode-lookup');
Route::post('/checkout/validate-coupon', [CheckoutController::class, 'validateCoupon'])->middleware('throttle:30,1')->name('checkout.validate-coupon');
Route::post('/checkout/calculate', [CheckoutController::class, 'calculateTotals'])->name('checkout.calculate');
Route::post('/checkout/create-order', [CheckoutController::class, 'createOrder'])->middleware('throttle:20,1')->name('checkout.create-order');
Route::post('/checkout/verify-payment', [CheckoutController::class, 'verifyPayment'])->name('checkout.verify-payment');
Route::post('/checkout/payment-failed', [CheckoutController::class, 'recordPaymentFailure'])->name('checkout.payment-failed');
Route::get('/orders/{orderNumber}/confirmation', [CheckoutController::class, 'confirmation'])->name('checkout.confirmation');

// Invoices Download
Route::get('/invoices/download/{token}', [InvoiceDownloadController::class, 'downloadByToken'])->name('invoices.download.token');
Route::get('/account/orders/{orderNumber}/invoice', [InvoiceDownloadController::class, 'downloadForCustomer'])->middleware('auth')->name('account.orders.invoice');

// Razorpay Webhook
Route::post('/api/webhooks/razorpay', [RazorpayWebhookController::class, 'handle'])->name('webhooks.razorpay');

/*
|--------------------------------------------------------------------------
| Customer Authentication & Google OAuth
|--------------------------------------------------------------------------
*/

Route::post('/guest/start', [CustomerAuthController::class, 'startGuestSession'])->name('guest.start');
Route::post('/guest/end', [CustomerAuthController::class, 'endGuestSession'])->name('guest.end');

Route::middleware('guest')->group(function () {
    Route::get('/customer/login', [CustomerAuthController::class, 'showLoginForm'])->name('customer.login');
    Route::post('/customer/login', [CustomerAuthController::class, 'login'])->middleware('throttle:15,1')->name('customer.login.submit');
    Route::get('/customer/register', [CustomerAuthController::class, 'showRegisterForm'])->name('customer.register');
    Route::post('/customer/register', [CustomerAuthController::class, 'register'])->middleware('throttle:10,1')->name('customer.register.submit');
    Route::get('/customer/register/verify', [CustomerAuthController::class, 'showOtpVerificationForm'])->name('customer.register.verify');
    Route::post('/customer/register/verify', [CustomerAuthController::class, 'verifyRegistrationOtp'])->middleware('throttle:15,1')->name('customer.register.verify.submit');
    Route::post('/customer/register/resend-otp', [CustomerAuthController::class, 'resendRegistrationOtp'])->middleware('throttle:5,1')->name('customer.register.resend');
    Route::get('/auth/google', [CustomerAuthController::class, 'redirectToGoogle'])->name('auth.google');
    Route::get('/auth/google/callback', [CustomerAuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/customer/logout', [CustomerAuthController::class, 'logout'])->name('customer.logout');
    Route::get('/account', fn () => redirect()->route('account.orders'))->name('account.dashboard');
    Route::get('/account/orders', [CustomerAccountController::class, 'orders'])->name('account.orders');
    Route::get('/account/orders/{orderNumber}', [CustomerAccountController::class, 'showOrder'])->name('account.orders.show');
    Route::post('/account/orders/{orderNumber}/pay-now', [CustomerAccountController::class, 'payNow'])->name('account.orders.pay-now');
    Route::post('/account/orders/{orderNumber}/cancel', [CustomerAccountController::class, 'cancelOrder'])->name('account.orders.cancel');
});

/*
|--------------------------------------------------------------------------
| Admin Authentication Routes
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::get('/captcha', [AdminAuthController::class, 'captcha'])->name('captcha');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.submit');
    Route::get('/login/verify', [AdminAuthController::class, 'showOtpForm'])->name('login.verify');
    Route::post('/login/verify', [AdminAuthController::class, 'verifyOtp'])->name('login.verify.submit');
    Route::post('/login/resend-otp', [AdminAuthController::class, 'resendOtp'])->name('login.resend');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
});

/*
|--------------------------------------------------------------------------
| Protected Admin Panel Routes (RBAC)
|--------------------------------------------------------------------------
*/

Route::prefix('admin')->name('admin.')->middleware(['web', 'admin'])->group(function () {
    // Overview Dashboard
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/analytics', [AdminAnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/notifications/poll', [AdminNotificationController::class, 'poll'])->name('notifications.poll');
    Route::get('/notifications/stream', [AdminNotificationController::class, 'stream'])->name('notifications.stream');
    Route::get('/notifications/live-data', [AdminNotificationController::class, 'liveData'])->name('notifications.live-data');
    Route::post('/notifications/{notification}/read', [AdminNotificationController::class, 'markRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [AdminNotificationController::class, 'markAllRead'])->name('notifications.read-all');

    // Products Management
    Route::get('/products/lookup', [AdminProductController::class, 'lookup'])->name('products.lookup');
    Route::resource('products', AdminProductController::class)->except(['show']);
    Route::post('/products/{product}/stock', [AdminProductController::class, 'updateStock'])->name('products.update-stock');
    Route::patch('/products/{product}/toggle-active', [AdminProductController::class, 'toggleActive'])->name('products.toggle-active');
    Route::get('/products/{product}/barcode', [AdminProductController::class, 'barcode'])->name('products.barcode');
    Route::get('/products/{product}/barcode/pdf', [AdminProductController::class, 'barcodePdf'])->name('products.barcode.pdf');

    // Categories Management
    Route::resource('categories', AdminCategoryController::class)->except(['show']);
    Route::patch('/categories/{category}/toggle-status', [AdminCategoryController::class, 'toggleStatus'])->name('categories.toggle-status');

    // Module 2: Order Management, Manual Billing & Invoice Download
    Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::patch('/orders/{order}/status', [AdminOrderController::class, 'updateStatus'])->name('orders.status');
    Route::get('/orders/{order}/invoice', [AdminOrderController::class, 'downloadInvoice'])->name('orders.invoice');
    Route::get('/orders/{order}/address-label', [AdminOrderController::class, 'downloadAddressLabel'])->name('orders.address-label');
    Route::get('/orders/{order}/address-label/print', [AdminOrderController::class, 'printAddressLabel'])->name('orders.address-label.print');
    Route::get('/billing/create', [AdminManualBillingController::class, 'create'])->name('billing.create');
    Route::post('/billing', [AdminManualBillingController::class, 'store'])->name('billing.store');

    // Purchase Records
    Route::get('/purchases', [AdminPurchaseRecordController::class, 'index'])->name('purchases.index');
    Route::get('/purchases/create', [AdminPurchaseRecordController::class, 'create'])->name('purchases.create');
    Route::post('/purchases', [AdminPurchaseRecordController::class, 'store'])->name('purchases.store');
    Route::post('/purchases/quick-product', [AdminPurchaseRecordController::class, 'quickStoreProduct'])->name('purchases.quick-product');
    Route::get('/purchases/{purchase}', [AdminPurchaseRecordController::class, 'show'])->name('purchases.show');
    Route::post('/purchases/{purchase}/payments', [AdminPurchaseRecordController::class, 'storePayment'])->name('purchases.payments.store');
    Route::delete('/purchases/{purchase}', [AdminPurchaseRecordController::class, 'destroy'])->name('purchases.destroy');

    // Accounts & Ledger Management
    Route::get('/accounts', [AdminAccountsController::class, 'index'])->name('accounts.index');
    Route::get('/accounts/export-excel', [AdminAccountsController::class, 'exportExcel'])->name('accounts.export-excel');
    Route::get('/accounts/export-pdf', [AdminAccountsController::class, 'exportPdf'])->name('accounts.export-pdf');
    Route::post('/accounts/{order}/cancel', [AdminAccountsController::class, 'cancel'])->name('accounts.cancel');
    Route::get('/accounts/purchases', [AdminAccountsController::class, 'purchases'])->name('accounts.purchases');
    Route::get('/accounts/purchases/export-excel', [AdminAccountsController::class, 'exportPurchasesExcel'])->name('accounts.purchases.export-excel');
    Route::get('/accounts/purchases/export-pdf', [AdminAccountsController::class, 'exportPurchasesPdf'])->name('accounts.purchases.export-pdf');
    Route::get('/accounts/razorpay-charges', [AdminAccountsController::class, 'razorpayCharges'])->name('accounts.razorpay-charges');
    Route::get('/accounts/razorpay-charges/export-excel', [AdminAccountsController::class, 'exportRazorpayChargesExcel'])->name('accounts.razorpay-charges.export-excel');
    Route::get('/accounts/razorpay-charges/export-pdf', [AdminAccountsController::class, 'exportRazorpayChargesPdf'])->name('accounts.razorpay-charges.export-pdf');
    Route::post('/accounts/razorpay-charges/{transaction}/reconcile', [AdminAccountsController::class, 'reconcileRazorpayCharge'])->name('accounts.razorpay-charges.reconcile');

    // Module 1: Offer, Coupon & Clearance Sale Management
    Route::resource('coupons', AdminCouponController::class)->except(['show']);
    Route::patch('/coupons/{coupon}/toggle', [AdminCouponController::class, 'toggle'])->name('coupons.toggle');
    Route::get('/influencers', [AdminInfluencerController::class, 'index'])->name('influencers.index');
    Route::post('/influencers', [AdminInfluencerController::class, 'store'])->name('influencers.store');
    Route::put('/influencers/{influencer}', [AdminInfluencerController::class, 'update'])->name('influencers.update');
    Route::post('/influencers/{influencer}/payments', [AdminInfluencerController::class, 'storePayment'])->name('influencers.payments.store');
    Route::get('/influencers/export-csv', [AdminInfluencerController::class, 'exportCsv'])->name('influencers.export-csv');
    Route::get('/clearance-sale', [AdminClearanceSaleController::class, 'index'])->name('clearance.index');
    Route::post('/clearance-sale', [AdminClearanceSaleController::class, 'store'])->name('clearance.store');
    Route::put('/clearance-sale/{clearanceItem}', [AdminClearanceSaleController::class, 'update'])->name('clearance.update');
    Route::delete('/clearance-sale/{clearanceItem}', [AdminClearanceSaleController::class, 'destroy'])->name('clearance.destroy');

    // Module 2: Payment Settings
    Route::get('/settings/payment', [AdminPaymentSettingController::class, 'index'])->name('settings.payment');
    Route::post('/settings/payment', [AdminPaymentSettingController::class, 'update'])->name('settings.payment.update');

    // Module 3: Inventory & Stock Management
    Route::get('/stock', [AdminStockController::class, 'index'])->name('stock.index');
    Route::get('/stock/export-excel', [AdminStockController::class, 'exportExcel'])->name('stock.export-excel');
    Route::get('/stock/export-pdf', [AdminStockController::class, 'exportPdf'])->name('stock.export-pdf');
    Route::post('/stock/{product}/adjust', [AdminStockController::class, 'adjust'])->name('stock.adjust');
    Route::get('/stock/movements', [AdminStockController::class, 'movements'])->name('stock.movements');
    Route::get('/stock/movements/export-excel', [AdminStockController::class, 'exportMovementsExcel'])->name('stock.movements.export-excel');
    Route::get('/stock/movements/export-pdf', [AdminStockController::class, 'exportMovementsPdf'])->name('stock.movements.export-pdf');
    Route::get('/stock/analysis', [AdminStockController::class, 'analysis'])->name('stock.analysis');

    // Module 4: Unified Customer Leads Management
    Route::get('/leads', [AdminCustomerLeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/export', [AdminCustomerLeadController::class, 'export'])->name('leads.export');
    Route::get('/leads/{lead}/download', [AdminCustomerLeadController::class, 'download'])->name('leads.download');
    Route::get('/leads/{lead}', [AdminCustomerLeadController::class, 'show'])->name('leads.show');

    // Customer Inquiries / Custom Requests & Email Replies
    Route::get('/inquiries', [AdminInquiryController::class, 'index'])->name('inquiries.index');
    Route::get('/inquiries/{inquiry}', [AdminInquiryController::class, 'show'])->name('inquiries.show');
    Route::post('/inquiries/{inquiry}/reply', [AdminInquiryController::class, 'reply'])->name('inquiries.reply');
    Route::post('/inquiries/{inquiry}/replies/{reply}/retry', [AdminInquiryController::class, 'retryReply'])->name('inquiries.reply.retry');
    Route::post('/inquiries/{inquiry}/resend-notification', [AdminInquiryController::class, 'resendNotification'])->name('inquiries.resend-notification');
    Route::patch('/inquiries/{inquiry}/status', [AdminInquiryController::class, 'updateStatus'])->name('inquiries.status');
    Route::delete('/inquiries/{inquiry}', [AdminInquiryController::class, 'destroy'])->name('inquiries.destroy');

    // Email Delivery & Hostinger Quota Dashboard
    Route::get('/email-logs', [AdminEmailLogController::class, 'index'])->name('email-logs.index');
    Route::post('/email-logs/{emailLog}/retry', [AdminEmailLogController::class, 'retry'])->name('email-logs.retry');

    // User & Team Management & Shipping Settings (Restricted to Administrator role only)
    Route::middleware('admin:admin')->group(function () {
        Route::get('/settings/shipping', [AdminShippingSettingController::class, 'index'])->name('settings.shipping');
        Route::post('/settings/shipping', [AdminShippingSettingController::class, 'update'])->name('settings.shipping.update');
        Route::post('/settings/shipping/international', [AdminShippingSettingController::class, 'storeInternationalRate'])->name('settings.shipping.international.store');
        Route::put('/settings/shipping/international/{rate}', [AdminShippingSettingController::class, 'updateInternationalRate'])->name('settings.shipping.international.update');
        Route::delete('/settings/shipping/international/{rate}', [AdminShippingSettingController::class, 'destroyInternationalRate'])->name('settings.shipping.international.destroy');
        Route::resource('users', AdminUserController::class)->except(['show']);
        Route::get('/customers', [AdminCustomerUserController::class, 'index'])->name('customers.index');
        Route::get('/customers/{user}', [AdminCustomerUserController::class, 'show'])->name('customers.show');
        Route::put('/customers/{user}/password', [AdminCustomerUserController::class, 'updatePassword'])->name('customers.password');

        // Website Management
        Route::get('/website/maintenance', [AdminWebsiteManagementController::class, 'maintenance'])->name('website.maintenance');
        Route::post('/website/maintenance', [AdminWebsiteManagementController::class, 'updateMaintenance'])->name('website.maintenance.update');
        Route::get('/website/maintenance/preview', [AdminWebsiteManagementController::class, 'previewMaintenance'])->name('website.maintenance.preview');
    });
});

/*
|--------------------------------------------------------------------------
| System Maintenance & Cache Utilities
|--------------------------------------------------------------------------
*/
Route::get('/system/clear-cache', function () {
    Artisan::call('optimize:clear');
    $output = Artisan::output();

    return response()->json([
        'success' => true,
        'message' => 'Cache, config, route, and view caches successfully cleared.',
        'database_connection' => config('database.default'),
        'output' => $output,
    ]);
})->middleware(['web', 'admin:admin'])->name('system.clear-cache');
