export default function EmptyState({ icon: Icon, title, description = null, action = null }) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 px-6 py-16 text-center">
            <span className="grid size-12 place-items-center rounded-full bg-muted" aria-hidden="true">
                <Icon className="size-6 text-muted-foreground" />
            </span>
            <h2 className="text-base font-medium text-foreground">{title}</h2>
            {description && <p className="max-w-sm text-sm text-muted-foreground">{description}</p>}
            {action}
        </div>
    );
}
