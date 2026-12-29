<?php

declare(strict_types=1);

namespace App\Domains\PublicIssue\Services;

use App\Domains\FlagshipProgram\Models\FlagshipProgram;
use App\Domains\Organization\Models\Agency;

final class IssueClassifierService
{
    /**
     * @var array<int, array{keywords: array<int, string>, category: string, agency_code: string, progul_code: ?string}>
     */
    private const array KEYWORD_RULES = [
        [
            'keywords' => ['banjir', 'drainase', 'genangan', 'gorong', 'jalan rusak', 'berlubang', 'jembatan'],
            'category' => 'Infrastruktur & Banjir',
            'agency_code' => '1.03.1.04.0.00.02.0000', // DPUPR
            'progul_code' => 'PG-06',
        ],
        [
            'keywords' => ['ktp', 'e-ktp', 'kk', 'kartu keluarga', 'akta', 'dukcapil', 'kia'],
            'category' => 'Layanan Kependudukan',
            'agency_code' => '2.12.0.00.0.00.01.0000', // DISDUKCAPIL
            'progul_code' => 'PG-05',
        ],
        [
            'keywords' => ['parkir', 'jukir', 'trans padang', 'halte', 'macet', 'lampu merah', 'dishub'],
            'category' => 'Parkir & Transportasi',
            'agency_code' => '2.15.1.03.0.00.02.0000', // DISHUB
            'progul_code' => 'PG-06',
        ],
        [
            'keywords' => ['sekolah', 'sd', 'smp', 'guru', 'seragam', 'lks', 'beasiswa', 'paud'],
            'category' => 'Pendidikan',
            'agency_code' => '1.01.2.22.0.00.01.0000', // DISDIKBUD
            'progul_code' => 'PG-02',
        ],
        [
            'keywords' => ['puskesmas', 'rsud', 'bpjs', 'dokter', 'obat', 'pasien', 'kesehatan'],
            'category' => 'Kesehatan',
            'agency_code' => '1.02.0.00.0.00.01.0000', // DINKES
            'progul_code' => 'PG-05',
        ],
        [
            'keywords' => ['sampah', 'tpa', 'taman', 'kebersihan', 'limbah'],
            'category' => 'Kebersihan & Lingkungan',
            'agency_code' => '2.11.1.03.1.04.03.0000', // DLH
            'progul_code' => 'PG-06',
        ],
        [
            'keywords' => ['umkm', 'pasar', 'koperasi', 'pedagang'],
            'category' => 'Ekonomi & UMKM',
            'agency_code' => '2.17.0.00.0.00.01.0000', // DISKOPUKM
            'progul_code' => 'PG-08',
        ],
    ];

    /**
     * @return array{category: string, sentiment: string, agency_id: ?string, flagship_program_id: ?string}
     */
    public function classify(string $title, string $description, ?string $givenCategory = null, ?string $givenSentiment = null): array
    {
        $haystack = mb_strtolower($title . ' ' . $description);

        $category = $givenCategory ?: 'Umum';
        $agencyId = null;
        $progulId = null;

        foreach (self::KEYWORD_RULES as $rule) {
            foreach ($rule['keywords'] as $kw) {
                if (str_contains($haystack, $kw)) {
                    $category = $givenCategory ?: $rule['category'];
                    $agencyId = Agency::query()->where('code', $rule['agency_code'])->value('id');
                    if ($rule['progul_code'] !== null) {
                        $progulId = FlagshipProgram::query()->where('code', $rule['progul_code'])->value('id');
                    }
                    break 2;
                }
            }
        }

        $sentiment = $givenSentiment;
        if ($sentiment === null || $sentiment === '') {
            $negWords = ['banjir', 'rusak', 'macet', 'lambat', 'antre', 'membludak', 'pungli', 'mati', 'sampah', 'kecewa', 'meluap'];
            $posWords = ['apresiasi', 'terima kasih', 'bagus', 'cepat', 'membantu', 'mantap'];
            $sentiment = 'neutral';
            foreach ($negWords as $w) {
                if (str_contains($haystack, $w)) {
                    $sentiment = 'negative';
                    break;
                }
            }
            if ($sentiment === 'neutral') {
                foreach ($posWords as $w) {
                    if (str_contains($haystack, $w)) {
                        $sentiment = 'positive';
                        break;
                    }
                }
            }
        }

        return [
            'category' => $category,
            'sentiment' => $sentiment,
            'agency_id' => $agencyId,
            'flagship_program_id' => $progulId,
        ];
    }
}
