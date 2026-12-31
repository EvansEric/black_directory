<?php

use App\Http\Controllers\AccountDataExportController;
use App\Http\Controllers\Admin\BusinessClaimController as AdminBusinessClaimController;
use App\Http\Controllers\Admin\BusinessVerificationController;
use App\Http\Controllers\Admin\ListingReportController;
use App\Http\Controllers\Admin\ReviewVerificationController;
use App\Http\Controllers\BusinessAnalyticsController;
use App\Http\Controllers\BusinessCardController;
use App\Http\Controllers\BusinessClaimController;
use App\Http\Controllers\BusinessLinkController;
use App\Http\Controllers\BusinessProfileController;
use App\Http\Controllers\BusinessPromoQrController;
use App\Http\Controllers\BusinessReverificationController;
use App\Http\Controllers\BusinessSocialCardController;
use App\Http\Controllers\BusinessVCardController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\CustomPagePreviewController;
use App\Http\Controllers\DirectoryLandingController;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\PlacesAutocompleteController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SavedCollectionController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubscriptionController;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::home')->name('home');
Route::livewire('/pricing', 'pages::pricing')->name('pricing');
Route::livewire('/mission', 'pages::mission')->name('mission');
Route::get('/collections/{slug}', CollectionController::class)->name('collections.show');
Route::get('/shared-collections/{token}', [SavedCollectionController::class, 'shared'])
    ->where('token', '[A-Za-z0-9]{64}')->name('saved-collections.shared');
Route::get('/directory/{category}/{city}', DirectoryLandingController::class)
    ->where('category', '[a-z0-9-]+')
    ->where('city', '[a-z0-9-]+')
    ->name('directory.landing');
Route::livewire('/listing-disclosure', 'pages::listing-disclosure')->name('listing-disclosure');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap.index');
Route::get('/sitemaps/pages.xml', [SitemapController::class, 'pages'])->name('sitemap.pages');
Route::get('/sitemaps/businesses/{page}.xml', [SitemapController::class, 'businesses'])
    ->where('page', '[1-9][0-9]*')->name('sitemap.businesses');
Route::redirect('/login', '/')->name('login');
Route::livewire('/two-factor-challenge', 'pages::two-factor-challenge')
    ->name('two-factor.challenge');
Route::get('/b/{slug}', BusinessLinkController::class)->where('slug', '[a-z0-9-]+')->name('business.link');
Route::get('/businesses/{business}', BusinessProfileController::class)->name('businesses.show');
Route::get('/businesses/{business}/social-card.png', BusinessSocialCardController::class)->name('businesses.social-card');
Route::post('/businesses/{business}/engagement', [BusinessAnalyticsController::class, 'store'])
    ->middleware('throttle:60,1')->name('businesses.engagement');
Route::get('/businesses/{business}/claim', [BusinessClaimController::class, 'create'])->name('businesses.claim.create');
Route::get('/businesses/{business}/card', BusinessCardController::class)->name('businesses.card');
Route::get('/businesses/{business}/promo-qr', BusinessPromoQrController::class)->name('businesses.promo-qr');
Route::get('/businesses/{business}/vcard', BusinessVCardController::class)->name('businesses.vcard');
Route::livewire('/businesses/{business}/custom-page/edit', 'pages::custom-page-editor')
    ->middleware('auth')
    ->name('businesses.custom-page.edit');
Route::middleware('auth')->prefix('/businesses/{business}/custom-page')->name('businesses.custom-page.')->group(function () {
    Route::get('/preview', [CustomPagePreviewController::class, 'show'])->name('preview');
    Route::get('/draft-assets/{type}/{file}', [CustomPagePreviewController::class, 'asset'])->name('draft-asset');
});
Route::get('/businesses/{business}/reviews', [ReviewController::class, 'index'])->name('reviews.index');
Route::post('/businesses/{business}/report', [ReviewController::class, 'report'])
    ->middleware('throttle:5,60')->name('businesses.report');
Route::post('/reviews/{review}/vote', [ReviewController::class, 'vote'])
    ->middleware(['auth', 'throttle:30,1'])->name('reviews.vote');
Route::post('/reviews/{review}/response', [ReviewController::class, 'respond'])
    ->middleware(['auth', 'throttle:10,1'])->name('reviews.respond');

Route::middleware('admin')->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('/dashboard', 'pages::admin-dashboard')->name('dashboard');
    Route::get('/businesses', [BusinessVerificationController::class, 'index'])->name('businesses.index');
    Route::get('/business-claims', [AdminBusinessClaimController::class, 'index'])->name('business-claims.index');
    Route::patch('/business-claims/{claim}', [AdminBusinessClaimController::class, 'update'])->name('business-claims.update');
    Route::get('/listing-reports', [ListingReportController::class, 'index'])->name('listing-reports.index');
    Route::patch('/listing-reports/{report}', [ListingReportController::class, 'update'])->name('listing-reports.update');
    Route::patch('/businesses/{business}/verification', [BusinessVerificationController::class, 'update'])->name('businesses.verification');
    Route::get('/review-verifications', [ReviewVerificationController::class, 'index'])->name('review-verifications.index');
    Route::get('/review-verifications/{verification}/evidence', [ReviewVerificationController::class, 'evidence'])
        ->name('review-verifications.evidence');
    Route::post('/review-verifications/{verification}/decision', [ReviewVerificationController::class, 'decide'])
        ->middleware('throttle:30,1')->name('review-verifications.decide');
});

Route::middleware('auth')->group(function () {
    Route::get('/saved-collections', [SavedCollectionController::class, 'index'])->name('saved-collections.index');
    Route::post('/saved-collections', [SavedCollectionController::class, 'store'])->name('saved-collections.store');
    Route::post('/saved-collections/{collection}/businesses', [SavedCollectionController::class, 'add'])->name('saved-collections.add');
    Route::patch('/saved-collections/{collection}', [SavedCollectionController::class, 'rename'])->name('saved-collections.rename');
    Route::delete('/saved-collections/{collection}/businesses/{business}', [SavedCollectionController::class, 'remove'])->name('saved-collections.remove');
    Route::patch('/saved-collections/{collection}/sharing', [SavedCollectionController::class, 'sharing'])->name('saved-collections.sharing');
    Route::delete('/saved-collections/{collection}', [SavedCollectionController::class, 'destroy'])->name('saved-collections.destroy');
    Route::post('/saved-searches', [SavedSearchController::class, 'store'])->name('saved-searches.store');
    Route::get('/saved-searches/{search}', [SavedSearchController::class, 'show'])->name('saved-searches.show');
    Route::patch('/saved-searches/{search}/alerts', [SavedSearchController::class, 'alerts'])->name('saved-searches.alerts');
    Route::delete('/saved-searches/{search}', [SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');
    Route::post('/businesses/{business}/reverification', BusinessReverificationController::class)
        ->middleware('throttle:5,60')->name('businesses.reverification');
    Route::get('/businesses/{business}/analytics', [BusinessAnalyticsController::class, 'show'])
        ->name('businesses.analytics');
    Route::post('/businesses/{business}/claim', [BusinessClaimController::class, 'store'])
        ->middleware('throttle:5,1')->name('businesses.claim.store');
    Route::get('/email/verify', function (Request $request) {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('home');
        }

        return view('auth.verify-email', ['title' => 'Verify Your Email | Noir Directory']);
    })->name('verification.notice');
    Route::get('/businesses/{business}/reviews/create', [ReviewController::class, 'create'])->name('reviews.create');
    Route::post('/businesses/{business}/reviews/verification', [ReviewController::class, 'requestVerification'])
        ->middleware(['throttle:5,1', 'recaptcha:review_evidence'])->name('reviews.verify');
    Route::post('/businesses/{business}/reviews', [ReviewController::class, 'store'])
        ->middleware(['throttle:10,1', 'recaptcha:review_publish'])->name('reviews.store');
    Route::livewire('/profile', 'pages::profile')->name('profile');
    Route::livewire('/settings', 'pages::settings')->name('settings');
    Route::get('/settings/export', AccountDataExportController::class)->name('settings.export');
    Route::get('/places/autocomplete', [PlacesAutocompleteController::class, 'index'])
        ->middleware('throttle:60,1')->name('places.autocomplete');
    Route::get('/places/{place}', [PlacesAutocompleteController::class, 'show'])
        ->middleware('throttle:60,1')->name('places.show');
    Route::post('/email/verification-notification', function (Request $request) {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return back()->with('status', 'If your email is not verified, a verification link has been sent.');
    })->middleware('throttle:3,60')->name('verification.send');
    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        return redirect()->route('home')->with('status', 'Your email address has been verified.');
    })->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
});

// Subscription Routes
Route::get('/subscriptions/pricing', [SubscriptionController::class, 'pricing'])->name('subscriptions.pricing');
Route::post('/subscriptions/checkout', [SubscriptionController::class, 'checkout'])->name('subscriptions.checkout');
Route::get('/subscriptions/success', [SubscriptionController::class, 'accountSuccess'])->name('subscriptions.account-success');
Route::get('/subscriptions/success/{business}', [SubscriptionController::class, 'success'])->name('subscriptions.success');
Route::post('/subscriptions/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');

// Stripe webhooks (Cashier also serves them at /stripe/webhook)
Route::post('/api/webhooks/stripe', [StripeWebhookController::class, 'handleWebhook'])->name('webhooks.stripe');

Route::redirect('/forgot-password', '/')->name('password.request');

Route::get('/auth/google', [GoogleAuthController::class, 'redirect'])->name('auth.google');
Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])->name('auth.google.callback');

Route::get('/reset-password/{token}', [PasswordResetController::class, 'create'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'store'])
    ->middleware(['throttle:5,1', 'auth-action-limit:password-reset-submit,5', 'recaptcha:password_reset'])
    ->name('password.update');
