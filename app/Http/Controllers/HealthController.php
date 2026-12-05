<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * OPS: /up answers 200 only when the database answers; /version returns the build SHA only.
 */
class HealthController extends Controller
{
    public function up(): Response
    {
        try {
            DB::select('select 1');
        } catch (Throwable) {
            return response('Database tidak tersedia', 503, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return response('OK', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function version(): JsonResponse
    {
        return response()->json(['version' => (string) config('app.version')]);
    }
}
