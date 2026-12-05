<?php

namespace App\Domain\Numbering;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/** 503 `NUMBERING_LOCKED`: the guard is above the register, so the database is older than issued documents (§6.6). */
class NumberingLocked extends RuntimeException
{
    public function __construct(public readonly int $guard, public readonly int $registered)
    {
        parent::__construct('NUMBERING_LOCKED');
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = (string) __('actions.errors.NUMBERING_LOCKED');
        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => ['code' => 'NUMBERING_LOCKED', 'message' => $message]], 503);
        }
        Inertia::flash('toast', ['type' => 'error', 'message' => $message, 'code' => 'NUMBERING_LOCKED']);

        return back(303);
    }
}
