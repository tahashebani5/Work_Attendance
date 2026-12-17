<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $data = $this->api->get('overview', ['area' => $request->query('area')]);

        return view('dashboard.index', ['o' => $data, 'filter' => $request->query('filter', 'all')]);
    }
}
