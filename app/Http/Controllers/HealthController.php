<?php

namespace App\Http\Controllers;

use App\Ops\SchemaState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * OPS: `/up` answers 200 only when the database answers and no migration of this image is pending; with a pending
 * migration it answers 503 `SCHEMA_BEHIND`, so an image deployed before its approved migration never becomes healthy
 * and the old container keeps serving (docs/10 §3, T-DP-03). `/version` returns the build SHA only. Neither answer
 * carries any internal detail.
 */
class HealthController extends Controller
{
    public function up(): Response|JsonResponse
    {
        try {
            DB::select('select 1');
            $pending = SchemaState::pending();
        } catch (Throwable) {
            return $this->unavailable('UNAVAILABLE', 'Database tidak tersedia.');
        }

        if ($pending !== []) {
            return $this->unavailable('SCHEMA_BEHIND', 'Skema database belum sesuai dengan versi aplikasi.');
        }

        return response('OK', 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function version(): JsonResponse
    {
        return response()->json(['version' => (string) config('app.version')]);
    }

    private function unavailable(string $code, string $message): JsonResponse
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], 503, [], JSON_UNESCAPED_UNICODE);
    }
}
