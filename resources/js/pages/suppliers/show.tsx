import { Link } from '@inertiajs/react';
import SupplierActivationController from '@/actions/App/Http/Controllers/SupplierActivationController';
import SupplierController from '@/actions/App/Http/Controllers/SupplierController';
import type { Availability } from '@/components/companies/types';
import { ActivationButton } from '@/components/master/activation';
import { SummaryList } from '@/components/master/summary-list';
import { SupplierForm } from '@/components/suppliers/supplier-form';
import type { SupplierDetail } from '@/components/suppliers/types';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';

type ShowProps = {
    supplier: SupplierDetail;
    availability: Partial<Record<'A-MD-05' | 'A-MD-06' | 'A-MD-17', Availability>>;
};

/** S-52 Supplier › one supplier: A-MD-05 *Simpan supplier*, with A-MD-06/A-MD-17 in the header. */
export default function SupplierShow({ supplier, availability }: ShowProps) {
    return (
        <AppLayout
            title={supplier.name}
            context={
                <>
                    Data ›{' '}
                    <Link
                        href={SupplierController.index.url()}
                        className="underline-offset-4 hover:underline focus-visible:underline"
                    >
                        Supplier
                    </Link>
                </>
            }
            topBar="back"
            backHref={SupplierController.index.url()}
            actions={
                <>
                    <ActivationButton
                        action="A-MD-06"
                        availability={availability['A-MD-06']}
                        url={SupplierActivationController.destroy.url(supplier.id)}
                    />
                    <ActivationButton
                        action="A-MD-17"
                        availability={availability['A-MD-17']}
                        url={SupplierActivationController.store.url(supplier.id)}
                    />
                </>
            }
        >
            {!supplier.is_active && (
                <div className="flex flex-wrap items-center gap-2">
                    <Badge variant="secondary">Nonaktif</Badge>
                </div>
            )}
            <div className="max-w-3xl">
                {availability['A-MD-05']?.visible ? (
                    <SupplierForm supplier={supplier} layout="page" />
                ) : (
                    <SummaryList
                        items={[
                            { label: 'Nama', value: supplier.name },
                            { label: 'Nama kontak', value: supplier.contact_name },
                            { label: 'Telepon', value: supplier.phone },
                            { label: 'Email', value: supplier.email },
                            { label: 'Kota', value: supplier.city },
                            { label: 'Alamat', value: supplier.address },
                            { label: 'NPWP', value: supplier.npwp },
                            { label: 'Catatan', value: supplier.notes },
                        ]}
                    />
                )}
            </div>
        </AppLayout>
    );
}
