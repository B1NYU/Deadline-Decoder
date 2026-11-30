import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { show } from '@/actions/App/Http/Controllers/DocumentController';

type Props = {
    projectId: number;
    documentId: number | null;
    chunkId: number | null;
    children: ReactNode;
};

export function SourceLink({
    projectId,
    documentId,
    chunkId,
    children,
}: Props) {
    if (documentId === null || chunkId === null) {
        return null;
    }

    const href = show.url(
        { project: projectId, document: documentId },
        { query: { chunk: chunkId } },
    );

    return (
        <Link
            href={href}
            className="text-sm font-medium text-primary underline-offset-4 hover:underline"
        >
            {children}
        </Link>
    );
}
