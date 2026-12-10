<?php

namespace App\Exceptions;

use App\Support\Copy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use RuntimeException;

/**
 * A failure with a contract error code (contracts/actions.json `error_codes`): JSON callers get the status and the
 * code; an Inertia form goes back with the error toast and keeps the user's input and its client_uuid.
 */
abstract class CodedFailure extends RuntimeException
{
    abstract public function code(): string;

    abstract public function status(): int;

    /** Values for the `{placeholders}` of the contract message (none by default). @return array<string, string|int> */
    public function replacements(): array
    {
        return [];
    }

    /** The Indonesian message of the contract, placeholders filled. */
    public function userMessage(): string
    {
        return Copy::fill((string) __('actions.errors.'.$this->code()), $this->replacements());
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = $this->userMessage();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => ['code' => $this->code(), 'message' => $message]], $this->status());
        }
        Inertia::flash('toast', ['type' => 'error', 'message' => $message, 'code' => $this->code()]);

        return back(303);
    }
}
