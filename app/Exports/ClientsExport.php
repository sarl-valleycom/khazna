<?php

namespace App\Exports;

use App\Data\ClientFiltersData;
use App\Models\Client;
use App\Models\User;
use App\Queries\ClientIndexQuery;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithMapping;

/** The clients list as shown, with its filters. */
class ClientsExport extends SpreadsheetExport implements FromQuery, WithColumnFormatting, WithMapping
{
    public function __construct(private readonly ClientFiltersData $filters, private readonly ClientIndexQuery $clients, private readonly ?User $viewer = null) {}

    /** @return Builder<Client> */
    public function query(): Builder
    {
        return $this->clients->query($this->filters, $this->viewer);
    }

    public function title(): string
    {
        return 'Clients';
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['ID', 'Name', 'Contact', 'Phone', 'Email', 'Address', 'Notes', 'Code', 'Legal name', 'Status', 'Wilaya'];
    }

    /**
     * @param  Client  $row
     * @return list<mixed>
     */
    public function map($row): array
    {
        return [
            $row->id,
            $row->name,
            $row->contact,
            $row->phone,
            $row->email,
            $row->address,
            $row->notes,
            $row->code,
            $row->legal_name,
            $row->lifecycle->label(),
            $row->wilaya,
        ];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return ['D' => '@'];
    }
}
