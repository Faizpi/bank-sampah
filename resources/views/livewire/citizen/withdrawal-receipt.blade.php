<x-slot:title>Bukti pencairan</x-slot:title>
<x-slot:context>Riwayat warga</x-slot:context>

<section aria-labelledby="withdrawal-receipt-title" class="grid gap-6" data-print-area>
    <div>
        <p class="text-label text-forest-600">Bukti {{ $withdrawal->request_number }}</p>
        <h1 id="withdrawal-receipt-title" class="mt-2 text-h1 text-deep-green">Pencairan berhasil</h1>

    </div>

    <x-ui.success-state
        title="Pencairan berhasil"
        :reference="$withdrawal->request_number"
        :value="'Rp '.number_format($withdrawal->amount, 0, ',', '.')"
        :time="$withdrawal->paid_at?->translatedFormat('d F Y, H:i')"
        :status="$withdrawal->status->value"
    />

    <x-ui.panel title="Ringkasan pembayaran">
        <div class="space-y-4">
            <div class="space-y-2 border-b border-border pb-4">
                <p class="font-bold text-deep-green">Warga: {{ $withdrawal->customer?->name ?? 'Warga' }} · {{ $withdrawal->customer?->customerProfile?->customer_number }}</p>
                <p class="text-body-sm leading-relaxed text-text-secondary">Waktu serah fisik: {{ $withdrawal->physical_handed_over_at?->translatedFormat('d F Y H:i') ?? 'Tidak diketahui; waktu di bawah adalah waktu pencatatan sistem.' }}</p>
            </div>
            <dl class="grid gap-4 text-body md:grid-cols-2">
                <div class="rounded-lg bg-warm-canvas px-4 py-3"><dt class="text-body-sm text-text-secondary">Nomor</dt><dd class="mt-1.5 font-semibold text-deep-green">{{ $withdrawal->request_number }}</dd></div>
                <div class="rounded-lg bg-warm-canvas px-4 py-3"><dt class="text-body-sm text-text-secondary">Nominal</dt><dd class="mt-1.5 font-semibold tabular-nums text-deep-green">Rp{{ number_format($withdrawal->amount, 0, ',', '.') }}</dd></div>
                <div class="rounded-lg bg-warm-canvas px-4 py-3"><dt class="text-body-sm text-text-secondary">Tercatat</dt><dd class="mt-1.5 font-semibold text-deep-green">{{ $withdrawal->paid_at?->format('d M Y H:i') }}</dd></div>
                <div class="rounded-lg bg-warm-canvas px-4 py-3"><dt class="text-body-sm text-text-secondary">Petugas pembayaran</dt><dd class="mt-1.5 font-semibold text-deep-green">{{ $withdrawal->payer?->name }}</dd></div>
            </dl>
        </div>
    </x-ui.panel>

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between" data-print-hide>
        <button type="button" data-print-button class="inline-flex min-h-touch items-center justify-center gap-2 rounded-md bg-forest-600 px-5 text-label font-bold text-white transition hover:bg-forest-700">
            <svg viewBox="0 0 24 24" class="size-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9V3h12v6M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 14h12v7H6z"/></svg>
            Cetak bukti
        </button>
    </div>
</section>
