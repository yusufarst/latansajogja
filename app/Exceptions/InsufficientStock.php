<?php

namespace App\Exceptions;

use App\Support\Copy;
use App\Support\Quantity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * 422 `INSUFFICIENT_STOCK` (BR-103): a removal would take a balance below zero while the company blocks negative
 * stock. Nothing is written; the shortage per product is returned so the form can show it on its lines.
 */
class InsufficientStock extends CodedFailure
{
    /** @param  list<array{product_id: int, name: string, unit: string, available: string, needed: string}>  $shortages */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('INSUFFICIENT_STOCK');
    }

    public function code(): string
    {
        return 'INSUFFICIENT_STOCK';
    }

    public function status(): int
    {
        return 422;
    }

    /** One message per product: *Stok tidak cukup: {barang} tersedia {n}, perlu {m}.* */
    public function messages(): array
    {
        return array_map(fn (array $s) => Copy::fill(__('actions.errors.INSUFFICIENT_STOCK'), [
            'barang' => $s['name'],
            'n' => Quantity::format($s['available']).' '.$s['unit'],
            'm' => Quantity::format($s['needed']).' '.$s['unit'],
        ]), $this->shortages);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $messages = $this->messages();
        $message = $messages[0] ?? __('actions.errors.INSUFFICIENT_STOCK');

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['error' => ['code' => 'INSUFFICIENT_STOCK', 'message' => $message, 'shortages' => $this->shortages]], 422);
        }
        Inertia::flash('toast', ['type' => 'error', 'message' => $message, 'code' => 'INSUFFICIENT_STOCK']);
        Inertia::flash('shortages', $this->shortages);

        return back(303);
    }
}
