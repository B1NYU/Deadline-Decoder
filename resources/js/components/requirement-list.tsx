import { router } from '@inertiajs/react';
import { useState } from 'react';
import { update } from '@/actions/App/Http/Controllers/RequirementController';
import { OriginBadge } from '@/components/origin-badge';
import { SourceLink } from '@/components/source-link';
import type {
    RequirementItem,
    RequirementKind,
    RequirementStatus,
} from '@/types/analysis';

type Props = {
    projectId: number;
    requirements: RequirementItem[];
};

const kindOrder: RequirementKind[] = [
    'requirement',
    'deliverable',
    'constraint',
];

const kindLabels: Record<RequirementKind, string> = {
    requirement: 'Persyaratan',
    deliverable: 'Keluaran yang dikumpulkan',
    constraint: 'Batasan dan aturan',
};

const statusOptions: { value: RequirementStatus; label: string }[] = [
    { value: 'not_started', label: 'Belum mulai' },
    { value: 'in_progress', label: 'Sedang dikerjakan' },
    { value: 'completed', label: 'Selesai' },
];

const confidenceLabels = {
    high: 'tinggi',
    medium: 'sedang',
    low: 'rendah',
} as const;

export function RequirementList({ projectId, requirements }: Props) {
    const [updatingId, setUpdatingId] = useState<number | null>(null);
    const completed = requirements.filter(
        (requirement) => requirement.status === 'completed',
    ).length;

    function changeStatus(
        requirement: RequirementItem,
        status: RequirementStatus,
    ) {
        router.patch(
            update.url({ project: projectId, requirement: requirement.id }),
            { status },
            {
                preserveScroll: true,
                onStart: () => setUpdatingId(requirement.id),
                onFinish: () => setUpdatingId(null),
            },
        );
    }

    if (requirements.length === 0) {
        return (
            <p className="rounded-xl border border-dashed border-border p-6 text-sm text-muted-foreground">
                Tidak ada persyaratan yang diekstrak dari dokumen ini. Periksa
                teks sumber, atau jalankan analisis ulang.
            </p>
        );
    }

    return (
        <div className="grid gap-6">
            <div className="grid gap-2">
                <div className="flex items-center justify-between text-sm">
                    <span className="font-medium">Progres kamu</span>
                    <span className="text-muted-foreground tabular-nums">
                        {completed} dari {requirements.length} selesai
                    </span>
                </div>
                <div
                    role="progressbar"
                    aria-label="Persyaratan yang sudah selesai"
                    aria-valuemin={0}
                    aria-valuemax={requirements.length}
                    aria-valuenow={completed}
                    className="h-2 overflow-hidden rounded-full bg-muted"
                >
                    <div
                        className="h-full bg-primary transition-[width]"
                        style={{
                            width: `${(completed / requirements.length) * 100}%`,
                        }}
                    />
                </div>
            </div>

            {kindOrder.map((kind) => {
                const items = requirements.filter(
                    (requirement) => requirement.kind === kind,
                );

                if (items.length === 0) {
                    return null;
                }

                return (
                    <section key={kind} className="grid gap-2">
                        <h3 className="text-sm font-medium text-muted-foreground">
                            {kindLabels[kind]} ({items.length})
                        </h3>
                        <ul className="divide-y divide-border rounded-xl border border-border bg-card">
                            {items.map((requirement) => (
                                <li
                                    key={requirement.id}
                                    className="grid gap-3 p-4"
                                >
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p
                                                className={
                                                    requirement.status ===
                                                    'completed'
                                                        ? 'text-muted-foreground line-through'
                                                        : 'font-medium'
                                                }
                                            >
                                                {requirement.description}
                                            </p>
                                            <div className="mt-2 flex flex-wrap items-center gap-2">
                                                <OriginBadge
                                                    origin={requirement.origin}
                                                />
                                                {requirement.confidence && (
                                                    <span className="text-xs text-muted-foreground">
                                                        Keyakinan AI:{' '}
                                                        {
                                                            confidenceLabels[
                                                                requirement
                                                                    .confidence
                                                            ]
                                                        }
                                                    </span>
                                                )}
                                            </div>
                                        </div>

                                        <div>
                                            <label
                                                className="sr-only"
                                                htmlFor={`status-${requirement.id}`}
                                            >
                                                Status:{' '}
                                                {requirement.description}
                                            </label>
                                            <select
                                                id={`status-${requirement.id}`}
                                                value={requirement.status}
                                                disabled={
                                                    updatingId ===
                                                    requirement.id
                                                }
                                                onChange={(event) =>
                                                    changeStatus(
                                                        requirement,
                                                        event.target
                                                            .value as RequirementStatus,
                                                    )
                                                }
                                                className="h-9 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50"
                                            >
                                                {statusOptions.map((option) => (
                                                    <option
                                                        key={option.value}
                                                        value={option.value}
                                                    >
                                                        {option.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    </div>

                                    {requirement.evidence_quote && (
                                        <details className="text-sm">
                                            <summary className="cursor-pointer text-muted-foreground">
                                                Lihat sumber
                                            </summary>
                                            <blockquote className="mt-2 border-l-2 border-border pl-3 text-muted-foreground">
                                                {requirement.evidence_quote}
                                            </blockquote>
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                {requirement.source_page !==
                                                    null &&
                                                    `Halaman ${requirement.source_page}`}
                                                {requirement.source_page !==
                                                    null &&
                                                    requirement.source_section &&
                                                    ' · '}
                                                {requirement.source_section}
                                            </p>
                                            {!requirement.evidence_verified && (
                                                <p className="mt-2 text-xs text-destructive">
                                                    Kutipan ini tidak ditemukan
                                                    di teks sumber, jadi
                                                    perlakukan sebagai saran AI
                                                    dan periksa sendiri.
                                                </p>
                                            )}
                                            <div className="mt-2">
                                                <SourceLink
                                                    projectId={projectId}
                                                    documentId={
                                                        requirement.document_id
                                                    }
                                                    chunkId={
                                                        requirement.document_chunk_id
                                                    }
                                                >
                                                    Buka di teks sumber
                                                </SourceLink>
                                            </div>
                                        </details>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </section>
                );
            })}
        </div>
    );
}
