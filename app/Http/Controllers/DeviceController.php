<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

/** S-75 Perangkat ini: scanner test and settings of this browser; nothing is stored on the server (IS-02, IS-23). */
class DeviceController extends Controller
{
    public function __invoke(): Response
    {
        return Inertia::render('device');
    }
}
