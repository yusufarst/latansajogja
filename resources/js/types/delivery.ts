import type { Availability } from '@/components/companies/types';
import type { UploadItem } from '@/types/project';

export type DeliveryStatus = 'draft' | 'sent' | 'received' | 'cancelled';
export type DeliverySource = 'stock' | 'direct';
export type DeliveryKind = 'goods' | 'service';

/** One project goods item as S-33 receives it (DeliveryController::form). Quantities are canonical decimal strings. */
export type FormItem = {
    id: number;
    name: string;
    specification: string | null;
    unit: string;
    ordered: string;
    /** What can still be delivered; for a draft this includes its own saved quantity. */
    remaining: string;
    tracked: boolean;
    /** The company stock balance of a tracked product, else null. */
    stock: string | null;
    product_id: number | null;
    product_code: string | null;
    photo_url: string | null;
    barcodes: string[];
    line: { quantity: string; source: DeliverySource; serial_numbers: string | null } | null;
};

/** The props of `deliveries/form` (S-33). */
/** A project item with nothing left to deliver. */
export type DeliveredItem = Pick<FormItem, 'name' | 'unit' | 'product_code' | 'barcodes'>;

export type DeliveryFormProps = {
    project: {
        id: number;
        number: string;
        title: string;
        company: { id: number; code: string; legal_name: string };
        back_href: string;
    };
    delivery: {
        id: number;
        version: number;
        send_date: string;
        address: string | null;
        recipient_name: string | null;
        notes: string | null;
        document_id: number | null;
        updated_by_name: string | null;
    } | null;
    items: FormItem[];
    /** Fully delivered goods, for scan lookups only (IS-08 rather than IS-12). */
    delivered: DeliveredItem[];
    suggestions: { addresses: string[]; recipients: string[] };
    today: string;
    canFinalize: boolean;
    availability: { 'A-DLV-01': Availability; 'A-DLV-03': Availability };
    sjDocument: { id: number; preview_url: string } | null;
};

/** One shortage the server reports when a Surat Jalan cannot be finalized (flash `shortages`, M16). */
export type StockShortage = { product_id: number; name: string; unit: string; available: string; needed: string };

/** The flash `result` after A-DLV-08. */
export type ReturnResult = {
    return: { id: number; number: string };
    message: string;
    create_href: string;
};

export type ProgressRow = {
    id: number;
    kind: DeliveryKind;
    name: string;
    unit: string;
    quantity: string;
    delivered: string;
    remaining: string;
};

export type StageLine = {
    id: number;
    name: string | null;
    unit: string | null;
    quantity: string;
    source: DeliverySource;
    source_label: string;
    serial_numbers: string | null;
    returned: string;
    returnable: string;
};

export type StageReturn = {
    id: number;
    number: string;
    return_date: string;
    reason: string;
    reason_label: string;
    note: string | null;
    status: 'posted' | 'cancelled';
    status_label: string;
    cancel_reason: string | null;
    lines: { name: string | null; unit: string | null; quantity: string }[];
    availability: { 'A-DLV-09': Availability };
};

export type StageDelivery = {
    id: number;
    kind: DeliveryKind;
    status: DeliveryStatus;
    status_label: string;
    reference: string;
    send_date: string;
    recipient_name: string | null;
    address: string | null;
    notes: string | null;
    received_date: string | null;
    received_by: string | null;
    cancel_reason: string | null;
    edit_href: string | null;
    document: {
        id: number;
        number: string;
        status: string;
        status_label: string;
        revision: number;
        href: string;
    } | null;
    photo: UploadItem | null;
    lines: StageLine[];
    returns: StageReturn[];
    availability: Record<'A-DLV-02' | 'A-DLV-03' | 'A-DLV-04' | 'A-DLV-05' | 'A-DLV-06' | 'A-DLV-08', Availability>;
    cancel_label: string;
};

/** The `deliveries` prop of the project workspace while the stage is *Pengiriman* or *Serah terima* (S-25). */
export type DeliveriesView = {
    service_only: boolean;
    has_goods: boolean;
    has_services: boolean;
    progress: ProgressRow[];
    today: string;
    availability: Record<'A-DLV-01' | 'A-DLV-07', Availability>;
    create_href: string;
    handover_items: { id: number; name: string; unit: string; remaining: string }[];
    deliveries: StageDelivery[];
};
