<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function index(Request $request): View|Response
    {
        $filters = $request->only('from', 'to', 'user_id', 'missing', 'status', 'page');

        if (in_array($request->query('export'), ['csv', 'xlsx', 'pdf'], true)) {
            return $this->passThrough($this->api->raw('reports/attendance', $filters + ['export' => $request->query('export')]));
        }

        return view('reports.index', [
            'result' => $this->api->get('reports/attendance', $filters),
            'lookups' => $this->api->get('lookups'),
            'filters' => $filters,
        ]);
    }

    public function show(int $id): View
    {
        return view('reports.show', ['r' => $this->api->get("reports/attendance/{$id}")]);
    }

    public function monthly(Request $request): View|Response
    {
        $filters = $request->only('month', 'department');

        if (in_array($request->query('export'), ['csv', 'xlsx', 'pdf'], true)) {
            return $this->passThrough($this->api->raw('reports/monthly', $filters + ['export' => $request->query('export')]));
        }

        return view('reports.monthly', [
            'result' => $this->api->get('reports/monthly', $filters),
            'lookups' => $this->api->get('lookups'),
            'filters' => $filters,
        ]);
    }
}
