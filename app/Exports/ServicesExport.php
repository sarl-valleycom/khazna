<?php

namespace App\Exports;

use App\Data\ServiceFiltersData;
use App\Models\Service;
use App\Models\User;
use App\Queries\ServiceIndexQuery;
use App\Support\PaidThrough;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithMapping;

/** The services list as shown, with its filters. No amounts: everyone who sees services may export it. */
class ServicesExport extends SpreadsheetExport implements FromQuery, WithColumnFormatting, WithMapping
{
    /** @var array<int, CarbonImmutable> Paid-through dates of the chunk being written. */
    private array $paidThrough = [];

    public function __construct(private readonly User $user, private readonly ServiceFiltersData $filters, private readonly ServiceIndexQuery $services) {}

    /**
     * Called by Laravel Excel before each chunk is mapped: one lookup per chunk, not two
     * queries per row.
     *
     * @param  iterable<int, Service>  $rows
     * @return iterable<int, Service>
     */
    public function prepareRows(iterable $rows): iterable
    {
        $rows = collect($rows);
        $this->paidThrough = PaidThrough::forServices($rows->map(fn (Service $row): int => $row->id)->values()->all());

        return $rows;
    }

    /** @return Builder<Service> */
    public function query(): Builder
    {
        return $this->services->query($this->user, $this->filters)->with(['client:id,name,code', 'assignee:id,name', 'supplier:id,name', 'serviceType:id,name']);
    }

    public function title(): string
    {
        return 'Services';
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Reference', 'Name', 'Client', 'Client code', 'Kind', 'Product', 'Status', 'Domain', 'Identifier', 'Managed by', 'Supplier', 'Assigned to', 'Live since', 'Ended on', 'End reason', 'Paid through', 'Warranty until', 'Legacy'];
    }

    /**
     * @param  Service  $row
     * @return list<mixed>
     */
    public function map($row): array
    {
        return [
            $row->reference,
            $row->name,
            $row->client->name ?? '',
            $row->client->code ?? '',
            $row->kind->label(),
            $row->serviceType->name ?? '',
            $row->status->label(),
            $row->hostname,
            $row->identifier,
            $row->managed_by->label(),
            $row->supplier->name ?? '',
            $row->assignee->name ?? '',
            self::date($row->activated_on?->toDateString()),
            self::date($row->ended_on?->toDateString()),
            $row->end_reason?->label(),
            self::date(($this->paidThrough[$row->id] ?? null)?->toDateString()),
            self::date($row->warranty_until?->toDateString()),
            $row->is_legacy ? 'Yes' : 'No',
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [
            'M' => self::DATE_FORMAT,
            'N' => self::DATE_FORMAT,
            'P' => self::DATE_FORMAT,
            'Q' => self::DATE_FORMAT,
        ];
    }
}
