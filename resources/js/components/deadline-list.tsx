import { OriginBadge } from '@/components/origin-badge';
import { SourceLink } from '@/components/source-link';
import { Badge } from '@/components/ui/badge';
import { formatDateOnly } from '@/lib/format-date';
import type { DeadlineItem } from '@/types/analysis';

type Props = {
    projectId: number;
    deadlines: DeadlineItem[];
    analyzed: boolean;
};

function dateInfo(deadline: DeadlineItem): {
    title: string;
    note: string | null;
} {
    if (deadline.due_date) {
        return {
            title: formatDateOnly(deadline.due_date),
            note: deadline.date_text
                ? `Tertulis di dokumen: "${deadline.date_text}"`
                : null,
        };
    }

    if (deadline.date_text) {
        return {
            title: 'Tanggal belum pasti',
            note: `Teks di dokumen: "${deadline.date_text}". Konfirmasikan ke dosen.`,
        };
    }

    return { title: 'Tanggal tidak ditemukan', note: null };
}

export function DeadlineList({ projectId, deadlines, analyzed }: Props) {
    if (deadlines.length === 0) {
        return analyzed ? (
            <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">
                Tidak ada tenggat yang tercantum di dokumen. Aplikasi tidak
                menebak tanggal; tanyakan ke dosen bila perlu.
            </p>
        ) : null;
    }

    return (
        <ul className="divide-y divide-border rounded-xl border border-border bg-card">
            {deadlines.map((deadline) => {
                const info = dateInfo(deadline);
                const isConfirmed =
                    deadline.due_date !== null &&
                    deadline.origin === 'document' &&
                    deadline.evidence_verified;

                return (
                    <li key={deadline.id} className="grid gap-2 p-4">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="font-medium">{deadline.label}</p>
                                <p className="text-sm">{info.title}</p>
                                {info.note && (
                                    <p className="text-xs text-muted-foreground">
                                        {info.note}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                {isConfirmed ? (
                                    <Badge className="bg-signal text-signal-foreground">
                                        Terverifikasi dari dokumen
                                    </Badge>
                                ) : (
                                    <Badge variant="outline">
                                        Perlu dikonfirmasi
                                    </Badge>
                                )}
                                <OriginBadge origin={deadline.origin} />
                            </div>
                        </div>

                        {deadline.evidence_quote && (
                            <details className="text-sm">
                                <summary className="cursor-pointer text-muted-foreground">
                                    Lihat sumber
                                </summary>
                                <blockquote className="mt-2 border-l-2 border-border pl-3 text-muted-foreground">
                                    {deadline.evidence_quote}
                                </blockquote>
                                {deadline.source_page !== null && (
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        Halaman {deadline.source_page}
                                    </p>
                                )}
                                <div className="mt-2">
                                    <SourceLink
                                        projectId={projectId}
                                        documentId={deadline.document_id}
                                        chunkId={deadline.document_chunk_id}
                                    >
                                        Buka di teks sumber
                                    </SourceLink>
                                </div>
                            </details>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
