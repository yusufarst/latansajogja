import { usePage } from '@inertiajs/react';
import { ProjectDialog } from '@/components/projects/project-dialog';
import { setNewProjectOpen, useNewProjectOpen } from '@/hooks/use-new-project';

/** The one *Proyek baru* dialog of the shell (A-PRJ-01); only users with `projects.manage` and an active company in scope get it (BR-05). */
export function NewProjectHost() {
    const { auth, companies } = usePage().props;
    const open = useNewProjectOpen();

    if (!auth.capabilities.includes('projects.manage') || !companies.some((c) => c.is_active !== false)) {
        return null;
    }

    return <ProjectDialog mode="create" open={open} onOpenChange={setNewProjectOpen} />;
}
