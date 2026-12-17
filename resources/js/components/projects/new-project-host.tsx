import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { ProjectDialog } from '@/components/projects/project-dialog';
import { setNewProjectOpen, useNewProjectOpen } from '@/hooks/use-new-project';
import { canStartProject } from '@/lib/navigation';

/** The one *Proyek baru* dialog of the shell (A-PRJ-01); only users with `projects.manage` and an active company in scope get it (BR-05). */
export function NewProjectHost() {
    const { auth, companies } = usePage().props;
    const open = useNewProjectOpen();
    const allowed = canStartProject(auth, companies);

    useEffect(() => {
        if (!allowed && open) {
            setNewProjectOpen(false);
        }
    }, [allowed, open]);

    if (!allowed) {
        return null;
    }

    return <ProjectDialog mode="create" open={open} onOpenChange={setNewProjectOpen} />;
}
