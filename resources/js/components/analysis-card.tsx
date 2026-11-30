import { Form } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { store } from '@/actions/App/Http/Controllers/AnalysisController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Spinner } from '@/components/ui/spinner';
import type { AnalysisRunItem } from '@/types/analysis';

type Props = {
    projectId: number;
    analysis: AnalysisRunItem | null;
    blockedReason: string | null;
    hasResults: boolean;
};

export function AnalysisCard({
    projectId,
    analysis,
    blockedReason,
    hasResults,
}: Props) {
    const isActive =
        analysis?.status === 'pending' || analysis?.status === 'running';

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-base">
                    <Sparkles className="size-4" /> Analisis dengan AI
                </CardTitle>
                <CardDescription>
                    AI membaca dokumen yang berstatus "Teks siap", lalu
                    mengusulkan persyaratan dan tenggat beserta kutipan
                    sumbernya. Hasilnya usulan untuk kamu tinjau; dokumen asli
                    tetap menjadi acuan utama. Teks dokumen dikirim ke layanan
                    AI Google Gemini, jadi jangan unggah dokumen yang bersifat
                    rahasia.
                </CardDescription>
            </CardHeader>
            <CardContent className="grid gap-4">
                {isActive && (
                    <p
                        role="status"
                        className="flex items-center gap-2 text-sm"
                    >
                        <Spinner />
                        Analisis sedang berjalan. Ini bisa memakan beberapa
                        menit; halaman diperbarui otomatis.
                    </p>
                )}

                {analysis?.status === 'failed' && analysis.error_message && (
                    <p role="alert" className="text-sm text-destructive">
                        Analisis terakhir gagal: {analysis.error_message}
                    </p>
                )}

                {hasResults && !isActive && (
                    <p className="text-sm text-muted-foreground">
                        Analisis ulang menggantikan hasil AI sebelumnya. Item
                        yang kamu tambahkan sendiri tidak ikut dihapus.
                    </p>
                )}

                <Form {...store.form(projectId)} className="grid gap-2">
                    {({ processing, errors }) => (
                        <>
                            <div>
                                <Button
                                    type="submit"
                                    disabled={
                                        processing || blockedReason !== null
                                    }
                                >
                                    {processing && <Spinner />}
                                    {hasResults
                                        ? 'Analisis ulang'
                                        : 'Analisis dokumen'}
                                </Button>
                            </div>
                            <InputError message={errors.analysis} />
                        </>
                    )}
                </Form>

                {!isActive && blockedReason !== null && (
                    <p className="text-sm text-muted-foreground">
                        {blockedReason}
                    </p>
                )}
            </CardContent>
        </Card>
    );
}
