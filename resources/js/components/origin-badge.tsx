import { Badge } from '@/components/ui/badge';
import type { DataOrigin } from '@/types/analysis';

const originMeta: Record<
    DataOrigin,
    {
        label: string;
        variant: 'default' | 'secondary' | 'outline' | 'destructive';
    }
> = {
    document: { label: 'Dari dokumen', variant: 'outline' },
    ai_suggestion: { label: 'Saran AI', variant: 'secondary' },
    user: { label: 'Input kamu', variant: 'default' },
};

export function OriginBadge({ origin }: { origin: DataOrigin }) {
    const meta = originMeta[origin];

    return <Badge variant={meta.variant}>{meta.label}</Badge>;
}
