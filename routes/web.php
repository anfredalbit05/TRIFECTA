<?php

use App\Http\Controllers\CertificateController;
use App\Http\Controllers\MemberIdCardController;
use App\Http\Controllers\PolicyController;
use App\Http\Controllers\ReceiptController;
use App\Http\Controllers\ProfilePictureController;
use App\Livewire\LandingPage\About;
use App\Livewire\LandingPage\Contact;
use App\Livewire\LandingPage\Home;
use App\Livewire\LandingPage\How;
use App\Livewire\LandingPage\NewsUpdates;
use App\Livewire\LandingPage\Team;
use App\Livewire\LandingPage\Testimonials;
use App\Models\Activation;
use App\Models\Setting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;



/*
|--------------------------------------------------------------------------
| Google Search Console Sitemap
|--------------------------------------------------------------------------
*/

Route::get('/sitemap.xml', function () {

    $pages = [
        ['url' => url('/'), 'priority' => '1.0'],
        ['url' => url('/about'), 'priority' => '0.8'],
        ['url' => url('/team'), 'priority' => '0.8'],
        ['url' => url('/how-it-works'), 'priority' => '0.8'],
        ['url' => url('/testimonials'), 'priority' => '0.7'],
        ['url' => url('/news'), 'priority' => '0.8'],
        ['url' => url('/contact'), 'priority' => '0.7'],
    ];

    $urlEntries = collect($pages)->map(function ($page) {

        $loc = htmlspecialchars(
            $page['url'],
            ENT_XML1 | ENT_QUOTES,
            'UTF-8'
        );

        return "    <url>
        <loc>{$loc}</loc>
        <priority>{$page['priority']}</priority>
    </url>";

    })->implode("\n");

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
        . "\n"
        . $urlEntries
        . "\n</urlset>";

    return response($xml, 200)
        ->header('Content-Type', 'application/xml; charset=UTF-8');

})->name('sitemap');


/*
|--------------------------------------------------------------------------
| Public Pages (Protected by Maintenance Mode)
|--------------------------------------------------------------------------
*/

Route::middleware(['maintenance'])->group(function () {
    Route::get('/', Home::class)->name('home');
    Route::get('/about', About::class)->name('about');
    Route::get('/team', Team::class)->name('team');
    Route::get('/how-it-works', How::class)->name('how-it-works');
    Route::get('/testimonials', Testimonials::class)->name('testimonials');
    Route::get('/news', NewsUpdates::class)->name('news');
    Route::get('/contact', Contact::class)->name('contact');
    Route::get('/login', Home::class)->defaults('autoLogin', true)->name('login');

});

Route::get('/register/{referralCode}', function ($referralCode) {
    return redirect()->route('home', ['ref' => $referralCode]);
})->name('register.referral');

/*
|--------------------------------------------------------------------------
| Member Dashboard
|--------------------------------------------------------------------------
*/

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', function () {
        // 1. Check if maintenance mode is enabled
        $maintenance = Setting::where('name', 'maintenance_mode')->value('value');

        // 2. If maintenance is active and the user is NOT a Super Admin (RoleID 1)
        if (($maintenance === '1' || $maintenance === 'true') && optional(Auth::user())->RoleID !== 1) {
            return response()->view('maintenance', [], 503);
        }
        // if(Auth::check()){
        //     return view('livewire.landing-page.home');
        // }

        return view('pages.share-pages.dashboard');
    })->name('dashboard');

    Route::get('/spin-the-wheel', function () {
        // The board is only reachable while the Spin the Wheel setting is on.
        if (! \App\Services\SpinWheelService::isActive()) {
            return redirect()->route('dashboard');
        }

        return view('pages.member-pages.spin-wheel');
    })->name('spin.wheel');

    Route::get('/genealogy-tree', function () {
        return view('pages.member-pages.genealogy-tree');
    })->name('genealogy-tree');

    Route::get('/masterlist', function () {
        return view('pages.admin-pages.masterlist');
    })->name('masterlist');

    Route::get('/satellite-members', function () {
        return view('pages.admin-pages.satellite-members');
    })->name('satellite-members');

    Route::get('/post', function () {
        return view('pages.admin-pages.post');
    })->name('post');

    Route::get('/report-settings', function () {
        return view('pages.admin-pages.report-settings');
    })->name('report-settings');

    Route::get('/transaction-list', function () {
        return view('pages.admin-pages.transaction-list');
    })->name('transaction-list');

    Route::get('/certificate/download', [CertificateController::class, 'download'])
        ->name('certificate.download');

    Route::get('/policy/download', [PolicyController::class, 'download'])
        ->name('policy.download');

    Route::get('/admin/members/{userId}/certificate/download', [CertificateController::class, 'adminDownload'])
        ->name('admin.member.certificate.download');

    Route::get('/admin/members/{userId}/receipt/download', [ReceiptController::class, 'adminDownload'])
        ->name('admin.member.receipt.download');

    Route::get(
        '/my-profile/activation-receipt/download',
        [ReceiptController::class, 'memberDownload']
    )->name('activation.receipt.download');

    Route::get('/admin/members/{userId}/policy/download', [PolicyController::class, 'adminDownload'])
        ->name('admin.member.policy.download');

    Route::get('/admin/members/{userId}/id-card/download', [MemberIdCardController::class, 'adminDownload'])
        ->name('admin.member.id-card.download');

    Route::get('/my-profile', function () {
        $currentUserId = Auth::id();
        $activation = Activation::where('ProcessedBy', $currentUserId)
            ->latest()
            ->first();
        $activationStatus = $activation?->status;

        return view('pages.share-pages.my-profile', compact('activationStatus'));
    })->name('my-profile');

    Route::get('/member/id-card/download', [MemberIdCardController::class, 'download'])
        ->name('member.id-card.download');


    Route::get(
        '/my-profile/picture',
        [ProfilePictureController::class, 'show']
    )->name('profile.picture');


    Route::get('/satellite', fn () => view('pages.member-pages.satellite'))
        ->name('satellite.portal');

    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});


Route::get('/secret-login', Home::class)->defaults('autoLogin', true)->name('secret.login');

require __DIR__.'/settings.php';
