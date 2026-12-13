<?php

namespace App\Domain\Imports;

/**
 * The three master-data kinds of the import (A-IMP-01…A-IMP-03): the template headers follow the labels of the forms of S-50,
 * S-52 and S-53. Units and contacts of a client are not part of the client template; they are kept on the client's page
 * (A-MD-15, A-MD-03).
 */
enum ImportKind: string
{
    case Clients = 'clients';
    case Suppliers = 'suppliers';
    case Products = 'products';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }

    /** @return array<string, string> kind => label */
    public static function labels(): array
    {
        return array_combine(self::values(), array_map(fn (self $kind) => $kind->label(), self::cases()));
    }

    public function label(): string
    {
        return (string) __("imports.kinds.{$this->value}");
    }

    public function templateFile(): string
    {
        return match ($this) {
            self::Clients => 'template-klien.xlsx',
            self::Suppliers => 'template-supplier.xlsx',
            self::Products => 'template-barang.xlsx',
        };
    }

    public function importer(): Importer
    {
        return match ($this) {
            self::Clients => new ClientImporter,
            self::Suppliers => new SupplierImporter,
            self::Products => new ProductImporter,
        };
    }

    /** @return list<string> the header row, in template order */
    public function headers(): array
    {
        return $this->importer()->headers();
    }
}
