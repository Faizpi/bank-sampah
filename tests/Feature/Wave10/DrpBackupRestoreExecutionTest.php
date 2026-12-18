<?php

declare(strict_types=1);

use App\Domain\Communication\Enums\AnnouncementAudience;
use App\Domain\Communication\Enums\AnnouncementStatus;
use App\Domain\Communication\Models\Announcement;
use App\Domain\Operations\Enums\BackupRestoreVerificationResult;
use App\Domain\Operations\Enums\BackupStatus;
use App\Domain\Operations\Models\BackupLog;
use App\Domain\Operations\Services\BackupEligibilityValidator;
use App\Domain\Operations\Services\BackupExecutionService;
use App\Filament\Pages\TechnicalBackupsPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Fixtures\WorkflowFixture;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('media_private');
    $this->seed(WorkflowFixture::class);
    $this->admin = User::where('username', 'admin')->firstOrFail();
    $this->admin->forceFill(['password' => 'DrpAdmin#2026'])->save();
    $this->citizen = User::where('username', 'warga')->firstOrFail();
});

it('creates a verifiable backup pair, verifies SHA-256, downloads artifacts, and restores data cleanly', function (): void {
    Storage::disk('media_private')->put('pickups/sample-evidence.txt', 'bukti-penjemputan-asli');
    Announcement::query()->create([
        'announcement_number' => 'ANN-DRP-BEFORE',
        'title' => 'Pengumuman Sebelum Backup',
        'body' => 'Isi asli sebelum bencana simulasi.',
        'audience' => AnnouncementAudience::Public,
        'status' => AnnouncementStatus::Published,
        'publish_start' => now(),
        'published_at' => now(),
        'created_by' => $this->admin->id,
    ]);

    $this->actingAs($this->admin);
    Livewire::test(TechnicalBackupsPage::class)
        ->set('quickBackupRetentionDays', 30)
        ->set('quickBackupPassword', 'DrpAdmin#2026')
        ->call('runQuickBackup')
        ->assertHasNoErrors();

    $backup = BackupLog::latest('id')->firstOrFail();
    expect($backup->status)->toBe(BackupStatus::Succeeded)
        ->and($backup->database_size_bytes)->toBeGreaterThan(100)
        ->and($backup->media_size_bytes)->toBeGreaterThan(50);

    // Download routes require admin permission
    $this->actingAs($this->citizen)->get(route('operations.drp-backups.download', ['backup' => $backup->id, 'artifact' => 'database']))->assertForbidden();
    $this->actingAs($this->admin)->get(route('operations.drp-backups.download', ['backup' => $backup->id, 'artifact' => 'database']))->assertOk();
    $this->actingAs($this->admin)->get(route('operations.drp-backups.download', ['backup' => $backup->id, 'artifact' => 'media']))->assertOk();

    // Integrity verification passes
    $service = app(BackupExecutionService::class);
    $check = $service->verifyIntegrity($this->admin, $backup);
    expect($check['exists'])->toBeTrue()
        ->and($check['database_ok'])->toBeTrue()
        ->and($check['media_ok'])->toBeTrue();

    // Simulate disaster: mutate DB & delete media file
    Announcement::query()->create([
        'announcement_number' => 'ANN-DRP-AFTER',
        'title' => 'Pengumuman Setelah Backup',
        'body' => 'Seharusnya hilang setelah restore.',
        'audience' => AnnouncementAudience::Public,
        'status' => AnnouncementStatus::Published,
        'publish_start' => now(),
        'published_at' => now(),
        'created_by' => $this->admin->id,
    ]);
    Storage::disk('media_private')->delete('pickups/sample-evidence.txt');
    expect(Announcement::query()->where('title', 'Pengumuman Setelah Backup')->exists())->toBeTrue();
    expect(Storage::disk('media_private')->exists('pickups/sample-evidence.txt'))->toBeFalse();

    // Restore from stored backup via Livewire
    Livewire::test(TechnicalBackupsPage::class)
        ->call('selectBackupForRestore', $backup->id)
        ->set('restoreFromLogPassword', 'DrpAdmin#2026')
        ->call('restoreBackupById')
        ->assertHasNoErrors();

    expect(Announcement::query()->where('title', 'Pengumuman Sebelum Backup')->exists())->toBeTrue()
        ->and(Announcement::query()->where('title', 'Pengumuman Setelah Backup')->exists())->toBeFalse()
        ->and(Storage::disk('media_private')->get('pickups/sample-evidence.txt'))->toBe('bukti-penjemputan-asli');

    $verifiedLog = BackupLog::query()->where('backup_pair_uuid', $backup->backup_pair_uuid)->firstOrFail();
    expect($verifiedLog->restore_verification_result)->toBe(BackupRestoreVerificationResult::Passed)
        ->and(app(BackupEligibilityValidator::class)->isEligible($verifiedLog, now()))->toBeTrue();
});

it('rejects restoring a tampered backup file whose SHA-256 no longer matches', function (): void {
    $service = app(BackupExecutionService::class);
    $backup = $service->createBackupPair($this->admin, 'DrpAdmin#2026', 30);

    $dbPath = $service->artifactFullPath($backup->database_location_alias);
    file_put_contents((string) $dbPath, "\n-- tampered", FILE_APPEND);

    $check = $service->verifyIntegrity($this->admin, $backup);
    expect($check['database_ok'])->toBeFalse();

    expect(fn () => $service->restoreFromBackup($this->admin, $backup, 'DrpAdmin#2026'))
        ->toThrow(ValidationException::class);
});

it('restores database from an uploaded sql file through backoffice', function (): void {
    $service = app(BackupExecutionService::class);
    $backup = $service->createBackupPair($this->admin, 'DrpAdmin#2026', 30);
    $sqlPath = (string) $service->artifactFullPath($backup->database_location_alias);
    $sqlContent = (string) file_get_contents($sqlPath);

    Announcement::query()->create([
        'announcement_number' => 'ANN-DRP-UPLOAD',
        'title' => 'Data Sementara Sebelum Upload Restore',
        'body' => 'Akan dihapus saat restore SQL.',
        'audience' => AnnouncementAudience::Public,
        'status' => AnnouncementStatus::Published,
        'publish_start' => now(),
        'published_at' => now(),
        'created_by' => $this->admin->id,
    ]);
    expect(Announcement::query()->where('title', 'Data Sementara Sebelum Upload Restore')->exists())->toBeTrue();

    $upload = UploadedFile::fake()->createWithContent('cadangan-uji.sql', $sqlContent);

    $this->actingAs($this->admin);
    Livewire::test(TechnicalBackupsPage::class)
        ->set('restoreSqlFile', $upload)
        ->set('restoreSqlPassword', 'DrpAdmin#2026')
        ->call('restoreUploadedSql')
        ->assertHasNoErrors();

    expect(Announcement::query()->where('title', 'Data Sementara Sebelum Upload Restore')->exists())->toBeFalse();
});
