export type SupplierRow = {
    id: number;
    name: string;
    city: string | null;
    phone: string | null;
    contact_name: string | null;
    is_active: boolean;
};

export type SupplierDetail = {
    id: number;
    name: string;
    address: string | null;
    city: string | null;
    npwp: string | null;
    phone: string | null;
    email: string | null;
    contact_name: string | null;
    notes: string | null;
    is_active: boolean;
    version: number;
    updated_by_name: string | null;
};
