import AppLayout from '@/layouts/app-layout';

/** S-10 Beranda. The Owner dashboard and the Admin Operasional work queue arrive with their slices (S13). */
export default function Dashboard() {
    return (
        <AppLayout title="Beranda" topBar="wordmark">
            <section aria-labelledby="beranda-kosong" className="rounded-lg border border-border bg-card p-6">
                <h2 id="beranda-kosong" className="text-base font-semibold">
                    Belum ada data
                </h2>
                <p className="mt-1 text-sm text-muted-foreground">
                    Ringkasan proyek, tagihan dan stok akan tampil di sini.
                </p>
            </section>
        </AppLayout>
    );
}
