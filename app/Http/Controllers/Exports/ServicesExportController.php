<?php

namespace App\Http\Controllers\Exports;

use App\Data\ServiceFiltersData;
use App\Exports\ServicesExport;
use App\Http\Controllers\Controller;
use App\Models\Service;
use App\Queries\ServiceIndexQuery;
use App\Support\AlgerianDate;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The services list as an Excel file, with the screen's filters (SVC-07). */
class ServicesExportController extends Controller
{
    public function __invoke(Request $request, ServiceIndexQuery $query): BinaryFileResponse
    {
        $this->authorize('viewAny', Service::class);

        return Excel::download(
            new ServicesExport($this->actor($request), ServiceFiltersData::fromRequest($request), $query),
            'khazna-services-'.AlgerianDate::todayString().'.xlsx',
        );
    }
}
