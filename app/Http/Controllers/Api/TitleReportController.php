<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FilterProvider;
use App\Models\TitleReport;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TitleReportController extends Controller
{
    /**
     * One endpoint for both kinds of submission - 'problem' requires an
     * existing title_id, 'request' requires a free-text requested_title
     * instead (the whole reason it's a request is that title doesn't
     * exist in our catalog yet). platform is never trusted from the
     * client - always derived from the submitted url, if any.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['problem', 'request'])],
            'title_id' => ['required_if:type,problem', 'prohibited_if:type,request', 'integer', 'exists:titles,id'],
            'requested_title' => ['required_if:type,request', 'prohibited_if:type,problem', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:2048'],
            'description' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['platform'] = isset($data['url']) ? FilterProvider::matchUrl($data['url']) : null;

        $report = $this->activeProfile($request)->titleReports()->create($data);

        return response()->json($report, 201);
    }
}
