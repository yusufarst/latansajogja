export type ProductKind = 'goods' | 'service';

/** The product of S-53 detail (ProductController::show). */
export type ProductDetail = {
    id: number;
    kind: ProductKind;
    code: string;
    name: string;
    unit: string;
    default_price: number;
    specification: string | null;
    track_stock: boolean;
    is_active: boolean;
    version: number;
    barcodes: string[];
    photo_url: string | null;
    thumb_url: string | null;
    updated_by_name: string | null;
};

/** A row of the S-53 list (ProductController::index). */
export type ProductRow = {
    id: number;
    kind: ProductKind;
    code: string;
    name: string;
    unit: string;
    default_price: number;
    track_stock: boolean;
    is_active: boolean;
    barcodes: string[];
    thumb_url: string | null;
};
