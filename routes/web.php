<?php

use App\Actions\Auth\LogoutUser;
use App\Domain\Identity\Queries\VisibleUsers;
use App\Filament\Pages\SandboxPayouts;
use App\Filament\Resources\Identity\Models\Users\UserResource;
use App\Http\Controllers\DrpBackupDownloadController;
use App\Http\Controllers\GroceryProofController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OperationalHealthController;
use App\Http\Controllers\PayoutReportController;
use App\Http\Controllers\PickupMediaController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\WastePhotoController;
use App\Http\Controllers\WithdrawalProofController;
use App\Livewire\Auth\LoginForm;
use App\Livewire\Auth\RegisterCitizenForm;
use App\Livewire\Citizen\CustomerCard;
use App\Livewire\Citizen\Dashboard as CitizenDashboard;
use App\Livewire\Citizen\DepositHistory;
use App\Livewire\Citizen\DepositReceipt;
use App\Livewire\Citizen\EstimateForm;
use App\Livewire\Citizen\GroceryHistory;
use App\Livewire\Citizen\GroceryReceipt;
use App\Livewire\Citizen\GroceryRequestForm;
use App\Livewire\Citizen\GroceryShow;
use App\Livewire\Citizen\PayoutForm;
use App\Livewire\Citizen\PayoutShow;
use App\Livewire\Citizen\PickupRequestForm;
use App\Livewire\Citizen\PickupShow;
use App\Livewire\Citizen\Services;
use App\Livewire\Citizen\WithdrawalHistory;
use App\Livewire\Citizen\WithdrawalReceipt;
use App\Livewire\Citizen\WithdrawalRequestForm;
use App\Livewire\Citizen\WithdrawalShow;
use App\Livewire\Notifications\NotificationCenter;
use App\Livewire\Officer\CustomerIdentification;
use App\Livewire\Officer\Dashboard as OfficerDashboard;
use App\Livewire\Officer\DepositForm;
use App\Livewire\Officer\GroceryTasks;
use App\Livewire\Officer\MobileServiceTasks;
use App\Livewire\Officer\PickupTask;
use App\Livewire\Officer\WorkHistory;
use App\Livewire\Profile\Password as ProfilePassword;
use App\Livewire\Profile\TelegramSettings;
use App\Livewire\PublicSite\Announcements;
use App\Livewire\PublicSite\DepositVerification;
use App\Livewire\PublicSite\MobileSchedule;
use App\Livewire\PublicSite\PublicPrograms;
use App\Livewire\PublicSite\WasteCatalog;
use App\Livewire\PublicSite\WastePrices;
use App\Livewire\Statistics\InternalDashboard;
use App\Livewire\Treasurer\Dashboard as TreasurerDashboard;
use App\Livewire\Treasurer\Reports;
use App\Livewire\Treasurer\WithdrawalPayments;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::get('/robots.txt', static function () {
    $sitemapUrl = route('sitemap');

    return response("User-agent: *\nDisallow: /login\nDisallow: /daftar\nDisallow: /health\nDisallow: /operations/\nDisallow: /verifikasi/\nDisallow: /dashboard/\nDisallow: /warga/\nDisallow: /petugas/\nDisallow: /bendahara/\nDisallow: /statistik/internal\nDisallow: /profil/\nDisallow: /notifikasi\nDisallow: /media/\nDisallow: /laporan/ekspor/\nDisallow: /backoffice\n\nSitemap: {$sitemapUrl}\n", 200, [
        'Content-Type' => 'text/plain; charset=UTF-8',
    ]);
})->name('robots');

Route::get('/sitemap.xml', static function () {
    $routeNames = [
        'home',
        'terms-and-privacy',
        'public.catalog',
        'public.prices',
        'public.announcements',
        'public.mobile-schedule',
        'public.programs',
        'public.tutorials',
    ];
    $locations = array_map(
        static fn (string $routeName): string => '    <url><loc>'.htmlspecialchars(route($routeName), ENT_XML1).'</loc></url>',
        $routeNames,
    );
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    $xml .= "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n";
    $xml .= implode("\n", $locations)."\n</urlset>\n";

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

Route::get('/health', HealthController::class)->name('health');
Route::get('/operations/health', OperationalHealthController::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:system.maintenance'])
    ->name('operations.health');
Route::get('/operations/drp-backups/{backup}/{artifact}', DrpBackupDownloadController::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:backup.view'])
    ->whereNumber('backup')
    ->whereIn('artifact', ['database', 'media'])
    ->name('operations.drp-backups.download');

Route::get('/', LandingController::class)->name('home');
Route::get('/foto-sampah/{wasteType}/{photoUuid}', WastePhotoController::class)
    ->whereUuid('photoUuid')->middleware('throttle:public-data')->name('public.waste-photo');
Route::view('/ketentuan-dan-privasi', 'terms-and-privacy')->name('terms-and-privacy');
Route::view('/tutorial-penggunaan', 'public.tutorials')->name('public.tutorials');
Route::livewire('/katalog-sampah', WasteCatalog::class)->name('public.catalog');
Route::livewire('/harga-sampah', WastePrices::class)->middleware('throttle:public-data')->name('public.prices');
Route::livewire('/pengumuman', Announcements::class)->name('public.announcements');
Route::livewire('/jadwal-keliling', MobileSchedule::class)->name('public.mobile-schedule');
Route::livewire('/target-dan-statistik', PublicPrograms::class)->middleware('throttle:public-data')->name('public.programs');
Route::livewire('/verifikasi/setoran/{token}', DepositVerification::class)->middleware('throttle:public-qr')->where('token', '[A-Za-z0-9_-]{43}')->name('public.deposit-verification');
Route::livewire('/daftar', RegisterCitizenForm::class)->middleware(['guest', 'throttle:registration'])->name('register');

Route::livewire('/login', LoginForm::class)->middleware('guest')->name('login');

// Fixed-role cutover: old bookmarks must not query the removed roles/permissions tables.
Route::get('/backoffice/identity/models/{legacyAccessPage}', static fn (): RedirectResponse => redirect(UserResource::getUrl('index', panel: 'backoffice')))
    ->whereIn('legacyAccessPage', ['roles', 'permissions'])
    ->middleware(['auth', 'session.fresh:30', 'permission:backoffice.access'])
    ->name('backoffice.legacy-access');

Route::post('/logout', function (Request $request, LogoutUser $logoutUser): RedirectResponse {
    $logoutUser->handle($request);

    return to_route('login')->with('pwa_logout_confirmed', true);
})->middleware('auth')->name('logout');

Route::livewire('/dashboard/warga', CitizenDashboard::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:profile.view'])
    ->name('citizen.dashboard');

Route::livewire('/dashboard/petugas', OfficerDashboard::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'permission:user.view'])
    ->name('officer.dashboard');

Route::livewire('/petugas/riwayat', WorkHistory::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'permission:user.view'])
    ->name('officer.history');

Route::livewire('/statistik/internal', InternalDashboard::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:statistics.internal.view'])
    ->name('statistics.internal');

Route::livewire('/petugas/pindai', CustomerIdentification::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'permission:customer.view'])
    ->name('officer.customer-identification');

Route::livewire('/petugas/setoran/{customerId}', DepositForm::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'permission:deposit.create', 'throttle:financial'])
    ->where('customerId', '[A-Za-z0-9_-]+')
    ->name('officer.deposit-form');

Route::livewire('/warga/estimasi', EstimateForm::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:waste.view'])
    ->name('citizen.estimate');

Route::livewire('/warga/layanan', Services::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:profile.view'])
    ->name('citizen.services');

Route::livewire('/warga/riwayat-setoran', DepositHistory::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:deposit.view'])
    ->name('citizen.deposit-history');

Route::livewire('/warga/setoran/{deposit}', DepositReceipt::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:deposit.view'])
    ->name('citizen.deposit-receipt');

Route::livewire('/warga/penjemputan/ajukan', PickupRequestForm::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:pickup.request'])
    ->name('citizen.pickup.create');

Route::livewire('/warga/penjemputan/{pickup}', PickupShow::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:pickup.view'])
    ->where('pickup', '[A-Za-z0-9_-]+')
    ->name('citizen.pickup.show');

Route::livewire('/warga/riwayat-pencairan', WithdrawalHistory::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.view'])
    ->name('citizen.withdrawal-history');

Route::get('/pengurus/pencairan-digital', static function (Request $request) {
    $actor = $request->user();
    abort_unless($actor instanceof User && $actor->hasRole('admin', 'bendahara')
        && $actor->status->value === 'aktif' && Schema::hasTable('sandbox_payouts'), 403);

    return new RedirectResponse($actor->hasRole('admin')
        ? SandboxPayouts::getUrl()
        : route('treasurer.reports', ['metode' => 'digital']));
})
    ->middleware(['auth', 'session.fresh:30', 'permission:withdrawal.view'])->name('payout.monitor');
Route::get('/pengurus/pencairan-digital/laporan', PayoutReportController::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:withdrawal.view', 'throttle:exports'])->name('payout.report');

Route::livewire('/warga/pencairan-digital/ajukan', PayoutForm::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.request', 'throttle:financial'])
    ->name('citizen.payout.create');
Route::get('/warga/riwayat-pencairan-digital', function () {
    abort_unless(Schema::hasTable('sandbox_payouts'), 404);

    return new RedirectResponse(route('citizen.withdrawal-history', ['metode' => 'digital']));
})
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.view'])
    ->name('citizen.payout.history');
Route::livewire('/warga/pencairan-digital/{payout}', PayoutShow::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.view'])
    ->where('payout', '[A-Za-z0-9_-]+')->name('citizen.payout.show');

Route::livewire('/warga/pencairan/ajukan', WithdrawalRequestForm::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.request', 'throttle:financial'])
    ->name('citizen.withdrawal.create');

Route::livewire('/warga/pencairan/{withdrawal}', WithdrawalShow::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.view'])
    ->where('withdrawal', '[A-Za-z0-9_-]+')
    ->name('citizen.withdrawal.show');

Route::livewire('/warga/pencairan/{withdrawal}/bukti', WithdrawalReceipt::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:withdrawal.view'])
    ->where('withdrawal', '[A-Za-z0-9_-]+')
    ->name('citizen.withdrawal.receipt');

Route::livewire('/petugas/penjemputan/{pickup}', PickupTask::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'permission:pickup.execute', 'throttle:financial'])
    ->where('pickup', '[A-Za-z0-9_-]+')
    ->name('officer.pickup.task');

Route::livewire('/warga/riwayat-sembako', GroceryHistory::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:grocery.view'])
    ->name('citizen.grocery-history');

Route::livewire('/warga/sembako/ajukan', GroceryRequestForm::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:grocery.request', 'throttle:financial'])
    ->name('citizen.grocery.create');

Route::livewire('/warga/sembako/{redemption}', GroceryShow::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:grocery.view'])
    ->where('redemption', '[A-Za-z0-9_-]+')
    ->name('citizen.grocery.show');

Route::livewire('/warga/sembako/{redemption}/bukti', GroceryReceipt::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:grocery.view'])
    ->where('redemption', '[A-Za-z0-9_-]+')
    ->name('citizen.grocery.receipt');

Route::livewire('/petugas/sembako', GroceryTasks::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'throttle:financial'])
    ->name('officer.grocery.tasks');

Route::livewire('/petugas/layanan-keliling', MobileServiceTasks::class)
    ->middleware(['role:petugas', 'auth', 'session.fresh:30', 'permission:mobile-service.operate'])
    ->name('officer.mobile-services');

Route::get('/media/pickups/{media}', PickupMediaController::class)
    ->middleware(['auth', 'session.fresh:30'])
    ->where('media', '[A-Za-z0-9-]+')
    ->name('pickup.media');

Route::get('/media/withdrawals/{media}', WithdrawalProofController::class)
    ->middleware(['auth', 'session.fresh:30'])
    ->where('media', '[A-Za-z0-9-]+')
    ->name('withdrawal.proof');

Route::get('/media/groceries/{media}', GroceryProofController::class)
    ->middleware(['auth', 'session.fresh:30'])
    ->where('media', '[A-Za-z0-9-]+')
    ->name('grocery.proof');

Route::get('/laporan/ekspor/{export}', ReportExportController::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:report.export', 'throttle:exports'])
    ->where('export', '[A-Za-z0-9-]+')
    ->name('reports.export.download');

Route::livewire('/warga/kartu-nasabah', CustomerCard::class)
    ->middleware(['role:warga', 'auth', 'session.fresh:30', 'permission:customer.view'])
    ->name('citizen.customer-card');

Route::livewire('/dashboard/bendahara', TreasurerDashboard::class)
    ->middleware(['role:bendahara', 'auth', 'session.fresh:30', 'permission:withdrawal.view'])
    ->name('treasurer.dashboard');

Route::livewire('/bendahara/pencairan', WithdrawalPayments::class)
    ->middleware(['role:bendahara', 'auth', 'session.fresh:30', 'permission:withdrawal.pay', 'throttle:financial'])
    ->name('treasurer.withdrawal.payments');

Route::livewire('/bendahara/laporan', Reports::class)
    ->middleware(['role:bendahara', 'auth', 'session.fresh:30', 'permission:report.view', 'throttle:exports'])
    ->name('treasurer.reports');

Route::livewire('/profil/kata-sandi', ProfilePassword::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:profile.view'])
    ->name('profile.password');

Route::livewire('/profil/telegram', TelegramSettings::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:profile.view'])
    ->name('telegram.settings');

Route::livewire('/notifikasi', NotificationCenter::class)
    ->middleware(['auth', 'session.fresh:30', 'permission:notification.view'])
    ->name('notifications.index');

if (app()->environment('testing')) {
    Route::get('/_test/environment', function (Request $request): JsonResponse {
        $token = (string) config('app.test_environment_token');
        abort_unless(strlen($token) >= 32 && hash_equals($token, (string) $request->header('X-Test-Environment')), 404);

        return response()->json(['environment' => app()->environment(), 'database' => config('database.connections.'.config('database.default').'.database')]);
    });

    Route::get('/_test/visible-users/{user}', function (Request $request, VisibleUsers $visibleUsers, int $user): JsonResponse {
        $visibleUser = $visibleUsers->queryFor($request->user())->findOrFail($user);

        return response()->json(['id' => $visibleUser->id]);
    })->middleware(['auth', 'permission:user.view'])->name('test.visible-users.show');
}
