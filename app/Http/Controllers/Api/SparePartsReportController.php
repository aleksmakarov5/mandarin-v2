<?php

namespace App\Http\Controllers\Api;

use App\Exports\SparePartsReportExport;
use App\Http\Controllers\Controller;
use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;

class SparePartsReportController extends Controller
{
    public function download(
        Request $request,
        int $applicationId
    ) {
        $application = Application::findOrFail($applicationId);

        Gate::authorize('view', $application);
        Gate::authorize('viewDocuments', $application);

        return Excel::download(
            new SparePartsReportExport($applicationId),
            'Запчасти-доплата-' . $applicationId . '.xlsx'
        );
    }
}