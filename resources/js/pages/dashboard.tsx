import { AdminDashboard } from '@/components/dashboard/admin-dashboard';
import { OwnerDashboard } from '@/components/dashboard/owner-dashboard';
import type { DashboardProps } from '@/types/dashboard';

/**
 * S-10 Beranda (A-DASH-01, docs/04-UI-UX.md §8.2): each role lands on its own page and never sees the other's. The server
 * decides the composition; the Owner gets the figures and the trend, the Admin Operasional the *Pekerjaan* queue.
 */
export default function Dashboard(props: DashboardProps) {
    return props.composition === 'owner' ? <OwnerDashboard {...props} /> : <AdminDashboard {...props} />;
}
