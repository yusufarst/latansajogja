import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';

void createInertiaApp({
    // Tab title `{Halaman} · Latansa Jogja` (docs/04-UI-UX.md §11.1).
    title: (title) => (title ? `${title} · Latansa Jogja` : 'Latansa Jogja'),
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={300}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: 'var(--primary)',
        delay: 250,
    },
});
