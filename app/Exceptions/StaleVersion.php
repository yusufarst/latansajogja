<?php

namespace App\Exceptions;

use App\Support\Copy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/**
 * COMMON-STANDARD §3.4: a save based on an old `version` writes nothing. JSON callers get 409 `STALE_VERSION`;
 * an Inertia form goes back with the error toast and keeps the user's input (the form state stays in the browser).
 */
class StaleVersion extends RuntimeException
{
    public function __construct(public readonly ?string $editorName)
    {
        parent::__construct('STALE_VERSION');
    }

    public static function check(int $seen, int $current, ?string $editorName): void
    {
        if ($seen !== $current) {
            throw new self($editorName);
        }
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = Copy::fill(__('actions.errors.STALE_VERSION'), ['nama' => $this->editorName ?? __('errors.someone')]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => ['code' => 'STALE_VERSION', 'message' => $message]], 409);
        }
        Inertia::flash('toast', ['type' => 'error', 'message' => $message, 'code' => 'STALE_VERSION']);

        return back(303);
    }
}
