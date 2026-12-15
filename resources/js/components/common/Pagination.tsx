import { Button, ButtonLink } from '@/components/ui/button';

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

// SAFE: link.label source is the Laravel paginator (previous/next/page numbers only),
// never user input. Decode entities + strip tags instead of dangerouslySetInnerHTML.
function decodePaginationLabel(label: string): string {
    return label
        .replace(/&laquo;/g, '«')
        .replace(/&raquo;/g, '»')
        .replace(/&hellip;/g, '…')
        .replace(/<[^>]*>/g, '');
}

interface PaginationProps {
    links: PaginationLink[];
    total: number;
    itemLabel?: string;
}

export function Pagination({ links, total, itemLabel = 'data' }: PaginationProps) {
    if (links.length <= 3) {
        return (
            <p className="mt-4 text-sm text-muted-foreground">
                Total: {total} {itemLabel}
            </p>
        );
    }

    return (
        <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
            <p className="text-sm text-muted-foreground">
                Total: {total} {itemLabel}
            </p>
            <div className="flex flex-wrap gap-1">
                {links.map((link, i) =>
                    link.url ? (
                        <ButtonLink key={i} href={link.url} size="sm" variant={link.active ? 'default' : 'outline'}>
                            <span>{decodePaginationLabel(link.label)}</span>
                        </ButtonLink>
                    ) : (
                        <Button key={i} size="sm" variant={link.active ? 'default' : 'outline'} disabled>
                            <span>{decodePaginationLabel(link.label)}</span>
                        </Button>
                    ),
                )}
            </div>
        </div>
    );
}
