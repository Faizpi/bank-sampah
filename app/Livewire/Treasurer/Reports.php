<?php

declare(strict_types=1);

namespace App\Livewire\Treasurer;

use App\Authorization\PermissionChecker;
use App\Domain\CustomersRegions\Models\ServiceArea;
use App\Domain\Reports\Enums\ReportType;
use App\Domain\Reports\Policies\ReportTypeAccess;
use App\Domain\Reports\Services\ReportExportService;
use App\Domain\Reports\Services\ReportQueryService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.officer')]
final class Reports extends Component
{
    public string $start = '';

    public string $end = '';

    public string $reportType = 'withdrawals';

    #[Url(as: 'metode', history: true)]
    public string $method = 'tunai';

    #[Locked]
    public string $surface = ReportTypeAccess::TREASURER;

    public string $period = 'today';

    public string $month = '';

    public string $year = '';

    public string $status = '';

    public string $search = '';

    public string $serviceAreaId = '';

    /** @var array<string, string> */
    #[Locked]
    public array $reportTypes = [];

    /** @var list<array<string, string>> */
    #[Locked]
    public array $rows = [];

    /** @var list<array{key: string, label: string, format: string}> */
    #[Locked]
    public array $metricDefinitions = [];

    /** @var array<string, int|string> */
    #[Locked]
    public array $metrics = [];

    /** @var array<string, string> */
    #[Locked]
    public array $statusOptions = [];

    public function mount(PermissionChecker $permissions, ReportTypeAccess $reportTypes): void
    {
        /** @var User|null $actor */
        $actor = auth()->user();
        abort_unless($actor instanceof User && $permissions->allows($actor, 'report.view'), 403);
        $this->reportTypes = $reportTypes->optionsFor($this->surface);
        $this->reportType = $reportTypes->defaultFor($this->surface)->value;
        if ($this->method === 'digital' && isset($this->reportTypes[ReportType::DigitalPayouts->value])) {
            $this->reportType = ReportType::DigitalPayouts->value;
        } else {
            $this->method = 'tunai';
        }
        $today = today('Asia/Jakarta');
        $this->month = $today->format('m');
        $this->year = $today->format('Y');
        $this->start = $today->toDateString();
        $this->end = $today->toDateString();
        $this->refreshReport(app(ReportQueryService::class), $reportTypes);
    }

    public function refreshReport(ReportQueryService $reports, ReportTypeAccess $reportTypes): void
    {
        $this->resetValidation();
        $reportTypes->assertAllowed($this->surface, $this->reportType);
        $this->statusOptions = $reports->statusOptions($this->reportType);
        $this->validatePeriod();
        /** @var User $actor */
        $actor = auth()->user();
        [$start, $end] = $this->periodRange();
        $filters = ['start' => $start, 'end' => $end];
        if ($this->status !== '') {
            $filters['status'] = $this->status;
        }
        if ($this->search !== '') {
            $filters['search'] = $this->search;
        }
        if ($this->serviceAreaId !== '') {
            $filters['service_area_id'] = (int) $this->serviceAreaId;
        }
        $this->metricDefinitions = $reports->summaryContract($this->reportType);
        $this->metrics = $reports->aggregate($actor, $filters, $this->reportType);
        $this->rows = $reports->displayRows($actor, $this->reportType, $filters);
    }

    public function setPeriod(string $preset, ReportQueryService $reports, ReportTypeAccess $reportTypes): void
    {
        if (in_array($preset, ['today', 'week', 'month', 'custom'], true)) {
            $this->period = $preset;
        }
        if ($this->period === 'custom') {
            $today = today('Asia/Jakarta')->toDateString();
            if (! $this->isValidDateString($this->start)) {
                $this->start = $today;
            }
            if (! $this->isValidDateString($this->end) || $this->end < $this->start) {
                $this->end = $this->start;
            }
        }
        [$start, $end] = $this->periodRange();
        $this->start = $start;
        $this->end = CarbonImmutable::parse($end, 'Asia/Jakarta')->subDay()->toDateString();
        $this->refreshReport($reports, $reportTypes);
    }

    public function export(ReportExportService $exports, ReportTypeAccess $reportTypes): void
    {
        $this->resetValidation();
        $reportTypes->assertAllowed($this->surface, $this->reportType);
        $this->validatePeriod();
        /** @var User $actor */
        $actor = auth()->user();
        [$start, $end] = $this->periodRange();
        $filters = ['start' => $start, 'end' => $end];
        if ($this->status !== '') {
            $filters['status'] = $this->status;
        }
        if ($this->search !== '') {
            $filters['search'] = $this->search;
        }
        if ($this->serviceAreaId !== '') {
            $filters['service_area_id'] = (int) $this->serviceAreaId;
        }
        $export = $exports->export($actor, $this->reportType, $filters, 'xlsx');
        if ($export->isAvailable()) {
            $this->redirectRoute('reports.export.download', ['export' => $export]);

            return;
        }
        throw ValidationException::withMessages(['export' => 'Ekspor belum tersedia. Silakan coba lagi.']);
    }

    public function render(): View
    {
        return view('livewire.treasurer.reports', [
            'activePeriodLabel' => $this->formatDateLabel($this->start).' – '.$this->formatDateLabel($this->end),
            'digitalAvailable' => isset($this->reportTypes[ReportType::DigitalPayouts->value]),
            'isDigital' => $this->reportType === ReportType::DigitalPayouts->value,
            'serviceAreas' => ServiceArea::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'years' => array_combine(
                range((int) today('Asia/Jakarta')->year - 2, (int) today('Asia/Jakarta')->year + 1),
                range((int) today('Asia/Jakarta')->year - 2, (int) today('Asia/Jakarta')->year + 1),
            ),
            'months' => [
                '01' => 'Januari', '02' => 'Februari', '03' => 'Maret', '04' => 'April',
                '05' => 'Mei', '06' => 'Juni', '07' => 'Juli', '08' => 'Agustus',
                '09' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
            ],
        ]);
    }

    public function updatedReportType(): void
    {
        $this->method = $this->reportType === ReportType::DigitalPayouts->value ? 'digital' : 'tunai';
        $this->status = '';
        $this->refreshReport(app(ReportQueryService::class), app(ReportTypeAccess::class));
    }

    public function selectMethod(string $method): void
    {
        abort_unless(in_array($method, ['tunai', 'digital'], true), 422);
        $type = $method === 'digital' ? ReportType::DigitalPayouts : ReportType::Withdrawals;
        abort_unless(isset($this->reportTypes[$type->value]), 422);
        $this->method = $method;
        $this->reportType = $type->value;
        $this->status = '';
        $this->search = '';
        $this->refreshReport(app(ReportQueryService::class), app(ReportTypeAccess::class));
    }

    public function updatedMethod(): void
    {
        $this->selectMethod($this->method);
    }

    private function validatePeriod(): void
    {
        $this->validate([
            'period' => ['required', 'in:today,week,month,custom'],
            'month' => ['required_if:period,month', 'regex:/^(?:0?[1-9]|1[0-2])$/D'],
            'year' => ['required_if:period,month', 'integer', 'between:2000,2100'],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'search' => ['nullable', 'string', 'max:100'],
            'serviceAreaId' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['period' => 'periode', 'month' => 'bulan', 'year' => 'tahun', 'start' => 'tanggal mulai',
            'end' => 'tanggal akhir', 'search' => 'nomor transaksi', 'serviceAreaId' => 'area layanan'];
    }

    /** @return array{0: string, 1: string} */
    private function periodRange(?CarbonInterface $today = null): array
    {
        $today = CarbonImmutable::instance($today ?? today('Asia/Jakarta'))->setTimezone('Asia/Jakarta');

        return match ($this->period) {
            'today' => [$today->toDateString(), $today->addDay()->toDateString()],
            'week' => [$today->startOfWeek()->toDateString(), $today->addDay()->toDateString()],
            'month' => $this->monthRange(),
            default => [$this->start, CarbonImmutable::parse($this->end, 'Asia/Jakarta')->addDay()->toDateString()],
        };
    }

    /** @return array{0: string, 1: string} */
    private function monthRange(): array
    {
        $month = max(1, min(12, (int) $this->month));
        $year = max(2000, min(2100, (int) $this->year));
        $start = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Asia/Jakarta');

        return [$start->toDateString(), $start->addMonth()->toDateString()];
    }

    private function formatDateLabel(string $value): string
    {
        if (! $this->isValidDateString($value)) {
            return $value;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Jakarta');

        return $parsed instanceof CarbonImmutable ? $parsed->translatedFormat('d F Y') : $value;
    }

    private function isValidDateString(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'Asia/Jakarta');

        return $parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $value;
    }
}
