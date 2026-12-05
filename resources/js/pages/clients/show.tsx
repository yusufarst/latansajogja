import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ClientActivationController from '@/actions/App/Http/Controllers/ClientActivationController';
import ClientController from '@/actions/App/Http/Controllers/ClientController';
import { ClientDataTab } from '@/components/clients/client-data-tab';
import type { ClientContactRow, ClientDetail, ClientTab, ClientUnit } from '@/components/clients/types';
import { clientTabLabels, clientTabs, isClientTab } from '@/components/clients/types';
import { UnitsContactsTab } from '@/components/clients/units-contacts-tab';
import type { Availability } from '@/components/companies/types';
import { ActivationButton } from '@/components/master/activation';
import { SummaryList } from '@/components/master/summary-list';
import { Badge } from '@/components/ui/badge';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';

type ShowProps = {
    client: ClientDetail;
    units: ClientUnit[];
    contacts: ClientContactRow[];
    kinds: Record<string, string>;
    roles: Record<string, string>;
    availability: Partial<Record<'A-MD-02' | 'A-MD-03' | 'A-MD-15' | 'A-MD-04' | 'A-MD-16', Availability>>;
};

const tabFromUrl = (url: string): ClientTab | null => {
    const tab = new URLSearchParams(url.split('?')[1] ?? '').get('tab');

    return isClientTab(tab) ? tab : null;
};

/** S-50 Klien › one client: Data klien and Unit dan kontak (`?tab=kontak`), with A-MD-04/A-MD-16 in the header. */
export default function ClientShow({ client, units, contacts, kinds, roles, availability }: ShowProps) {
    const urlTab = tabFromUrl(usePage().url);
    // The query is the source of the tab; a redirect without it keeps the tab the user was on.
    const [seenTab, setSeenTab] = useState<ClientTab | null>(urlTab);
    const [tab, setTab] = useState<ClientTab>(urlTab ?? 'data');
    if (urlTab !== seenTab) {
        setSeenTab(urlTab);
        if (urlTab !== null) {
            setTab(urlTab);
        }
    }

    const select = (next: ClientTab) => {
        setTab(next);
        router.replace({
            url: ClientController.show.url(client.id, next === 'data' ? undefined : { query: { tab: next } }),
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <AppLayout
            title={client.name}
            context={
                <>
                    Data ›{' '}
                    <Link
                        href={ClientController.index.url()}
                        className="underline-offset-4 hover:underline focus-visible:underline"
                    >
                        Klien
                    </Link>
                </>
            }
            topBar="back"
            backHref={ClientController.index.url()}
            actions={
                <>
                    <ActivationButton
                        action="A-MD-04"
                        availability={availability['A-MD-04']}
                        url={ClientActivationController.destroy.url(client.id)}
                    />
                    <ActivationButton
                        action="A-MD-16"
                        availability={availability['A-MD-16']}
                        url={ClientActivationController.store.url(client.id)}
                    />
                </>
            }
        >
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <Badge variant="secondary">{kinds[client.kind] ?? client.kind}</Badge>
                {!client.is_active && <Badge variant="secondary">Nonaktif</Badge>}
            </div>

            <Tabs value={tab} onValueChange={(value) => select(value as ClientTab)}>
                <TabsList aria-label="Bagian klien">
                    {clientTabs.map((slug) => (
                        <TabsTrigger key={slug} value={slug} data-test={`client-tab-${slug}`}>
                            {clientTabLabels[slug]}
                        </TabsTrigger>
                    ))}
                </TabsList>
                <TabsContent value="data">
                    {availability['A-MD-02']?.visible ? (
                        <ClientDataTab client={client} kinds={kinds} />
                    ) : (
                        <SummaryList
                            items={[
                                { label: 'Nama', value: client.name },
                                { label: 'Jenis', value: kinds[client.kind] ?? client.kind },
                                { label: 'Alamat', value: client.address },
                                { label: 'Kota', value: client.city },
                                { label: 'NPWP', value: client.npwp },
                                { label: 'Telepon', value: client.phone },
                                { label: 'Email', value: client.email },
                                { label: 'Catatan', value: client.notes },
                            ]}
                        />
                    )}
                </TabsContent>
                <TabsContent value="kontak">
                    <UnitsContactsTab
                        client={client}
                        units={units}
                        contacts={contacts}
                        roles={roles}
                        unitAvailability={availability['A-MD-15']}
                        contactAvailability={availability['A-MD-03']}
                    />
                </TabsContent>
            </Tabs>
        </AppLayout>
    );
}
