import { Link, usePage } from '@inertiajs/react';
import { ProjectForm } from '@/components/projects/project-dialog';
import { closeNewProject } from '@/hooks/use-new-project';
import { canStartProject, newProjectBlockedReason } from '@/lib/navigation';
import AppLayout from '@/layouts/app-layout';

export function NewProjectHost() {
    const { auth, companies } = usePage().props;
    const allowed = canStartProject(auth, companies);
    return (
        <AppLayout title="Buat proyek" context={<Link href="/projects">Daftar proyek</Link>} plain backHref="/projects">
            {allowed ? (
                <div className="new-project-pane" data-test="project-dialog" data-mode="create">
                    <ProjectForm mode="create" onClose={closeNewProject} />
                </div>
            ) : (
                <section className="card">
                    <div className="card-b stack">
                        <p data-test="new-project-blocked-reason">
                            {auth.capabilities.includes('projects.manage')
                                ? newProjectBlockedReason(auth)
                                : 'Anda tidak memiliki izin untuk membuat proyek.'}
                        </p>
                        <Link className="btn" href="/projects">
                            Daftar proyek
                        </Link>
                    </div>
                </section>
            )}
        </AppLayout>
    );
}
