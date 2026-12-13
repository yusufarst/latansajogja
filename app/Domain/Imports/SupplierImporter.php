<?php

namespace App\Domain\Imports;

use App\Models\Supplier;

/** Suppliers (S-52, A-MD-05): the fields of the supplier form. */
final class SupplierImporter extends NamedImporter
{
    public function headers(): array
    {
        return ['Nama', 'Nama kontak', 'Alamat', 'Kota', 'NPWP', 'Telepon', 'Email', 'Catatan'];
    }

    public function example(): array
    {
        return [
            'Nama' => 'CV Pemasok Contoh', 'Nama kontak' => 'Ibu Contoh', 'Alamat' => 'Jl. Pemasok No. 5', 'Kota' => 'Sleman',
            'NPWP' => '012345678901000', 'Telepon' => '0274-111111', 'Email' => 'pemasok@contoh.test', 'Catatan' => __('imports.example_note'),
        ];
    }

    public function instructions(): array
    {
        return self::fromLang('suppliers');
    }

    protected function model(): string
    {
        return Supplier::class;
    }

    protected function fields(): array
    {
        return [
            'Nama kontak' => ['contact_name', 'text', 255],
            'Alamat' => ['address', 'text', 500],
            'Kota' => ['city', 'text', 100],
            'NPWP' => ['npwp', 'npwp', null],
            'Telepon' => ['phone', 'text', 32],
            'Email' => ['email', 'email', 255],
            'Catatan' => ['notes', 'text', 2000],
        ];
    }

    protected function noun(): array
    {
        return ['supplier', 'Supplier'];
    }
}
