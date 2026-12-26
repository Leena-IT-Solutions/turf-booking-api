<?php

use App\Http\Controllers\Api\BookingInvoiceController;
use App\Http\Controllers\CommissionInvoiceController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Saas\ImpersonationController;
use App\Http\Controllers\TurfQrController;
use App\Models\SaasSetting;
use App\Models\SubscriptionPackage;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::view('/', 'welcome');
Route::view('/features', 'features')->name('features');
Route::view('/how-it-works', 'how-it-works')->name('how-it-works');
Route::get('/pricing', function () {
    $packages = SubscriptionPackage::where('is_active', true)
        ->orderBy('sort_order', 'asc')
        ->orderBy('monthly_amount', 'asc')
        ->get();

    $saasSetting = SaasSetting::first();
    $defaultCommission = $saasSetting ? (float) $saasSetting->commission_percentage : 7.00;

    return view('pricing', compact('packages', 'defaultCommission', 'saasSetting'));
})->name('pricing');
Route::view('/faqs', 'faqs')->name('faqs');
Route::view('/contact', 'contact')->name('contact');
Route::view('/for-turf-owners', 'for-turf-owners')->name('for-turf-owners');
Route::redirect('/list-your-turf', '/for-turf-owners');
Route::redirect('/manage-turf', '/for-turf-owners');
Route::view('/download', 'download')->name('download');
Route::view('/terms-and-conditions', 'terms-and-conditions')->name('terms-and-conditions');
Route::view('/terms', 'terms-and-conditions')->name('terms');
Route::view('/privacy-policy', 'privacy-policy')->name('privacy-policy');
Route::view('/refund-and-cancellation-policy', 'refund-cancellation-policy')->name('refund-cancellation-policy');
Route::view('/cancellation-policy', 'refund-cancellation-policy')->name('cancellation-policy');
Route::view('/refund-policy', 'refund-cancellation-policy')->name('refund-policy');
Route::view('/return-policy', 'return-policy')->name('return-policy');
Route::view('/shipping-policy', 'shipping-policy')->name('shipping-policy');

// Public Turf QR Smart Deep-Link Landing Page & Well-Known App Link Verification
Route::get('/t/{code}', [TurfQrController::class, 'landing'])->name('turf.qr.landing');
Route::get('/.well-known/assetlinks.json', [TurfQrController::class, 'assetLinks'])->name('well-known.assetlinks');
Route::get('/.well-known/apple-app-site-association', [TurfQrController::class, 'appleAppSiteAssociation'])->name('well-known.aasa');

Route::get('dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::get('/bookings/{booking}/invoice', [BookingInvoiceController::class, 'show'])
    ->middleware(['auth'])
    ->name('bookings.invoice');

Route::view('profile', 'profile')
    ->middleware(['auth'])
    ->name('profile');

Route::middleware(['auth'])->group(function () {
    Volt::route('saas/sliders', 'saas.slider-manager')
        ->middleware('role:saas-admin')
        ->name('saas.sliders');
    Volt::route('saas/users', 'saas.user-manager')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.users');
    Volt::route('saas/slot-categories', 'saas.slot-category-manager')
        ->middleware('role:saas-admin')
        ->name('saas.slot-categories');
    Volt::route('saas/slots', 'saas.slot-manager')
        ->middleware('role:saas-admin')
        ->name('saas.slots');
    Volt::route('saas/facilities', 'saas.facilities-manager')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.facilities');
    Volt::route('saas/equipments', 'saas.equipments-manager')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.equipments');
    Volt::route('saas/sports', 'saas.sports-manager')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.sports');
    Volt::route('saas/settings', 'saas.settings.branding')
        ->middleware('role:saas-admin')
        ->name('saas.settings');
    Volt::route('saas/settings/branding', 'saas.settings.branding')
        ->middleware('role:saas-admin')
        ->name('saas.settings.branding');
    Volt::route('saas/settings/legal', 'saas.settings.legal')
        ->middleware('role:saas-admin')
        ->name('saas.settings.legal');
    Volt::route('saas/settings/application', 'saas.settings.application')
        ->middleware('role:saas-admin')
        ->name('saas.settings.application');
    Volt::route('saas/settings/credentials', 'saas.settings.credentials')
        ->middleware('role:saas-admin')
        ->name('saas.settings.credentials');
    Volt::route('saas/settings/notifications', 'saas.settings.notifications')
        ->middleware('role:saas-admin')
        ->name('saas.settings.notifications');
    Volt::route('saas/notifications/send', 'saas.notifications-composer')
        ->middleware('role:saas-admin')
        ->name('saas.notifications.send');
    Volt::route('saas/support', 'saas.chat-manager')
        ->middleware('role:saas-admin')
        ->name('saas.support');
    Volt::route('saas/turf-verification', 'saas.turf-verification')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.turf-verification');
    Volt::route('saas/whatsapp-onboarding', 'saas.whatsapp-onboarding-manager')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.whatsapp-onboarding');
    Volt::route('saas/subscription-packages', 'saas.subscription-package-manager')
        ->middleware('role:saas-admin')
        ->name('saas.subscription-packages');
    Volt::route('saas/payment-gateway-charges', 'saas.payment-gateway-charges')
        ->middleware('role:saas-admin')
        ->name('saas.payment-gateway-charges');
    Volt::route('saas/payouts', 'saas.payout-manager')
        ->middleware('role:saas-admin')
        ->name('saas.payouts');
    Volt::route('saas/subscriptions', 'saas.subscription-earnings-manager')
        ->middleware('role:saas-admin')
        ->name('saas.subscriptions');
    Volt::route('saas/commissions', 'saas.commission-manager')
        ->middleware('role:saas-admin')
        ->name('saas.commissions');

    Volt::route('saas/administrator', 'saas.administrator-dashboard')
        ->middleware('role:saas-admin')
        ->name('saas.administrator');

    Volt::route('saas/reports', 'saas.reports-manager')
        ->middleware('role:saas-admin')
        ->name('saas.reports');

    Volt::route('saas/contact-messages', 'saas.contact-messages')
        ->middleware('role:saas-admin')
        ->name('saas.contact-messages');

    Volt::route('saas/turfs', 'saas.turf-directory')
        ->middleware('role:saas-admin|marketing')
        ->name('saas.turfs');

    Route::get('saas/turfs/{turf}/impersonate', [ImpersonationController::class, 'impersonate'])
        ->middleware('role:saas-admin|marketing')
        ->name('saas.turfs.impersonate');

    Route::get('saas/users/{user}/impersonate', [ImpersonationController::class, 'impersonateUser'])
        ->middleware('role:saas-admin|marketing')
        ->name('saas.users.impersonate');

    Route::get('saas/impersonation/leave', [ImpersonationController::class, 'leave'])
        ->name('saas.impersonation.leave');

    Volt::route('partner/download-app', 'turf.partner-download-app')
        ->name('partner.download-app');

    Volt::route('turf/dashboard', 'turf.dashboard-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.dashboard');
    Volt::route('turf/business', 'turf.business-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.business');
    Volt::route('turf/banking', 'turf.banking-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.banking');

    Volt::route('turf/client-bookings', 'turf.client-bookings')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.client-bookings');
    Volt::route('turf/bookings', 'turf.booking-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.bookings');
    Volt::route('turf/cancellations', 'turf.cancellation-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.cancellations');
    Volt::route('turf/settings', 'turf.settings-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.settings');
    Volt::route('turf/setup-wizard', 'turf.onboarding-wizard')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.setup-wizard');
    Volt::route('turf/qr-code', 'turf.qr-code-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.qr-code');

    Route::get('turf/qr-code/{turf}/download/png', [TurfQrController::class, 'downloadPng'])
        ->middleware('role:turf-admin|manager|admin|saas-admin|marketing')
        ->name('turf.qr.download.png');
    Route::get('turf/qr-code/{turf}/download/svg', [TurfQrController::class, 'downloadSvg'])
        ->middleware('role:turf-admin|manager|admin|saas-admin|marketing')
        ->name('turf.qr.download.svg');
    Route::get('turf/qr-code/{turf}/download/poster/{size?}', [TurfQrController::class, 'downloadPoster'])
        ->middleware('role:turf-admin|manager|admin|saas-admin|marketing')
        ->name('turf.qr.download.poster');

    Volt::route('turf/locations', 'turf.location-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.locations');
    Volt::route('turf/turfs', 'turf.turf-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.turfs');
    Volt::route('turf/photos', 'turf.photos-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.photos');
    Volt::route('turf/facilities', 'turf.facilities-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.facilities');
    Volt::route('turf/equipments', 'turf.equipments-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.equipments');
    Volt::route('turf/sports', 'turf.sports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.sports');
    Volt::route('turf/slots', 'turf.slots-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.slots');
    Volt::route('turf/slot-locks', 'turf.slot-lock-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.slot-locks');
    Volt::route('turf/pricing', 'turf.pricing-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.pricing');
    Volt::route('turf/coupons', 'turf.coupons-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.coupons');
    Volt::route('turf/taxation', 'turf.taxation-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.taxation');
    Volt::route('turf/subscription', 'turf.subscription-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.subscription');
    Volt::route('turf/staff', 'turf.staff-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.staff');
    Volt::route('turf/reports', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports');
    Volt::route('turf/reports/overview', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.overview');
    Volt::route('turf/reports/bookings', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.bookings');
    Volt::route('turf/reports/passbook', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.passbook');
    Volt::route('turf/reports/historic', 'turf.historic-data')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.historic');
    Volt::route('turf/reports/turf-earnings', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.turf-earnings');
    Volt::route('turf/reports/gst', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.gst');
    Volt::route('turf/reports/cancellations', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.cancellations');
    Volt::route('turf/reports/commission', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.commission');
    Volt::route('turf/reports/payouts', 'turf.reports-manager')
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.reports.payouts');
    Route::get('/turf/reports/export-bookings', [ReportController::class, 'exportBookings'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-bookings');
    Route::get('/turf/reports/export-revenue', [ReportController::class, 'exportRevenue'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-revenue');
    Route::get('/turf/reports/export-passbook', [ReportController::class, 'exportWalletPassbook'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-passbook');
    Route::get('/turf/reports/export-turf-earnings', [ReportController::class, 'exportTurfEarningsBreakdown'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-turf-earnings');
    Route::get('/turf/reports/export-gst', [ReportController::class, 'exportTurfGstReport'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-gst');
    Route::get('/turf/reports/export-cancellations', [ReportController::class, 'exportCancellationReport'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-cancellations');
    Route::get('/turf/reports/export-commission-summary', [ReportController::class, 'exportCommissionFeeSummary'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-commission-summary');
    Route::get('/turf/reports/export-payouts', [ReportController::class, 'exportPayoutHistory'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('reports.export-payouts');
    Route::get('/turf/bookings/{booking}/invoice', [BookingInvoiceController::class, 'show'])
        ->middleware('role:turf-admin|manager|admin')
        ->name('turf.bookings.invoice');
    Route::get('/commission-invoices/{invoice}/download', [CommissionInvoiceController::class, 'download'])
        ->middleware('role:turf-admin|manager|admin|saas-admin')
        ->name('commission-invoices.download');
    Route::post('/saas/commission-invoices/generate', [CommissionInvoiceController::class, 'generate'])
        ->middleware('role:saas-admin')
        ->name('saas.commission-invoices.generate');
});

// Signed public download route for booking invoice (30-minute validity window)
// Note: This link carries booking/customer PII for its 30-minute window if forwarded elsewhere.
// This is an accepted, deliberate tradeoff for the "open in browser" convenience use case.
Route::get('/bookings/{booking}/invoice/download', [BookingInvoiceController::class, 'download'])
    ->name('booking.invoice.download')
    ->middleware('signed');

require __DIR__.'/auth.php';
