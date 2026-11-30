<?php

namespace App\Services\Analysis;

final class AnalysisSchema
{
    /**
     * Deliberately small: Google rejects schemas with too many states or branches,
     * so every rule that is not structural is checked by AnalysisResultValidator.
     *
     * @return array<string, mixed>
     */
    public static function json(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'title' => ['type' => 'string', 'description' => 'Nama tugas atau proyek.'],
                'summary' => ['type' => 'string', 'description' => 'Ringkasan instruksi dalam 1-3 kalimat.'],
                'requirements' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'description' => ['type' => 'string', 'description' => 'Satu hal yang harus dipenuhi atau dikumpulkan.'],
                            'kind' => ['type' => 'string', 'enum' => ['requirement', 'deliverable', 'constraint']],
                            'chunk_ref' => ['type' => 'string', 'description' => 'Nilai ref dari chunk sumber, misalnya c1.'],
                            'evidence_quote' => ['type' => 'string', 'description' => 'Kutipan persis dari chunk sumber.'],
                            'confidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                        ],
                        'required' => ['description', 'kind', 'chunk_ref', 'evidence_quote', 'confidence'],
                    ],
                ],
                'deadlines' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'label' => ['type' => 'string', 'description' => 'Apa yang harus selesai atau dikumpulkan.'],
                            'date_text' => ['type' => 'string', 'description' => 'Teks tanggal atau waktu persis seperti di dokumen.'],
                            'iso_date' => ['type' => ['string', 'null'], 'description' => 'YYYY-MM-DD hanya jika tanggal lengkap dan tidak ambigu, selain itu null.'],
                            'is_ambiguous' => ['type' => 'boolean', 'description' => 'True jika tanggal tidak lengkap, bukan tanggal kalender, atau ambigu.'],
                            'chunk_ref' => ['type' => 'string', 'description' => 'Nilai ref dari chunk sumber.'],
                            'evidence_quote' => ['type' => 'string', 'description' => 'Kutipan persis dari chunk sumber.'],
                        ],
                        'required' => ['label', 'date_text', 'iso_date', 'is_ambiguous', 'chunk_ref', 'evidence_quote'],
                    ],
                ],
                'uncertainties' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Hal penting yang tidak ada di dokumen atau perlu dikonfirmasi.',
                ],
            ],
            'required' => ['title', 'summary', 'requirements', 'deadlines', 'uncertainties'],
        ];
    }
}
