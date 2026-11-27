<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\CustomersRegions\Models\Dusun;
use App\Domain\CustomersRegions\Models\Rt;
use App\Domain\CustomersRegions\Models\Rw;
use App\Domain\CustomersRegions\Models\ServiceArea;
use App\Domain\Pickups\Enums\PickupStatus;
use App\Domain\Pickups\Models\PickupRequest;
use App\Http\Middleware\EnsureSessionIsFresh;
use App\Http\Middleware\RequirePermission;
use App\Livewire\Notifications\NotificationCenter;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\RoleFixtures;
use Tests\TestCase;

final class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_renders_only_the_authenticated_recipients_notifications(): void
    {
        $recipient = User::factory()->create();
        $otherRecipient = User::factory()->create();
        $own = Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'type' => 'deposit.finalized',
            'title' => 'Notifikasi milik saya',
        ]);
        Notification::factory()->create([
            'recipient_id' => $otherRecipient->getKey(),
            'title' => 'Notifikasi orang lain',
        ]);

        $this->notificationCenterFor($recipient)
            ->assertSee($own->title)
            ->assertDontSee('Notifikasi orang lain')
            ->assertSee('Belum dibaca');
    }

    public function test_it_marks_only_the_authenticated_recipients_unread_notification_as_read(): void
    {
        $recipient = User::factory()->create();
        $otherRecipient = User::factory()->create();
        $own = Notification::factory()->create(['recipient_id' => $recipient->getKey(), 'read_at' => null]);
        $other = Notification::factory()->create(['recipient_id' => $otherRecipient->getKey(), 'read_at' => null]);

        $this->notificationCenterFor($recipient)
            ->call('markAsRead', $own->getKey())
            ->assertDispatched('notifications-unread-updated', count: 0)
            ->assertHasNoErrors();

        self::assertNotNull($own->refresh()->read_at);
        self::assertNull($other->refresh()->read_at);
    }

    public function test_citizen_header_displays_recipient_unread_notification_count_and_marks_active_route(): void
    {
        $citizen = User::factory()->create();
        $otherCitizen = User::factory()->create();
        $this->grant($citizen, 'warga', 'profile.view', 'notification.view');

        Notification::factory()->count(2)->create([
            'recipient_id' => $citizen->getKey(),
            'read_at' => null,
        ]);
        Notification::factory()->create([
            'recipient_id' => $citizen->getKey(),
            'read_at' => CarbonImmutable::parse('2026-08-01 09:00:00'),
        ]);
        Notification::factory()->count(3)->create([
            'recipient_id' => $otherCitizen->getKey(),
            'read_at' => null,
        ]);

        $this->actingAs($citizen)
            ->get(route('citizen.dashboard'))
            ->assertOk()
            ->assertSee('data-citizen-notification-bell', false)
            ->assertSee('href="/notifikasi"', false)
            ->assertSee('aria-label="Notifikasi, 2 belum dibaca"', false)
            ->assertSee('>2</span>', false);

        $this->actingAs($citizen)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee('aria-label="Notifikasi, 2 belum dibaca"', false);
    }

    public function test_it_is_idempotent_when_own_notification_was_already_read_or_won_by_a_concurrent_request(): void
    {
        $recipient = User::factory()->create();
        $readAt = CarbonImmutable::parse('2026-08-01 10:00:00');
        $notification = Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'read_at' => $readAt,
        ]);

        $this->notificationCenterFor($recipient)
            ->call('markAsRead', $notification->getKey())
            ->assertHasNoErrors();

        self::assertSame($readAt->format('Y-m-d H:i:s'), $notification->refresh()->getRawOriginal('read_at'));
    }

    public function test_it_denies_attempts_to_mark_another_recipients_notification_as_read(): void
    {
        $recipient = User::factory()->create();
        $other = Notification::factory()->create(['read_at' => null]);

        $this->notificationCenterFor($recipient)
            ->call('markAsRead', $other->getKey())
            ->assertForbidden();

        self::assertNull($other->refresh()->read_at);
    }

    public function test_it_redacts_unapproved_and_sensitive_content_by_default(): void
    {
        $recipient = User::factory()->create();
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'type' => 'account.security',
            'title' => 'Kode pemulihan tersedia',
            'body' => 'Gunakan kode ABC-123 untuk melanjutkan.',
        ]);
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'type' => 'unknown.event',
            'title' => 'Judul internal yang tidak dikenal',
            'body' => 'Isi internal yang tidak dikenal.',
        ]);

        $this->notificationCenterFor($recipient)
            ->assertDontSee('Kode pemulihan tersedia')
            ->assertDontSee('Gunakan kode ABC-123')
            ->assertDontSee('Judul internal yang tidak dikenal')
            ->assertDontSee('Isi internal yang tidak dikenal')
            ->assertSee('Notifikasi baru')
            ->assertSee('Detail notifikasi tidak dapat ditampilkan.', 2);
    }

    public function test_it_renders_only_explicitly_approved_content_types(): void
    {
        $recipient = User::factory()->create();
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'type' => 'deposit.finalized',
            'title' => 'Setoran selesai',
            'body' => 'Setoran Anda telah selesai diproses.',
        ]);

        $this->notificationCenterFor($recipient)
            ->assertSee('Setoran selesai')
            ->assertSee('Setoran Anda telah selesai diproses.');
    }

    public function test_it_denies_reference_destinations_when_no_production_gate_is_registered(): void
    {
        $recipient = User::factory()->create();
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'reference' => '/riwayat',
        ]);

        $this->notificationCenterFor($recipient)
            ->assertDontSee('href="/riwayat"', false);
    }

    public function test_it_only_renders_a_destination_when_an_existing_gate_authorizes_a_safe_non_id_reference(): void
    {
        $recipient = User::factory()->create();
        Gate::define('view-notification-reference', static fn (User $actor, string $reference): bool => $actor->is($recipient) && $reference === '/riwayat');

        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'reference' => '/riwayat',
            'title' => 'Riwayat tersedia',
        ]);
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'reference' => '/transactions/42',
            'title' => 'Referensi ID langsung',
        ]);

        $this->notificationCenterFor($recipient)
            ->assertSee('href="/riwayat"', false)
            ->assertDontSee('href="/transactions/42"', false);
    }

    public function test_it_renders_an_authorized_concrete_pickup_reference_for_its_customer(): void
    {
        $recipient = User::factory()->create();
        $dusun = Dusun::query()->create(['code' => 'DS-NOT-OWNED', 'name' => 'Dusun notifikasi', 'is_active' => true]);
        $rw = Rw::query()->create(['dusun_id' => $dusun->id, 'code' => 'RW-NOT-OWNED', 'name' => 'RW notifikasi', 'is_active' => true]);
        $rt = Rt::query()->create(['rw_id' => $rw->id, 'code' => 'RT-NOT-OWNED', 'name' => 'RT notifikasi', 'is_active' => true]);
        $area = ServiceArea::query()->create(['name' => 'Area notifikasi', 'is_active' => true]);
        $pickup = PickupRequest::query()->create([
            'request_number' => 'PUP-NOTIFICATION-OWNED',
            'customer_id' => $recipient->id,
            'rt_id' => $rt->id,
            'service_area_id' => $area->id,
            'address' => 'Alamat notifikasi warga',
            'selected_date' => today()->addDay(),
            'estimated_weight_kg' => '1.000',
            'status' => PickupStatus::Waiting,
        ]);
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'reference' => route('citizen.pickup.show', $pickup, false),
        ]);

        $this->notificationCenterFor($recipient)
            ->assertSee('href="'.route('citizen.pickup.show', $pickup, false).'"', false);
    }

    public function test_it_hides_a_concrete_pickup_reference_not_owned_by_the_recipient(): void
    {
        $recipient = User::factory()->create();
        $other = User::factory()->create();
        $dusun = Dusun::query()->create(['code' => 'DS-NOT-OTHER', 'name' => 'Dusun notifikasi lain', 'is_active' => true]);
        $rw = Rw::query()->create(['dusun_id' => $dusun->id, 'code' => 'RW-NOT-OTHER', 'name' => 'RW notifikasi lain', 'is_active' => true]);
        $rt = Rt::query()->create(['rw_id' => $rw->id, 'code' => 'RT-NOT-OTHER', 'name' => 'RT notifikasi lain', 'is_active' => true]);
        $area = ServiceArea::query()->create(['name' => 'Area notifikasi lain', 'is_active' => true]);
        $pickup = PickupRequest::query()->create([
            'request_number' => 'PUP-NOTIFICATION-OTHER',
            'customer_id' => $other->id,
            'rt_id' => $rt->id,
            'service_area_id' => $area->id,
            'address' => 'Alamat notifikasi warga lain',
            'selected_date' => today()->addDay(),
            'estimated_weight_kg' => '1.000',
            'status' => PickupStatus::Waiting,
        ]);
        Notification::factory()->create([
            'recipient_id' => $recipient->getKey(),
            'reference' => route('citizen.pickup.show', $pickup, false),
        ]);

        $this->notificationCenterFor($recipient)
            ->assertDontSee('href="'.route('citizen.pickup.show', $pickup, false).'"', false);
    }

    public function test_it_renders_an_accessible_empty_state(): void
    {
        $this->notificationCenterFor(User::factory()->create())
            ->assertSee('Belum ada notifikasi')
            ->assertSee('aria-live="polite"', false);
    }

    public function test_notification_center_route_has_the_exact_effective_middleware_contract(): void
    {
        $route = Route::getRoutes()->getByName('notifications.index');

        self::assertNotNull($route);
        self::assertSame([
            'web',
            'auth',
            'session.fresh:30',
            'permission:notification.view',
        ], $route->middleware());
        self::assertSame($this->gatheredNotificationMiddleware(), app('router')->gatherRouteMiddleware($route));
    }

    public function test_notification_center_route_redirects_guests_to_login(): void
    {
        $this->get(route('notifications.index'))
            ->assertRedirectToRoute('login');
    }

    public function test_notification_center_route_forbids_authenticated_actor_without_notification_view_permission(): void
    {
        $this->actingAs(User::factory()->inactive()->create())
            ->get(route('notifications.index'))
            ->assertRedirectToRoute('login');
    }

    public function test_notification_center_route_redirects_a_stale_session_to_login_without_rendering_notifications(): void
    {
        $recipient = User::factory()->create();
        $this->grant($recipient, 'warga', 'notification.view');

        $this->withSession([
            EnsureSessionIsFresh::LAST_ACTIVITY_KEY => now()->subMinutes(30)->getTimestamp(),
        ])
            ->actingAs($recipient)
            ->get(route('notifications.index'))
            ->assertRedirectToRoute('login');

        $this->assertGuest();
    }

    /** @return list<string> */
    private function gatheredNotificationMiddleware(): array
    {
        return [
            EncryptCookies::class,
            AddQueuedCookiesToResponse::class,
            StartSession::class,
            ShareErrorsFromSession::class,
            PreventRequestForgery::class,
            Authenticate::class,
            SubstituteBindings::class,
            EnsureSessionIsFresh::class.':30',
            RequirePermission::class.':notification.view',
        ];
    }

    private function grant(User $user, string $roleName, string ...$permissionNames): void
    {
        $user = RoleFixtures::assign($user, $permissionNames, $roleName);
    }

    /** @return Testable<NotificationCenter> */
    private function notificationCenterFor(User $user): Testable
    {
        Livewire::actingAs($user);

        return Livewire::test(NotificationCenter::class);
    }
}
