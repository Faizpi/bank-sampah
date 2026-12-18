<x-filament-panels::page>
    @if (session('operations_notice'))
        <div class="mb-6 rounded-lg border border-success-200 bg-success-50 px-4 py-3 text-sm text-success-800" role="status">{{ session('operations_notice') }}</div>
    @endif

    @if ($integrityCheckMessage !== '')
        <div class="mb-6 rounded-lg border px-4 py-3 text-sm {{ $integrityCheckOk ? 'border-success-200 bg-success-50 text-success-800' : 'border-danger-200 bg-danger-50 text-danger-800' }}" role="status">
            {{ $integrityCheckMessage }}
        </div>
    @endif

    @if ($canRunBackup)
        <section class="rounded-xl border border-emerald-200 bg-white p-5 shadow-sm" aria-labelledby="drp-quick-backup-title">
            <h2 id="drp-quick-backup-title" class="text-xl font-semibold text-gray-950">Cadangan otomatis DRP (SQL + Media ZIP)</h2>
            <p class="mt-1 max-w-3xl text-sm leading-6 text-gray-600">Buat pasangan cadangan basis data (.sql) dan arsip berkas bukti (.zip) secara langsung lengkap dengan verifikasi hash SHA-256 otomatis.</p>
            <form wire:submit="runQuickBackup" class="mt-5 grid w-full max-w-3xl gap-4 sm:grid-cols-2">
                <div>
                    <label for="quick-backup-retention" class="block text-sm font-medium text-gray-800">Masa retensi (hari)</label>
                    <input id="quick-backup-retention" wire:model="quickBackupRetentionDays" type="number" min="1" max="365" required class="mt-2 backoffice-form-control">
                    @error('quickBackupRetentionDays')<p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="quick-backup-password" class="block text-sm font-medium text-gray-800">Konfirmasi kata sandi Admin</label>
                    <input id="quick-backup-password" wire:model="quickBackupPassword" type="password" autocomplete="current-password" placeholder="Masukkan kata sandi Admin" required class="mt-2 backoffice-form-control">
                    @error('quickBackupPassword')<p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="runQuickBackup" class="min-h-11 w-full rounded-lg bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 sm:w-auto">
                        <span wire:loading.remove wire:target="runQuickBackup">Buat cadangan sekarang</span>
                        <span wire:loading wire:target="runQuickBackup">Membuat cadangan SQL &amp; ZIP...</span>
                    </button>
                </div>
            </form>
        </section>
    @endif

    @if ($canViewBackups)
        <section class="mt-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm" aria-labelledby="backup-history-title">
            <h2 id="backup-history-title" class="text-xl font-semibold text-gray-950">Riwayat cadangan &amp; aksi DRP</h2>
            <p class="mt-1 text-sm text-gray-600">Cadangan yang dibuat dari panel ini dapat langsung diunduh, diperiksa integritas SHA-256, atau dipulihkan kembali.</p>
            @if ($backups->isEmpty())
                <p class="mt-3 text-sm text-gray-600">Belum ada metadata cadangan yang dapat ditampilkan.</p>
            @else
                <div class="mt-4 space-y-3">
                    @foreach ($backups as $backup)
                        @php($hasLocalFiles = in_array($backup->id, $localBackupIds, true))
                        <details class="group rounded-lg border border-gray-200 p-4" @if ($loop->first) open @endif>
                            <summary class="flex min-h-11 cursor-pointer list-none items-start justify-between gap-4 rounded-md focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2">
                                <span class="min-w-0">
                                    <span class="block font-semibold text-gray-950">Cadangan #{{ $backup->id }} · {{ \App\Support\StatusLabel::for($backup->status) }}</span>
                                    <span class="mt-1 block text-xs text-gray-500">Dibuat {{ $backup->created_at?->setTimezone('Asia/Jakarta')->format('d M Y H:i') ?? 'tanggal tidak tersedia' }} · Pemulihan: {{ $backup->restore_verification_result?->value ? \App\Support\StatusLabel::for($backup->restore_verification_result) : 'Belum diuji' }}</span>
                                </span>
                                <svg data-disclosure-chevron viewBox="0 0 24 24" class="mt-2 size-5 shrink-0 text-primary-700 transition-transform group-open:rotate-180 motion-reduce:transition-none" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </summary>
                            <dl class="mt-4 grid gap-3 border-t border-gray-200 pt-4 text-sm sm:grid-cols-2">
                                <div>
                                    <dt class="text-gray-600">Basis data</dt>
                                    <dd class="mt-1 font-medium text-gray-950">{{ $backup->database_location_alias }} · {{ $backup->humanSize($backup->database_size_bytes) }}</dd>
                                    <dd class="mt-0.5 break-all font-mono text-xs text-gray-500">SHA-256: {{ $backup->database_sha256 }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-600">Media</dt>
                                    <dd class="mt-1 font-medium text-gray-950">{{ $backup->media_location_alias }} · {{ $backup->humanSize($backup->media_size_bytes) }}</dd>
                                    <dd class="mt-0.5 break-all font-mono text-xs text-gray-500">SHA-256: {{ $backup->media_sha256 }}</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-600">Pemulihan</dt>
                                    <dd class="mt-1 text-gray-950">{{ $backup->restore_verification_result?->value ? \App\Support\StatusLabel::for($backup->restore_verification_result) : 'Belum diuji' }}@if ($backup->restore_tested_at) ({{ $backup->restore_tested_at->setTimezone('Asia/Jakarta')->format('d M Y H:i') }})@endif</dd>
                                </div>
                                <div>
                                    <dt class="text-gray-600">Retensi</dt>
                                    <dd class="mt-1 text-gray-950">{{ $backup->retention_until->setTimezone('Asia/Jakarta')->format('d M Y H:i') }}</dd>
                                </div>
                            </dl>
                            @if ($hasLocalFiles)
                                <div class="mt-4 flex flex-wrap gap-2.5 border-t border-gray-100 pt-4">
                                    <a href="{{ route('operations.drp-backups.download', ['backup' => $backup->id, 'artifact' => 'database']) }}" class="inline-flex min-h-10 items-center rounded-lg border border-gray-300 bg-white px-3.5 text-xs font-semibold text-gray-800 hover:bg-gray-50">Unduh SQL</a>
                                    <a href="{{ route('operations.drp-backups.download', ['backup' => $backup->id, 'artifact' => 'media']) }}" class="inline-flex min-h-10 items-center rounded-lg border border-gray-300 bg-white px-3.5 text-xs font-semibold text-gray-800 hover:bg-gray-50">Unduh Media (ZIP)</a>
                                    <button type="button" wire:click="verifyBackupIntegrity({{ $backup->id }})" wire:loading.attr="disabled" class="inline-flex min-h-10 items-center rounded-lg border border-sky-300 bg-sky-50 px-3.5 text-xs font-semibold text-sky-900 hover:bg-sky-100">Verifikasi SHA-256</button>
                                    @if ($canRestoreBackup && $backup->status === \App\Domain\Operations\Enums\BackupStatus::Succeeded)
                                        <button type="button" wire:click="selectBackupForRestore({{ $backup->id }})" x-on:click="$dispatch('open-dialog', { id: 'drp-restore-backup-dialog', invoker: $el })" class="inline-flex min-h-10 items-center rounded-lg bg-amber-600 px-3.5 text-xs font-semibold text-white hover:bg-amber-700">Pulihkan cadangan ini</button>
                                    @endif
                                </div>
                            @endif
                        </details>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if ($canRestoreBackup)
        <section class="mt-6 rounded-xl border border-amber-200 bg-amber-50/60 p-5 shadow-sm" aria-labelledby="drp-upload-restore-title">
            <h2 id="drp-upload-restore-title" class="text-xl font-semibold text-gray-950">Pulihkan dari berkas SQL (.sql)</h2>
            <p class="mt-1 max-w-3xl text-sm leading-6 text-gray-700">Unggah berkas cadangan .sql lokal untuk memulihkan tabel dan data basis data secara langsung. Pastikan pengiriman pencairan otomatis sedang nonaktif sebelum memulihkan data.</p>
            <form wire:submit="restoreUploadedSql" class="mt-5 grid w-full max-w-3xl gap-4 sm:grid-cols-2">
                <div>
                    <label for="restore-sql-file" class="block text-sm font-medium text-gray-800">Berkas cadangan (.sql)</label>
                    <input id="restore-sql-file" wire:model="restoreSqlFile" type="file" accept=".sql" required class="mt-2 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800">
                    @error('restoreSqlFile')<p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="restore-sql-password" class="block text-sm font-medium text-gray-800">Konfirmasi kata sandi Admin</label>
                    <input id="restore-sql-password" wire:model="restoreSqlPassword" type="password" autocomplete="current-password" placeholder="Masukkan kata sandi Admin" required class="mt-2 backoffice-form-control">
                    @error('restoreSqlPassword')<p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" wire:loading.attr="disabled" wire:target="restoreUploadedSql,restoreSqlFile" class="min-h-11 w-full rounded-lg bg-amber-700 px-5 text-sm font-semibold text-white hover:bg-amber-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 sm:w-auto">
                        <span wire:loading.remove wire:target="restoreUploadedSql">Pulihkan basis data dari SQL</span>
                        <span wire:loading wire:target="restoreUploadedSql">Memulihkan basis data...</span>
                    </button>
                </div>
            </form>
        </section>
    @endif

    <x-ui.dialog id="drp-restore-backup-dialog" name="drp-restore-backup" title="Pulihkan dari cadangan tersimpan" description="Sistem akan memverifikasi SHA-256 berkas cadangan terlebih dahulu lalu memulihkan basis data dan berkas media.">
        <p class="text-sm text-gray-700">Anda akan memulihkan <strong>Cadangan #{{ $restoreFromLogId }}</strong>. Data setelah waktu cadangan tersebut akan digantikan oleh isi cadangan.</p>
        <div class="mt-4">
            <label for="restore-from-log-password" class="block text-sm font-medium text-gray-800">Kata sandi Admin saat ini</label>
            <input id="restore-from-log-password" wire:model="restoreFromLogPassword" type="password" autocomplete="current-password" placeholder="Masukkan kata sandi Admin" class="mt-2 backoffice-form-control">
            @error('restoreFromLogPassword')<p class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
        </div>
        <x-slot:actions>
            <x-ui.button type="button" variant="secondary" x-on:click="closeModal()">Batal</x-ui.button>
            <x-ui.button type="button" wire:click="restoreBackupById" wire:loading.attr="disabled" wire:target="restoreBackupById">Ya, pulihkan sekarang</x-ui.button>
        </x-slot:actions>
    </x-ui.dialog>

    <details class="mt-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <summary class="cursor-pointer text-base font-semibold text-gray-900">Pencatatan metadata manual / cadangan eksternal (opsional)</summary>
        @if ($canRunBackup)
            <section class="mt-5 border-t border-gray-200 pt-5" aria-labelledby="technical-backup-title">
                <h2 id="technical-backup-title" class="text-lg font-semibold text-gray-950">Catat metadata cadangan</h2>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-gray-600">Buat berkas cadangan secara terpisah, lalu catat datanya di sini.</p>
                <form x-on:submit.prevent="if ($el.reportValidity()) $dispatch('open-dialog', { id: 'backup-metadata-dialog', invoker: $event.submitter })" class="mt-5 grid w-full max-w-3xl gap-4 sm:grid-cols-2">
                    @foreach ([
                        ['backup-database-alias', 'backupDatabaseAlias', 'Lokasi basis data', 'text', 'Contoh: backup-db-20260811'],
                        ['backup-media-alias', 'backupMediaAlias', 'Lokasi media', 'text', 'Contoh: backup-media-20260811'],
                        ['backup-database-sha256', 'backupDatabaseSha256', 'Kode pemeriksaan cadangan basis data', 'text', '64 karakter heksadesimal'],
                        ['backup-media-sha256', 'backupMediaSha256', 'Kode pemeriksaan cadangan media', 'text', '64 karakter heksadesimal'],
                        ['backup-database-size-bytes', 'backupDatabaseSizeBytes', 'Ukuran basis data (byte)', 'text', ''],
                        ['backup-media-size-bytes', 'backupMediaSizeBytes', 'Ukuran media (byte)', 'text', ''],
                        ['backup-retention-until', 'backupRetentionUntil', 'Pertahankan sampai', 'datetime-local', ''],
                        ['backup-operator-key', 'backupOperatorKey', 'Kunci operasi', 'text', 'Kunci unik minimal 16 karakter'],
                    ] as [$id, $property, $label, $type, $placeholder])
                        <div>
                            <label for="{{ $id }}" class="block text-sm font-medium text-gray-800">{{ $label }}</label>
                            <input id="{{ $id }}" wire:model="{{ $property }}" type="{{ $type }}" @if ($placeholder !== '') placeholder="{{ $placeholder }}" @endif @if (str_contains($property, 'Sha256')) minlength="64" maxlength="64" @elseif ($property === 'backupOperatorKey') minlength="16" maxlength="191" @endif @if (str_contains($property, 'SizeBytes')) inputmode="numeric" @endif required class="mt-2 backoffice-form-control" @error($property) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
                            @error($property)<p id="{{ $id }}-error" class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <div class="sm:col-span-2"><button type="submit" class="min-h-11 w-full rounded-lg bg-emerald-700 px-4 text-sm font-semibold text-white hover:bg-emerald-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 sm:w-auto">Catat metadata cadangan</button></div>
                </form>
            </section>
        @endif

        @if ($canRestoreBackup)
            <section class="mt-6 border-t border-gray-200 pt-5" aria-labelledby="technical-restore-title">
                <h2 id="technical-restore-title" class="text-lg font-semibold text-gray-950">Verifikasi pemulihan</h2>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-gray-700">Catat hasil uji pemulihan eksternal secara manual.</p>
                <form x-on:submit.prevent="if ($el.reportValidity()) $dispatch('open-dialog', { id: 'restore-verification-dialog', invoker: $event.submitter })" class="mt-5 grid w-full max-w-3xl gap-4 sm:grid-cols-2">
                    @foreach ([
                        ['restore-backup-id', 'restoreBackupId', 'ID cadangan'],
                        ['restore-target-alias', 'restoreTargetAlias', 'Alias lingkungan verifikasi'],
                        ['restore-evidence-reference', 'restoreEvidenceReference', 'Referensi bukti verifikasi'],
                    ] as [$id, $property, $label])
                        <div>
                            <label for="{{ $id }}" class="block text-sm font-medium text-gray-800">{{ $label }}</label>
                            <input id="{{ $id }}" wire:model="{{ $property }}" @if ($property === 'restoreBackupId') inputmode="numeric" @elseif ($property === 'restoreEvidenceReference') minlength="43" maxlength="43" @endif required class="mt-2 backoffice-form-control" @error($property) aria-invalid="true" aria-describedby="{{ $id }}-error" @enderror>
                            @error($property)<p id="{{ $id }}-error" class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <div>
                        <label for="restore-result" class="block text-sm font-medium text-gray-800">Hasil verifikasi</label>
                        <select id="restore-result" wire:model="restoreResult" required class="mt-2 backoffice-form-control" @error('restoreResult') aria-invalid="true" aria-describedby="restore-result-error" @enderror><option value="">Pilih hasil</option><option value="passed">Lulus</option><option value="failed">Gagal</option></select>
                        @error('restoreResult')<p id="restore-result-error" class="mt-2 text-sm text-danger-700" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="sm:col-span-2"><button type="submit" class="min-h-11 w-full rounded-lg bg-sky-700 px-4 text-sm font-semibold text-white hover:bg-sky-800 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-600 focus-visible:ring-offset-2 sm:w-auto">Simpan hasil verifikasi</button></div>
                </form>
            </section>
        @endif
    </details>

    <x-ui.dialog id="backup-metadata-dialog" name="backup-metadata" title="Catat metadata cadangan" description="Berkas cadangan tidak dibuat oleh formulir ini.">
        <p>Lokasi, kode pemeriksaan, ukuran, status, dan retensi yang terlihat akan dicatat.</p>
        @if ($errors->hasAny(['backupDatabaseAlias', 'backupMediaAlias', 'backupDatabaseSha256', 'backupMediaSha256', 'backupDatabaseSizeBytes', 'backupMediaSizeBytes', 'backupRetentionUntil', 'backupOperatorKey']))
            <div role="alert" tabindex="-1" class="mt-4 rounded-lg border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800"><p class="font-semibold">Metadata belum dapat dicatat</p><ul class="mt-2 list-disc space-y-1 pl-5">@foreach (['backupDatabaseAlias', 'backupMediaAlias', 'backupDatabaseSha256', 'backupMediaSha256', 'backupDatabaseSizeBytes', 'backupMediaSizeBytes', 'backupRetentionUntil', 'backupOperatorKey'] as $field)@error($field)<li>{{ $message }}</li>@enderror @endforeach</ul><p class="mt-2 font-medium">Tutup dialog dan periksa kembali kolom metadata yang ditandai.</p></div>
        @endif
        <x-slot:actions><x-ui.button type="button" variant="secondary" x-on:click="closeModal()">Kembali</x-ui.button><x-ui.button type="button" wire:click="recordBackupMetadata" wire:loading.attr="disabled" wire:target="recordBackupMetadata">Catat metadata</x-ui.button></x-slot:actions>
    </x-ui.dialog>
    <x-ui.dialog id="restore-verification-dialog" name="restore-verification" title="Simpan hasil verifikasi pemulihan" description="Hasil akan dikaitkan dengan cadangan dan lingkungan yang dipilih.">
        <p>Pastikan referensi bukti dan hasil verifikasi sudah benar.</p>
        @if ($errors->hasAny(['restoreBackupId', 'restoreTargetAlias', 'restoreEvidenceReference', 'restoreResult']))
            <div role="alert" tabindex="-1" class="mt-4 rounded-lg border border-danger-200 bg-danger-50 p-4 text-sm text-danger-800"><p class="font-semibold">Verifikasi belum dapat disimpan</p><ul class="mt-2 list-disc space-y-1 pl-5">@foreach (['restoreBackupId', 'restoreTargetAlias', 'restoreEvidenceReference', 'restoreResult'] as $field)@error($field)<li>{{ $message }}</li>@enderror @endforeach</ul><p class="mt-2 font-medium">Tutup dialog dan periksa kembali data pemulihan yang ditandai.</p></div>
        @endif
        <x-slot:actions><x-ui.button type="button" variant="secondary" x-on:click="closeModal()">Kembali</x-ui.button><x-ui.button type="button" wire:click="recordRestoreVerification" wire:loading.attr="disabled" wire:target="recordRestoreVerification">Simpan hasil</x-ui.button></x-slot:actions>
    </x-ui.dialog>
</x-filament-panels::page>
