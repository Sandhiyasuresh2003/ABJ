<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\View\View;

class PublicServiceController extends Controller
{
    public function show(Service $service): View
    {
        return view('agropro.service-detail', compact('service'));
    }
}
