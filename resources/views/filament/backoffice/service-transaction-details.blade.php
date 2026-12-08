<section aria-label="Fakta transaksi sebelum keputusan" class="space-y-5 text-sm text-text-primary">
    <div class="rounded-lg border border-border bg-warm-canvas p-4">
        <p class="text-xs font-semibold text-forest-700">Nomor transaksi</p>
        <h3 class="mt-1 text-base font-bold text-deep-green">{{ $request->request_number }} · {{ \App\Support\StatusLabel::for($request->status) }}</h3>
    </div>

    <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs font-medium text-text-secondary">Warga</dt>
            <dd class="mt-1 font-semibold text-deep-green">{{ $request->customer?->name }}@if ($request->customer?->customerProfile?->customer_number) · {{ $request->customer->customerProfile->customer_number }}@endif</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Nilai</dt>
            <dd class="mt-1 amount-tabular font-bold text-forest-700">Rp {{ number_format($cash ? $request->amount : $request->value_snapshot, 0, ',', '.') }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Area saat pengajuan</dt>
            <dd class="mt-1 font-medium">{{ $request->serviceArea?->name ?? 'Tidak tersedia' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Pelaksana klaim</dt>
            <dd class="mt-1 font-medium">{{ ($cash ? $request->payer?->name : $request->claimant?->name) ?? 'Belum diambil' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Diambil pada</dt>
            <dd class="mt-1 font-medium">{{ $request->claimed_at?->translatedFormat('d M Y H:i') ?? 'Belum diklaim' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Dana disisihkan</dt>
            <dd class="mt-1 amount-tabular font-medium">{{ \App\Support\StatusLabel::for($request->balanceHold?->status) }} · Rp {{ number_format($request->balanceHold?->amount ?? 0, 0, ',', '.') }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">{{ $cash ? 'Uang dicatat diserahkan' : 'Paket dicatat diserahkan' }}</dt>
            <dd class="mt-1 font-medium">{{ ($cash ? $request->paid_at : $request->handed_over_at)?->translatedFormat('d M Y H:i') ?? 'Belum tercatat' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Mutasi keluar</dt>
            <dd class="mt-1 font-medium">{{ $request->receiptLedgerEntry?->entry_number ?? 'Belum ada' }}</dd>
        </div>
    </dl>

    <div class="space-y-3 rounded-lg border border-border p-4 leading-6">
        @if (! $cash)
            <p><strong class="text-deep-green">Paket saat pengajuan:</strong> {{ data_get($request->package_snapshot, 'name') }} · {{ data_get($request->package_snapshot, 'contents') }}</p>
        @else
            <p><strong class="text-deep-green">Lokasi/tanggal pengambilan:</strong> {{ $request->pickup_location }} · {{ $request->pickup_date?->translatedFormat('d M Y') }}</p>
        @endif
        @if ($request->exception_reason)
            <p><strong class="text-deep-green">Kendala:</strong> {{ $request->exception_reason }}</p>
        @endif
        @if ($request->exception_resolution)
            <p><strong class="text-deep-green">Hasil sebelumnya:</strong> {{ $request->exception_resolution }}</p>
        @endif
    </div>

    @if ($request->cancellation_requested_at)
        <p class="rounded-lg border border-border bg-warning-bg p-4 leading-6">
            <strong class="text-deep-green">Warga meminta batal:</strong> {{ $request->cancellation_requested_at->translatedFormat('d M Y H:i') }} · {{ $request->cancellation_request_reason }}. Jika dipastikan belum diserahkan, keputusan membatalkan dan melepas dana yang disisihkan, bukan kembali ke antrean.
        </p>
    @endif

    <details class="rounded-lg border border-border p-4">
        <summary class="flex min-h-11 cursor-pointer items-center font-semibold text-deep-green">Riwayat status</summary>
        <div class="mt-3 divide-y divide-border border-t border-border">
            @foreach ($request->statusHistory->sortBy('occurred_at') as $history)
                <p class="py-3 leading-6">{{ $history->occurred_at->translatedFormat('d M Y H:i') }} · {{ \App\Support\StatusLabel::for($history->new_status) }} · {{ $history->actor?->name }} · {{ $history->reason }}</p>
            @endforeach
        </div>
    </details>

    <p class="text-body-sm leading-6 text-text-secondary">Riwayat sistem bukan bukti independen bahwa uang/paket telah diserahkan. Pastikan fakta dengan warga dan pelaksana.</p>
</section>
