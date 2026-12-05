<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\TitleReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TitleReportController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'type' => ['sometimes', Rule::in(['problem', 'request'])],
            'status' => ['sometimes', Rule::in(['open', 'resolved', 'rejected'])],
        ]);

        $reports = TitleReport::query()
            ->with(['title:id,name,poster_path', 'profile:id,name'])
            ->when(isset($data['type']), fn ($query) => $query->where('type', $data['type']))
            ->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->latest()
            ->get();

        return response()->json($reports);
    }

    public function update(Request $request, TitleReport $titleReport)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'resolved', 'rejected'])],
        ]);

        $titleReport->update($data);

        return response()->json($titleReport);
    }
}
