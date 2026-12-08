<section aria-label="Rincian penjemputan" class="space-y-5 text-sm text-text-primary">
    <div class="rounded-lg border border-border bg-warm-canvas p-4">
        <p class="text-xs font-semibold text-forest-700">Nomor pengajuan</p>
        <h3 class="mt-1 text-base font-bold text-deep-green">{{ $pickup->request_number }} · {{ \App\Support\StatusLabel::for($pickup->status) }}</h3>
    </div>

    <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs font-medium text-text-secondary">Warga</dt>
            <dd class="mt-1 font-semibold text-deep-green">{{ $pickup->customer?->name ?? 'Warga' }}@if ($pickup->customer?->customerProfile?->customer_number) · {{ $pickup->customer->customerProfile->customer_number }}@endif</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Area layanan</dt>
            <dd class="mt-1 font-semibold text-deep-green">{{ $pickup->serviceArea?->name ?? 'Tidak tersedia' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Tanggal pilihan warga</dt>
            <dd class="mt-1 font-medium text-text-primary">{{ $pickup->selected_date?->translatedFormat('d M Y') ?? 'Belum diatur' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Tanggal jadwal tugas</dt>
            <dd class="mt-1 font-medium text-text-primary">{{ $pickup->scheduled_date?->translatedFormat('d M Y') ?? 'Menunggu petugas' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Pengambil tugas</dt>
            <dd class="mt-1 font-medium text-text-primary">{{ $pickup->assignedStaff?->name ?? 'Belum diambil' }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Perkiraan berat total</dt>
            <dd class="mt-1 amount-tabular font-semibold text-deep-green">{{ \App\Support\WeightFormatter::format($pickup->estimated_weight_kg) }} kg</dd>
        </div>
        <div class="sm:col-span-2">
            <dt class="text-xs font-medium text-text-secondary">Alamat penjemputan</dt>
            <dd class="mt-1 leading-6 text-text-primary">{{ $pickup->address }}</dd>
        </div>
        @if ($pickup->deposit)
            <div class="sm:col-span-2">
                <dt class="text-xs font-medium text-text-secondary">Setoran hasil timbang</dt>
                <dd class="mt-1 amount-tabular font-semibold text-forest-700">{{ $pickup->deposit->deposit_number }} · Rp {{ number_format($pickup->deposit->effectiveTotalValue(), 0, ',', '.') }}</dd>
            </div>
        @endif
    </dl>

    @if ($pickup->items->isNotEmpty())
        <div class="rounded-lg border border-border p-4">
            <h4 class="text-xs font-semibold text-text-secondary">Jenis sampah yang diajukan</h4>
            <ul class="mt-3 divide-y divide-border">
                @foreach ($pickup->items as $item)
                    <li class="flex items-center justify-between gap-3 py-2.5 first:pt-0 last:pb-0">
                        <span class="font-semibold text-deep-green">{{ $item->wasteType?->name ?? 'Jenis sampah' }}</span>
                        <span class="text-text-secondary">
                            @if ($item->estimated_weight_kg !== null)
                                {{ \App\Support\WeightFormatter::format($item->estimated_weight_kg) }} kg
                            @elseif ($item->estimated_quantity > 0)
                                {{ $item->estimated_quantity }} kantong/karung
                            @else
                                Perkiraan belum diisi
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($pickup->notes)
        <div class="rounded-lg border border-border bg-warm-canvas p-4">
            <p class="text-xs font-semibold text-text-secondary">Catatan warga</p>
            <p class="mt-1.5 leading-6 text-text-primary">{{ $pickup->notes }}</p>
        </div>
    @endif

    @if ($pickup->exception_reason)
        <div class="rounded-lg border border-terracotta/40 bg-danger-bg p-4">
            <p class="text-xs font-semibold text-terracotta">Kendala / pengecualian</p>
            <p class="mt-1.5 leading-6 text-text-primary">{{ $pickup->exception_reason }}</p>
        </div>
    @endif

    @if ($pickup->statusHistory->isNotEmpty())
        <details class="rounded-lg border border-border p-4">
            <summary class="flex min-h-10 cursor-pointer items-center font-semibold text-deep-green">Riwayat status penjemputan</summary>
            <div class="mt-3 divide-y divide-border border-t border-border">
                @foreach ($pickup->statusHistory->sortBy('occurred_at') as $history)
                    <div class="py-3 leading-6">
                        <p class="font-semibold text-deep-green">{{ \App\Support\StatusLabel::for($history->new_status) }}</p>
                        <p class="mt-0.5 text-xs text-text-secondary">{{ $history->occurred_at?->translatedFormat('d M Y H:i') }}@if ($history->actor?->name) · {{ $history->actor->name }}@endif</p>
                        @if ($history->reason)
                            <p class="mt-1 text-text-primary">{{ $history->reason }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
        </details>
    @endif
</section>
