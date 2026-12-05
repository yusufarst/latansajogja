import { usePage } from '@inertiajs/react';
import { ProjectDialog } from '@/components/projects/project-dialog';
import { setNewProjectOpen, useNewProjectOpen } from '@/hooks/use-new-project';

/** The one *Proyek baru* dialog of the shell (A-PRJ-01); only users with `projects.manage` and a company in scope get it. */
export function NewProjectHost() {
    const { auth, companies } = usePage().props;
    const open = useNewProjectOpen();

    if (!auth.capabilities.includes('projects.manage') || companies.length === 0) {
        return null;
    }

    return <ProjectDialog mode="create" open={open} onOpenChange={setNewProjectOpen} />;
}
