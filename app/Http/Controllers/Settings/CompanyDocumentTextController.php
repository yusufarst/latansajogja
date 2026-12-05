<?php

namespace App\Http\Controllers\Settings;

use App\Exceptions\StaleVersion;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** A-CO-08 Simpan teks dan aturan dokumen, including *Stok boleh minus* (BR-103). */
class CompanyDocumentTextController extends Controller
{
    public function update(Request $request, Company $company): RedirectResponse
    {
        $data = $request->validate([
            'payment_terms_text' => ['nullable', 'string', 'max:500'],
            'due_days' => ['required', 'integer', 'between:0,365'],
            'quotation_validity_days' => ['required', 'integer', 'between:1,365'],
            'po_title' => ['required', Rule::in(['Purchase Order', 'Surat Pesanan'])],
            'stock_negative_allowed' => ['required', 'boolean'],
            'version' => ['required', 'integer'],
        ]);

        DB::transaction(function () use ($company, $data) {
            $locked = Company::query()->whereKey($company->id)->lock('for no key update')->firstOrFail();
            StaleVersion::check((int) $data['version'], $locked->version, User::query()->whereKey($locked->updated_by)->value('name'));
            unset($data['version']);
            if ($locked->stock_negative_allowed && ! $data['stock_negative_allowed'] && ($negative = self::negativeProducts($locked)) !== []) {
                throw ValidationException::withMessages(['stock_negative_allowed' => __('companies.stock_negative_exists', ['barang' => implode(', ', $negative)])]);
            }
            $locked->fill($data);
            $changes = Activity::diff($locked, array_keys($data));
            if ($changes !== []) {
                $locked->save();
                Activity::log('A-CO-08', $locked, $changes, companyId: $locked->id);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('actions.A-CO-08.success')]);

        return to_route('companies.show', [$company, 'tab' => 'teks']);
    }

    /** @return list<string> names of products with a negative balance (stock arrives in S8). */
    private static function negativeProducts(Company $company): array
    {
        if (DB::selectOne("select to_regclass('public.stock_balances') as t")->t === null) {
            return [];
        }

        return DB::table('stock_balances')->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->where('stock_balances.company_id', $company->id)->where('stock_balances.quantity', '<', 0)
            ->orderBy('products.name')->limit(10)->pluck('products.name')->all();
    }
}
