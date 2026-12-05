<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * S-10 Beranda (A-DASH-01). The role compositions arrive in S13; S1 renders the shell with an empty start.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('dashboard');
    }
}
