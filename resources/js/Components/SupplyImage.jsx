import { Package } from 'lucide-react';

export default function SupplyImage({ url, alt, className = 'size-10' }) {
    if (!url) {
        return (
            <span className={`grid ${className} shrink-0 place-items-center rounded-md bg-muted text-muted-foreground`} aria-hidden="true">
                <Package className="size-5" />
            </span>
        );
    }

    return <img src={url} alt={alt ?? ''} className={`${className} shrink-0 rounded-md object-cover`} />;
}
