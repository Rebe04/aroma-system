import { ArrowRight } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { useSidebar } from '@/Components/ui/sidebar';

export default function SidebarToggle() {
    const { toggleSidebar, state, isMobile } = useSidebar();
    const collapsed = !isMobile && state === 'collapsed';

    return (
        <Button
            variant="ghost"
            size="icon"
            className="group/toggle size-9 text-primary hover:bg-transparent hover:text-primary"
            onClick={toggleSidebar}
            aria-label={collapsed ? 'Abrir menú lateral' : 'Contraer menú lateral'}
        >
            {collapsed ? (
                <ArrowRight className="size-5" />
            ) : (
                <span className="flex w-5 flex-col items-end gap-[3px]" aria-hidden="true">
                    <span className="h-0.5 w-3 rounded-full bg-current transition-all duration-200 ease-out group-hover/toggle:w-5" />
                    <span className="h-0.5 w-5 rounded-full bg-current" />
                    <span className="h-0.5 w-3 rounded-full bg-current transition-all duration-200 ease-out group-hover/toggle:w-5" />
                </span>
            )}
            <span className="sr-only">Alternar menú lateral</span>
        </Button>
    );
}
