<?php

namespace App\Domain\Imports;

use App\Models\Client;

/** Clients (S-50, A-MD-01, A-MD-02): the fields of the client form. Units and contacts are kept on the client's page. */
final class ClientImporter extends NamedImporter
{
    public function headers(): array
    {
        return ['Nama', 'Jenis', 'Alamat', 'Kota', 'NPWP', 'Telepon', 'Email', 'Catatan'];
    }

    public function example(): array
    {
        return [
            'Nama' => 'SMA Negeri 1 Contoh', 'Jenis' => 'Sekolah', 'Alamat' => 'Jl. Contoh No. 1', 'Kota' => 'Yogyakarta',
            'NPWP' => '012345678901000', 'Telepon' => '0274-000000', 'Email' => 'kontak@contoh.test', 'Catatan' => __('imports.example_note'),
        ];
    }

    public function instructions(): array
    {
        return self::fromLang('clients');
    }

    protected function model(): string
    {
        return Client::class;
    }

    protected function fields(): array
    {
        return [
            'Jenis' => ['kind', 'kind', null],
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
        return ['klien', 'Klien'];
    }

    protected function defaults(): array
    {
        return ['kind' => 'instansi'];
    }

    /** The label or the stored key of a client kind, in any case. */
    protected function kind(string $cell): array
    {
        $kind = mb_strtolower($cell);
        if (array_key_exists($kind, Client::KINDS)) {
            return [$kind, null];
        }

        return [null, self::reason('kind_unknown', ['daftar' => implode(', ', Client::KINDS)])];
    }
}
