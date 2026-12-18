<div class="space-y-5 text-sm text-text-primary">
    <p class="rounded-lg border border-border bg-warning-bg px-4 py-3 font-medium text-deep-green">Simulasi Xendit (tanpa pengiriman uang riil).</p>

    <div class="flex flex-wrap items-center gap-3 rounded-lg border border-border bg-warm-canvas p-4">
        <img src="{{ asset($channel['logo']) }}" alt="Logo {{ $channel['name'] }}" class="h-8 w-24 object-contain">
        <strong class="text-base font-bold text-deep-green">{{ $channel['name'] }} (simulasi)</strong>
    </div>

    <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
        <div>
            <dt class="text-xs font-medium text-text-secondary">Nomor pengajuan</dt>
            <dd class="mt-1 break-all font-semibold text-deep-green">{{ $payout->request_number }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Warga</dt>
            <dd class="mt-1 font-semibold text-deep-green">{{ $payout->customer?->name }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Nominal</dt>
            <dd class="mt-1 amount-tabular text-base font-bold text-forest-700">Rp {{ number_format($payout->amount, 0, ',', '.') }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Status</dt>
            <dd class="mt-1 font-semibold text-deep-green">{{ $payout->label() }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Nomor tujuan</dt>
            <dd class="mt-1 amount-tabular font-medium">{{ $payout->maskedNumber() }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Nama pemilik tujuan uji</dt>
            <dd class="mt-1 font-medium">{{ $payout->recipient['name'] }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Pelaksana</dt>
            <dd class="mt-1 font-medium">Sistem otomatis</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Asal kanal</dt>
            <dd class="mt-1 font-semibold text-deep-green">{{ \App\Support\SourceChannel::label($payout->source_channel) }}</dd>
        </div>
        <div>
            <dt class="text-xs font-medium text-text-secondary">Diajukan</dt>
            <dd class="mt-1 font-medium">{{ $payout->created_at?->translatedFormat('d M Y H:i') }}</dd>
        </div>
        @if ($payout->settled_at)
            <div>
                <dt class="text-xs font-medium text-text-secondary">Diselesaikan</dt>
                <dd class="mt-1 font-medium">{{ $payout->settled_at->translatedFormat('d M Y H:i') }}</dd>
            </div>
        @endif
        @if ($payout->provider_id)
            <div>
                <dt class="text-xs font-medium text-text-secondary">ID Xendit</dt>
                <dd class="mt-1 break-all font-medium">{{ $payout->provider_id }}</dd>
            </div>
        @endif
    </dl>

    @if ($payout->failureNotice())
        <p class="rounded-lg border border-terracotta/40 bg-danger-bg p-4 leading-6 text-text-primary">{{ $payout->failureNotice() }}</p>
    @endif
</div>
