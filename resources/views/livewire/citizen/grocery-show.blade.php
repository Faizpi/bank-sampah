<x-slot:title>Penukaran sembako</x-slot:title>
<section class="grid gap-6" aria-labelledby="grocery-status-title">
    <x-ui.page-heading id="grocery-status-title" title="Status penukaran sembako" mascot="3" />
    @if (session('success'))<p role="status" class="rounded-xl border border-forest-600/25 bg-success-bg p-4 leading-relaxed">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="space-y-1.5 rounded-xl border border-terracotta bg-danger-bg p-4">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @php($locked = $redemption->exception_reported_at && ! $redemption->exception_resolved_at)
    <x-ui.panel title="Paket Anda">
        <div class="space-y-5">
            <div class="space-y-1.5">
                <p class="text-body-sm font-bold text-forest-700">{{ $redemption->request_number }}</p>
                <p class="text-title font-bold text-deep-green">{{ data_get($redemption->package_snapshot, 'name') }}</p>
                <p class="text-h2 amount-tabular font-bold text-forest-700">Rp {{ number_format($redemption->value_snapshot, 0, ',', '.') }}</p>
            </div>

            <dl class="grid gap-4 rounded-lg bg-warm-canvas p-4 sm:grid-cols-2">
                <div>
                    <dt class="text-caption font-medium text-text-secondary">Status penukaran</dt>
                    <dd class="mt-1.5 font-semibold text-deep-green">{{ $locked && $redemption->exception_kind === 'cancellation_request' ? 'Permintaan batal sedang dikonfirmasi' : \App\Support\StatusLabel::for($redemption->status) }}</dd>
                </div>
                <div>
                    <dt class="text-caption font-medium text-text-secondary">Isi paket</dt>
                    <dd class="mt-1.5 whitespace-pre-line leading-relaxed text-deep-green">{{ data_get($redemption->package_snapshot, 'contents') }}</dd>
                </div>
                <div>
                    <dt class="text-caption font-medium text-text-secondary">Asal kanal pengajuan</dt>
                    <dd class="mt-1.5 font-semibold text-deep-green">{{ \App\Support\SourceChannel::label($redemption->source_channel) }}</dd>
                </div>
            </dl>

            <div class="space-y-3 leading-relaxed text-text-primary">
                @if ($locked)
                    <p role="alert" class="rounded-lg border border-border bg-warning-bg p-3.5 font-medium text-deep-green">{{ $redemption->exception_kind === 'cancellation_request' ? 'Petugas memastikan paket belum diserahkan sebelum pembatalan dan pengembalian saldo.' : 'Admin sedang memastikan penyerahan paket. Jangan meminta penyerahan kedua.' }}</p>
                @elseif ($redemption->status->value === 'menunggu_petugas')
                    <p>Menunggu petugas menyiapkan paket.</p>
                @elseif ($redemption->status->value === 'siap_diambil')
                    <p>Paket siap diambil. Temui {{ $redemption->claimant?->name ?? 'Petugas' }} dan pastikan nama serta isi paket sesuai.</p>
                @elseif ($redemption->status->value === 'diproses_petugas')
                    <p>Paket sedang disiapkan oleh {{ $redemption->claimant?->name ?? 'Petugas' }}.</p>
                @endif

                <p class="text-text-secondary">{{ $redemption->balanceHold?->status === 'aktif' ? 'Saldo disisihkan sampai paket diserahkan.' : ($redemption->receipt_ledger_entry_id ? 'Saldo sudah dipotong untuk penukaran ini.' : 'Tidak ada saldo yang disisihkan untuk pengajuan ini.') }}</p>

                @if ($redemption->cancellation_reason || $redemption->rejection_reason)
                    <p class="rounded-lg border border-border bg-warm-canvas p-3.5"><span class="font-semibold text-deep-green">Alasan:</span> {{ $redemption->cancellation_reason ?? $redemption->rejection_reason }}</p>
                @endif
            </div>

            @if ((! $redemption->status->isTerminal() && ! $locked) || $redemption->receipt_ledger_entry_id)
                <div class="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                    @if (! $redemption->status->isTerminal() && ! $locked)
                        <x-ui.button variant="secondary" wire:click="cancel" wire:loading.attr="disabled">{{ $redemption->claimed_by_id === null ? 'Batalkan pengajuan' : 'Minta pembatalan' }}</x-ui.button>
                    @endif
                    @if ($redemption->receipt_ledger_entry_id)
                        <a class="inline-flex min-h-touch items-center px-2 font-bold text-forest-600 underline underline-offset-4 hover:text-forest-700" href="{{ route('citizen.grocery.receipt', $redemption) }}">Lihat kuitansi</a>
                    @endif
                </div>
            @endif
        </div>
    </x-ui.panel>

    <details class="group rounded-xl border border-border bg-surface p-4 sm:p-5">
        <summary class="flex min-h-touch cursor-pointer list-none items-center justify-between gap-3 font-semibold text-deep-green">
            <span>Lihat riwayat status</span>
            <x-public.icon name="chevron-down" size="size-5" class="shrink-0 text-text-secondary transition-transform group-open:rotate-180 motion-reduce:transition-none" />
        </summary>
        <div class="mt-3 divide-y divide-border border-t border-border">
            @foreach ($redemption->statusHistory->sortBy('occurred_at') as $history)
                <p class="py-3 leading-relaxed">{{ $history->occurred_at->translatedFormat('d M Y H:i') }} · <span class="font-semibold text-deep-green">{{ \App\Support\StatusLabel::for($history->new_status) }}</span>@if ($history->reason) · {{ $history->reason }}@endif</p>
            @endforeach
        </div>
    </details>
</section>
