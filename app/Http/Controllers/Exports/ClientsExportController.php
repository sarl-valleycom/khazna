<?php

namespace App\Http\Controllers\Exports;

use App\Data\ClientFiltersData;
use App\Exports\ClientsExport;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Queries\ClientIndexQuery;
use App\Support\AlgerianDate;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The clients list as an Excel file, with the screen's filters. Same permission as the list. */
class ClientsExportController extends Controller
{
    public function __invoke(Request $request, ClientIndexQuery $query): BinaryFileResponse
    {
        $this->authorize('viewAny', Client::class);

        return Excel::download(
            new ClientsExport(ClientFiltersData::fromRequest($request), $query, $this->actor($request)),
            'khazna-clients-'.AlgerianDate::todayString().'.xlsx',
        );
    }
}
