<x-slot:title>Detail penjemputan</x-slot:title>
<x-slot:context>Layanan warga</x-slot:context>

@php
    $pickupStages = [
        ['title' => 'Diajukan', 'description' => 'Permintaan tercatat dan menunggu Petugas mengambil tugas.', 'icon' => 'file-check', 'statuses' => ['menunggu_petugas']],
        ['title' => 'Dijadwalkan', 'description' => 'Tanggal layanan sudah ditetapkan.', 'icon' => 'calendar-days', 'statuses' => ['dijadwalkan']],
        ['title' => 'Menuju lokasi', 'description' => 'Petugas sedang menuju alamat penjemputan.', 'icon' => 'truck', 'statuses' => ['menuju_lokasi']],
        ['title' => 'Dijemput', 'description' => 'Sampah sedang diperiksa dan ditimbang di lokasi.', 'icon' => 'map-pin', 'statuses' => ['dijemput']],
        ['title' => 'Selesai', 'description' => 'Penjemputan selesai dan setoran aktual dicatat.', 'icon' => 'circle-check', 'statuses' => ['selesai']],
    ];
    $pickupStatus = $pickup->status->value;
    $pickupTerminalStep = in_array($pickupStatus, ['ditolak', 'dibatalkan'], true)
        ? [
            'status' => $pickupStatus,
            'title' => $pickupStatus === 'ditolak' ? 'Permintaan ditolak' : 'Permintaan dibatalkan',
            'description' => 'Tahap penjemputan berikutnya tidak dilanjutkan.',
        ]
        : null;
@endphp

<section aria-labelledby="pickup-detail-title" class="grid gap-6">
    <x-ui.service-progress :status="$pickup->status"  />
    {{-- Page header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <p class="text-label font-semibold text-forest-600">Penjemputan {{ $pickup->request_number }}</p>
            <h1 id="pickup-detail-title" class="mt-2 text-h1 font-bold text-deep-green">Status Penjemputan</h1>
        </div>
        <x-ui.mascot variant="7" bubble="Jadwal terpantau!" bubblePosition="top" class="h-24 w-auto shrink-0" />
    </div>

    @if (session('success'))
        <x-ui.success-state title="Berhasil" :description="session('success')" />
    @endif

    <x-ui.panel title="Ringkasan pengajuan" :description="$pickup->address">
        <dl class="grid gap-3.5 text-body md:grid-cols-2">
            <div class="rounded-lg bg-warm-canvas px-4 py-3.5">
                <dt class="text-caption font-medium text-text-secondary">Status</dt>
                <dd class="mt-1.5 font-semibold text-deep-green">{{ ucwords(str_replace('_', ' ', $pickup->status->value)) }}</dd>
            </div>
            <div class="rounded-lg bg-warm-canvas px-4 py-3.5">
                <dt class="text-caption font-medium text-text-secondary">Tanggal pilihan</dt>
                <dd class="mt-1.5 font-semibold text-deep-green">{{ $pickup->selected_date->translatedFormat('d F Y') }}</dd>
            </div>
            <div class="rounded-lg bg-warm-canvas px-4 py-3.5">
                <dt class="text-caption font-medium text-text-secondary">Tanggal jadwal</dt>
                <dd class="mt-1.5 font-semibold text-deep-green">{{ $pickup->scheduled_date?->translatedFormat('d F Y') ?? 'Menunggu Petugas' }}</dd>
            </div>
            <div class="rounded-lg bg-warm-canvas px-4 py-3.5">
                <dt class="text-caption font-medium text-text-secondary">Perkiraan berat</dt>
                <dd class="mt-1.5 font-semibold text-deep-green">
                    {{ \App\Support\WeightFormatter::format($pickup->estimated_weight_kg) }} kg
                </dd>
            </div>
            <div class="rounded-lg bg-warm-canvas px-4 py-3.5">
                <dt class="text-caption font-medium text-text-secondary">Asal kanal pengajuan</dt>
                <dd class="mt-1.5 font-semibold text-deep-green">{{ \App\Support\SourceChannel::label($pickup->source_channel) }}</dd>
            </div>
        </dl>
    </x-ui.panel>

    <x-ui.panel title="Sampah yang diajukan">
        <div class="grid gap-3.5 md:grid-cols-2">
            @foreach ($pickup->items as $item)
                <div class="rounded-lg bg-warm-canvas px-4 py-3.5">
                    <p class="font-semibold text-deep-green">{{ $item->wasteType?->name ?? 'Jenis sampah' }}</p>
                    <p class="mt-1.5 text-body-sm text-text-secondary">
                        @if ($item->estimated_weight_kg !== null)
                            {{ \App\Support\WeightFormatter::format($item->estimated_weight_kg) }} kg
                        @elseif ($item->estimated_quantity > 0)
                            {{ $item->estimated_quantity }} kantong/karung
                        @else
                            Perkiraan belum diisi
                        @endif
                    </p>
                </div>
            @endforeach
        </div>
        @if ($pickup->notes)
            <p class="mt-5 rounded-lg bg-warm-canvas px-4 py-3 text-body leading-relaxed text-text-secondary"><span class="font-semibold text-deep-green">Catatan:</span> {{ $pickup->notes }}</p>
        @endif
        @if ($pickup->media->isNotEmpty())
            <div class="mt-5 grid grid-cols-2 gap-3.5 sm:grid-cols-3">
                @foreach ($pickup->media as $media)
                    <a href="{{ route('pickup.media', $media) }}" class="overflow-hidden rounded-lg border border-border focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-forest-600">
                        <img src="{{ route('pickup.media', $media) }}" alt="Foto pengajuan penjemputan {{ $pickup->request_number }}" class="aspect-square w-full object-cover" />
                    </a>
                @endforeach
            </div>
        @endif
    </x-ui.panel>

    <details class="group rounded-lg border border-border bg-surface p-4 shadow-xs md:p-6">
        <summary class="flex min-h-touch cursor-pointer list-none items-center justify-between gap-3 text-label font-semibold text-deep-green">
            <span>Lihat rincian tahapan</span>
            <x-public.icon name="chevron-down" size="size-5" class="shrink-0 text-text-secondary transition-transform group-open:rotate-180 motion-reduce:transition-none" />
        </summary>
        <div class="mt-4 border-t border-border pt-5">
            <div class="mb-5">
                <h2 class="text-title text-deep-green">Tahapan penjemputan</h2>
                <p class="mt-1 text-body-sm text-text-secondary">Saldo bertambah setelah setoran dicatat.</p>
            </div>
            <x-ui.status-stepper
                :steps="$pickupStages"
                :current-status="$pickupStatus"
                :history="$pickup->statusHistory"
                :terminal-step="$pickupTerminalStep"
                :completed-statuses="['selesai']"
                label="Tahapan penjemputan"
            />
        </div>
    </details>

    @if (in_array($pickup->status->value, ['menunggu_petugas'], true))
        <div class="flex justify-end">
            <button type="button" x-on:click="$dispatch('open-dialog', { id: 'cancel-pickup-dialog', invoker: $el })"
                class="inline-flex min-h-touch items-center justify-center rounded-xl border-2 border-terracotta px-5 text-label font-bold text-terracotta transition hover:bg-danger-bg">
                Batalkan Pengajuan
            </button>
        </div>
        <x-ui.dialog id="cancel-pickup-dialog" name="cancel-pickup" title="Batalkan pengajuan penjemputan" description="Jadwal dan proses penjemputan untuk pengajuan ini akan dihentikan." state="error">
            <p>Pengajuan {{ $pickup->request_number }} tidak akan diproses lebih lanjut.</p>
            <x-slot:actions>
                <x-ui.button type="button" variant="secondary" x-on:click="closeModal()">Kembali</x-ui.button>
                <x-ui.button type="button" variant="danger" wire:click="cancel" wire:loading.attr="disabled" wire:target="cancel">Batalkan pengajuan</x-ui.button>
            </x-slot:actions>
        </x-ui.dialog>
    @endif
</section>
