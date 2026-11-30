import { Form, Head, Link, usePoll } from '@inertiajs/react';
import { Pencil, Trash2 } from 'lucide-react';
import { useEffect } from 'react';
import { AddDocumentCard } from '@/components/add-document-card';
import { AnalysisCard } from '@/components/analysis-card';
import { DeadlineList } from '@/components/deadline-list';
import { DocumentList } from '@/components/document-list';
import { ProjectStatusBadge } from '@/components/project-status-badge';
import { RequirementList } from '@/components/requirement-list';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { formatDate } from '@/lib/format-date';
import { destroy, edit, index } from '@/routes/projects';
import type {
    AnalysisRunItem,
    DeadlineItem,
    RequirementItem,
} from '@/types/analysis';
import type { DocumentItem, DocumentLimits } from '@/types/document';
import type { Project } from '@/types/project';

type Props = {
    project: Project;
    documents: DocumentItem[];
    limits: DocumentLimits;
    analysis: AnalysisRunItem | null;
    analysisResult: AnalysisRunItem | null;
    analysisBlockedReason: string | null;
    requirements: RequirementItem[];
    deadlines: DeadlineItem[];
};

export default function ProjectsShow({
    project,
    documents,
    limits,
    analysis,
    analysisResult,
    analysisBlockedReason,
    requirements,
    deadlines,
}: Props) {
    const { start, stop } = usePoll(
        2000,
        {
            only: [
                'project',
                'documents',
                'analysis',
                'analysisResult',
                'analysisBlockedReason',
                'requirements',
                'deadlines',
            ],
        },
        { autoStart: false },
    );

    const isBusy =
        documents.some(
            (document) =>
                document.status === 'pending' ||
                document.status === 'processing',
        ) ||
        analysis?.status === 'pending' ||
        analysis?.status === 'running';

    useEffect(() => {
        if (isBusy) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [isBusy]);

    const hasResults = analysisResult !== null;

    return (
        <>
            <Head title={project.title} />
            <div className="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4 md:p-8">
                <header className="flex flex-wrap items-start justify-between gap-4">
                    <div className="min-w-0">
                        <div className="mb-2 flex items-center gap-3">
                            <ProjectStatusBadge status={project.status} />
                            <span className="text-xs text-muted-foreground">
                                Dibuat {formatDate(project.created_at)}
                            </span>
                        </div>
                        <h1 className="text-2xl font-semibold tracking-tight text-balance">
                            {project.title}
                        </h1>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href={edit(project.id)}>
                                <Pencil /> Ubah
                            </Link>
                        </Button>

                        <Dialog>
                            <DialogTrigger asChild>
                                <Button variant="destructive">
                                    <Trash2 /> Hapus
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>Hapus proyek ini?</DialogTitle>
                                    <DialogDescription>
                                        "{project.title}" akan dihapus permanen,
                                        termasuk semua dokumen, hasil analisis,
                                        dan data yang terkait dengannya.
                                        Tindakan ini tidak bisa dibatalkan.
                                    </DialogDescription>
                                </DialogHeader>
                                <Form {...destroy.form(project.id)}>
                                    {({ processing }) => (
                                        <DialogFooter className="gap-2">
                                            <DialogClose asChild>
                                                <Button
                                                    type="button"
                                                    variant="secondary"
                                                >
                                                    Batal
                                                </Button>
                                            </DialogClose>
                                            <Button
                                                type="submit"
                                                variant="destructive"
                                                disabled={processing}
                                            >
                                                {processing && <Spinner />}
                                                Ya, hapus
                                            </Button>
                                        </DialogFooter>
                                    )}
                                </Form>
                            </DialogContent>
                        </Dialog>
                    </div>
                </header>

                <Card>
                    <CardHeader>
                        <CardTitle className="text-base">Deskripsi</CardTitle>
                    </CardHeader>
                    <CardContent className="text-sm whitespace-pre-line">
                        {project.description ?? (
                            <span className="text-muted-foreground">
                                Belum ada deskripsi.
                            </span>
                        )}
                    </CardContent>
                </Card>

                <section className="grid gap-4">
                    <h2 className="text-lg font-medium">Dokumen instruksi</h2>
                    <AddDocumentCard projectId={project.id} limits={limits} />
                    <DocumentList
                        projectId={project.id}
                        documents={documents}
                    />
                </section>

                <section className="grid gap-4">
                    <h2 className="text-lg font-medium">Hasil analisis</h2>
                    <AnalysisCard
                        projectId={project.id}
                        analysis={analysis}
                        blockedReason={analysisBlockedReason}
                        hasResults={hasResults}
                    />

                    {analysisResult && (
                        <>
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">
                                        Ringkasan AI
                                        {analysisResult.suggested_title &&
                                            `: ${analysisResult.suggested_title}`}
                                    </CardTitle>
                                    <CardDescription>
                                        Usulan AI, bukan pernyataan resmi dosen.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="grid gap-4 text-sm">
                                    <p className="whitespace-pre-line">
                                        {analysisResult.summary}
                                    </p>

                                    {analysisResult.warnings_count > 0 && (
                                        <p className="text-destructive">
                                            {analysisResult.warnings_count} item
                                            ditandai karena kutipan atau
                                            tanggalnya tidak bisa dipastikan
                                            dari teks sumber. Periksa sendiri
                                            sebelum dipercaya.
                                        </p>
                                    )}

                                    {analysisResult.uncertainties.length >
                                        0 && (
                                        <div>
                                            <p className="font-medium">
                                                Perlu dikonfirmasi
                                            </p>
                                            <ul className="mt-1 list-disc pl-5 text-muted-foreground">
                                                {analysisResult.uncertainties.map(
                                                    (uncertainty) => (
                                                        <li key={uncertainty}>
                                                            {uncertainty}
                                                        </li>
                                                    ),
                                                )}
                                            </ul>
                                        </div>
                                    )}

                                    <details className="text-xs text-muted-foreground">
                                        <summary className="cursor-pointer">
                                            Detail analisis
                                        </summary>
                                        <p className="mt-2">
                                            Model {analysisResult.model ?? '-'}{' '}
                                            · prompt{' '}
                                            {analysisResult.prompt_version} ·
                                            token masuk{' '}
                                            {analysisResult.input_tokens},
                                            keluar{' '}
                                            {analysisResult.output_tokens},
                                            thinking{' '}
                                            {analysisResult.thinking_tokens} ·
                                            latensi {analysisResult.latency_ms}{' '}
                                            ms · perbaikan otomatis{' '}
                                            {analysisResult.repair_attempts}x
                                        </p>
                                    </details>
                                </CardContent>
                            </Card>

                            <div className="grid gap-2">
                                <h3 className="text-base font-medium">
                                    Tenggat
                                </h3>
                                <DeadlineList
                                    projectId={project.id}
                                    deadlines={deadlines}
                                    analyzed
                                />
                            </div>

                            <div className="grid gap-2">
                                <h3 className="text-base font-medium">
                                    Persyaratan
                                </h3>
                                <RequirementList
                                    projectId={project.id}
                                    requirements={requirements}
                                />
                            </div>
                        </>
                    )}
                </section>

                <Card className="border-dashed">
                    <CardHeader>
                        <CardTitle className="text-base">
                            Tugas dan rencana kerja
                        </CardTitle>
                        <CardDescription>
                            Belum tersedia di versi ini. Pecahan tugas, urutan
                            kerja, dan persetujuan rencana ditambahkan pada
                            tahap agent.
                        </CardDescription>
                    </CardHeader>
                </Card>
            </div>
        </>
    );
}

ProjectsShow.layout = {
    breadcrumbs: [{ title: 'Proyek', href: index() }],
};
