<x-slot:title>Pencairan tunai</x-slot:title>
<section class="grid gap-6" aria-labelledby="withdrawal-status-title">
    <x-ui.page-heading id="withdrawal-status-title" title="Status pencairan tunai" mascot="5" />
    @if (session('success'))<p role="status" class="rounded-xl border border-forest-600/25 bg-success-bg p-4 leading-relaxed">{{ session('success') }}</p>@endif
    @if ($errors->any())<div role="alert" class="space-y-1.5 rounded-xl border border-terracotta bg-danger-bg p-4">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @php($locked = $withdrawal->exception_reported_at && ! $withdrawal->exception_resolved_at)
    <x-ui.panel title="Pengajuan Anda">
        <div class="space-y-5">
            <div class="space-y-1.5">
                <p class="text-body-sm font-bold text-forest-700">{{ $withdrawal->request_number }}</p>
                <p class="text-h2 amount-tabular font-bold text-deep-green">Rp {{ number_format($withdrawal->amount, 0, ',', '.') }}</p>
            </div>

            <dl class="grid gap-4 rounded-lg bg-warm-canvas p-4 sm:grid-cols-2">
                <div>
                    <dt class="text-caption font-medium text-text-secondary">Status pengajuan</dt>
                    <dd class="mt-1.5 font-semibold text-deep-green">{{ $locked && $withdrawal->exception_kind === 'cancellation_request' ? 'Permintaan batal sedang dikonfirmasi' : \App\Support\StatusLabel::for($withdrawal->status) }}</dd>
                </div>
                <div>
                    <dt class="text-caption font-medium text-text-secondary">Lokasi &amp; jadwal pengambilan</dt>
                    <dd class="mt-1.5 font-semibold text-deep-green">{{ $withdrawal->pickup_location }} · {{ $withdrawal->pickup_date?->translatedFormat('d M Y') }}</dd>
                </div>
                <div>
                    <dt class="text-caption font-medium text-text-secondary">Asal kanal pengajuan</dt>
                    <dd class="mt-1.5 font-semibold text-deep-green">{{ \App\Support\SourceChannel::label($withdrawal->source_channel) }}</dd>
                </div>
            </dl>

            <div class="space-y-3 leading-relaxed text-text-primary">
                @if ($locked)
                    <p role="alert" class="rounded-lg border border-border bg-warning-bg p-3.5 font-medium text-deep-green">{{ $withdrawal->exception_kind === 'cancellation_request' ? 'Bendahara perlu memastikan uang belum diserahkan sebelum pembatalan dan pengembalian saldo.' : 'Admin sedang memastikan penyerahan uang. Jangan meminta penyerahan kedua.' }}</p>
                @elseif ($withdrawal->status->value === 'menunggu_bendahara')
                    <p>Menunggu Bendahara mengambil pembayaran saat uang tunai tersedia.</p>
                @elseif ($withdrawal->status->value === 'diproses_bendahara')
                    <p>Pembayaran ditangani {{ $withdrawal->payer?->name ?? 'Bendahara' }}. Pastikan nama penerima dan nominal sesuai saat mengambil uang.</p>
                @endif

                <p class="text-text-secondary">{{ $withdrawal->balanceHold?->status === 'aktif' ? 'Saldo disisihkan sampai uang tunai diserahkan.' : ($withdrawal->receipt_ledger_entry_id ? 'Pembayaran tunai sudah tercatat pada saldo.' : 'Tidak ada saldo yang disisihkan untuk pengajuan ini.') }}</p>

                @if ($withdrawal->cancellation_reason || $withdrawal->rejection_reason)
                    <p class="rounded-lg border border-border bg-warm-canvas p-3.5"><span class="font-semibold text-deep-green">Alasan:</span> {{ $withdrawal->cancellation_reason ?? $withdrawal->rejection_reason }}</p>
                @endif
            </div>

            @if ((! $withdrawal->status->isTerminal() && ! $locked) || $withdrawal->receipt_ledger_entry_id)
                <div class="flex flex-wrap items-center gap-3 border-t border-border pt-4">
                    @if (! $withdrawal->status->isTerminal() && ! $locked)
                        <x-ui.button variant="secondary" wire:click="cancel" wire:loading.attr="disabled">{{ $withdrawal->payer_id === null ? 'Batalkan pengajuan' : 'Minta pembatalan' }}</x-ui.button>
                    @endif
                    @if ($withdrawal->receipt_ledger_entry_id)
                        <a class="inline-flex min-h-touch items-center px-2 font-bold text-forest-600 underline underline-offset-4 hover:text-forest-700" href="{{ route('citizen.withdrawal.receipt', $withdrawal) }}">Lihat kuitansi</a>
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
            @foreach ($withdrawal->statusHistory->sortBy('occurred_at') as $history)
                <p class="py-3 leading-relaxed">{{ $history->occurred_at->translatedFormat('d M Y H:i') }} · <span class="font-semibold text-deep-green">{{ \App\Support\StatusLabel::for($history->new_status) }}</span>@if ($history->reason) · {{ $history->reason }}@endif</p>
            @endforeach
        </div>
    </details>
</section>
