<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domains\RuleEngine\Models\RuleDefinition;
use Illuminate\Database\Seeder;

class RuleDefinitionSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            ['R-POL-01', 'policy', 'Progul Tanpa Dasar Hukum', 'Progul aktif tidak memiliki dasar hukum (Perwako/SK/Juknis) yang berlaku.', 'high', [], 'Bappeda dan Bagian Hukum segera menyiapkan dasar hukum (Perwako/SK) untuk Progul terkait.'],
            ['R-POL-02', 'policy', 'Dasar Hukum Kedaluwarsa', 'Dokumen dasar hukum Progul telah kedaluwarsa atau dicabut.', 'high', [], 'Lakukan revisi atau perpanjangan SK/Perwako sebelum pelaksanaan berlanjut.'],
            ['R-PRG-01', 'progul', 'Progres Di Bawah Kurva Rencana', 'Progres aktual Progul tertinggal lebih dari ambang batas terhadap kurva rencana.', 'high', ['max_curve_lag_pct' => 20], 'Gelar rapat percepatan bersama OPD pengampu dan tetapkan langkah korektif.'],
            ['R-PRG-02', 'progul', 'Gap Verifikasi Tinggi', 'Selisih progres dilaporkan vs terverifikasi melampaui ambang batas.', 'high', ['max_gap_pct' => 15], 'Jadwalkan verifikasi lapangan prioritas oleh Tim Khusus untuk memastikan kondisi riil.'],
            ['R-PRG-03', 'progul', 'Renaksi Melewati Tenggat', 'Rencana aksi melewati tanggal jatuh tempo dan belum selesai 100%.', 'medium', [], 'Minta OPD menyampaikan revisi jadwal disertai justifikasi hambatan pelaksanaan.'],
            ['R-PRG-04', 'progul', 'Renaksi Stagnan Tanpa Update', 'Rencana aksi tidak diperbarui melebihi batas hari.', 'low', ['max_stale_days' => 14], 'Kirim pengingat kepada operator OPD untuk memutakhirkan progres berkala.'],
            ['R-PRG-05', 'progul', 'Revisi Target Terlambat', 'Target direvisi setelah capaian periode diinput atau di bulan terakhir triwulan.', 'high', [], 'Bappeda menelaah justifikasi revisi target (indikasi penyesuaian target ke capaian).'],
            ['R-PRG-06', 'progul', 'Anomali Capaian Melampaui 150%', 'Capaian indikator melampaui 150% dari target baseline.', 'medium', ['max_achievement_pct' => 150], 'Klarifikasi apakah target awal terlalu rendah atau terdapat kesalahan input data.'],
            ['R-PRG-07', 'progul', 'Capaian Tanpa Bukti', 'Capaian triwulanan diajukan tanpa lampiran dokumentasi/bukti.', 'high', [], 'Tolak persetujuan capaian sampai OPD melengkapi dokumentasi pendukung.'],
            ['R-PRG-08', 'progul', 'Lonjakan Capaian Tidak Wajar', 'Capaian naik lebih dari 50 poin dibanding triwulan sebelumnya.', 'medium', ['max_jump_pct' => 50], 'Masukkan indikator ke porsi risiko tinggi pada sampel kunjungan Tim Khusus.'],
            ['R-PRG-09', 'progul', 'Output Tercapai Tanpa Renaksi Selesai', 'Indikator Output diklaim tercapai namun Renaksi pendukung belum selesai.', 'high', [], 'Minta klarifikasi dasar perhitungan capaian Output oleh Kepala OPD.'],
            ['R-PRG-10', 'progul', 'Terlambat Lapor Triwulan', 'Batas input capaian triwulan (H+10) telah terlewati.', 'medium', ['deadline_days' => 10], 'Kirim pengingat ke Kepala OPD dan tandai status Belum Lapor pada dashboard.'],
            ['R-EVD-01', 'verification', 'Geotag Eviden Di Luar Radius', 'Koordinat EXIF/GPS foto melampaui radius toleransi dari lokasi kegiatan.', 'high', ['max_radius_meters' => 300], 'Tolak eviden dan minta operator mengunggah foto ulang langsung di lokasi kegiatan.'],
            ['R-EVD-02', 'verification', 'Timestamp Eviden Sebelum Mulai', 'Timestamp EXIF foto lebih lama dari tanggal mulai rencana aksi.', 'high', [], 'Tolak eviden karena berpotensi menggunakan foto lama sebelum kegiatan dimulai.'],
            ['R-EVD-03', 'verification', 'Duplikasi Foto Eviden', 'SHA-256 atau perceptual hash foto identik dengan eviden lain.', 'critical', [], 'Tolak eviden dan eskalasi segera ke Pimpinan / Tim Khusus / Inspektorat.'],
            ['R-EVD-04', 'verification', 'Unggah Massal Menjelang Tenggat', 'Lebih dari 70% eviden periode diunggah dalam 3 hari terakhir sebelum tenggat.', 'medium', ['bulk_pct' => 70, 'days' => 3], 'Prioritaskan kegiatan ini pada sampel kunjungan lapangan triwulanan.'],
            ['R-EVD-05', 'verification', 'Klaim 100% Tanpa Foto After/BAST', 'Progres dilaporkan 100% tanpa foto after atau dokumen BAST.', 'high', [], 'Tahan status di Dilaporkan hingga foto after dan BAST dilengkapi.'],
            ['R-OUT-01', 'progul', 'Outcome Stagnan', 'Output tercapai namun indikator Outcome stagnan selama >= 2 periode.', 'medium', ['stagnant_periods' => 2], 'Lakukan evaluasi desain program dan ketepatan sasaran bersama Bappeda.'],
            ['R-IMP-01', 'issue', 'Lonjakan Pengaduan Terkait Progul', 'Jumlah pengaduan publik terkait Progul naik melebihi 30% dibanding periode lalu.', 'medium', ['spike_pct' => 30], 'Lakukan telaah kualitas pelaksanaan Progul di lapangan.'],
            ['R-IMP-02', 'issue', 'Aduan Di Lokasi Progul Selesai', 'Terdapat aduan warga pada radius lokasi Renaksi yang diklaim selesai 100%.', 'high', ['radius_meters' => 500], 'Jadwalkan verifikasi dinamis Tim Khusus ke lokasi aduan terkait.'],
            ['R-OPD-01', 'agency_performance', 'Serapan Anggaran Di Bawah Kurva', 'Realisasi keuangan OPD tertinggal > 15 poin dari rencana triwulan.', 'medium', ['max_lag_pct' => 15], 'Dorong percepatan proses pengadaan dan pencairan kegiatan prioritas OPD.'],
            ['R-OPD-02', 'agency_performance', 'Serapan Keuangan Melampaui Fisik', 'Realisasi keuangan melampaui progres fisik lebih dari 25 poin.', 'high', ['max_fin_phys_gap' => 25], 'Audit progres fisik sub kegiatan (indikasi pembayaran mendahului progres pekerjaan).'],
            ['R-OPD-03', 'agency_performance', 'Indikator 100% Belum Terverifikasi', 'Capaian e-Kinerja 100% sementara sub kegiatan pendukung belum terverifikasi.', 'medium', [], 'Minta klarifikasi dasar pengukuran capaian indikator dari Kepala OPD.'],
            ['R-OPD-04', 'agency_performance', 'Pelanggaran SLA / Aduan Layanan Tinggi', 'Rata-rata waktu layanan melampaui SLA/SPM atau aduan melebihi ambang.', 'medium', ['max_monthly_complaints' => 15], 'Evaluasi SOP layanan publik dan jadwalkan uji petik loket oleh Tim Khusus.'],
            ['R-ISU-01', 'issue', 'Aduan Melewati SLA Tindak Lanjut', 'Pengaduan SP4N-LAPOR/OPD belum diselesaikan melewati batas SLA.', 'high', [], 'Kirim teguran percepatan tindak lanjut kepada OPD tujuan.'],
            ['R-ISU-02', 'issue', 'Hotspot Pengaduan Wilayah', 'Terdapat >= 5 aduan sejenis dalam radius 500 m dalam 7 hari.', 'medium', ['min_count' => 5, 'radius_meters' => 500, 'days' => 7], 'Tetapkan sebagai Hotspot Isu dan tugaskan OPD terkait untuk penanganan cepat.'],
            ['R-ISU-03', 'issue', 'Aduan Selesai Muncul Berulang', 'Aduan yang ditutup muncul kembali di lokasi dan kategori sama dalam 30 hari.', 'medium', ['reopen_days' => 30], 'Validasi kualitas penyelesaian tindak lanjut OPD oleh Tim Khusus.'],
            ['R-GIS-01', 'gis', 'Ketimpangan ZNT vs Objek Pajak', 'Objek pajak di Zona Nilai Tanah tinggi memiliki nilai pajak di bawah rasio wajar.', 'low', ['min_ratio' => 0.6], 'Bapenda melakukan pemutakhiran NJOP dan pendataan ulang objek pajak.'],
            ['R-GIS-02', 'gis', 'Setoran Parkir Di Bawah Potensi', 'Realisasi retribusi kantong parkir di bawah ambang estimasi kapasitas.', 'medium', ['min_realization_pct' => 65], 'Dishub melakukan evaluasi pengelolaan dan pengawasan titik parkir terkait.'],
            ['R-GIS-03', 'gis', 'Renaksi/Aset Di Zona Rawan Bencana', 'Lokasi Renaksi Progul atau aset tanah berada pada kawasan rawan bencana tinggi.', 'medium', [], 'Koordinasi dengan BPBD untuk kajian mitigasi risiko teknis sebelum konstruksi.'],
            ['R-ORG-01', 'organization', 'Jabatan PIC Kosong / Plt Terlalu Lama', 'Jabatan penanggung jawab kosong atau dijabat Plt lebih dari 90 hari.', 'medium', ['max_plt_days' => 90], 'BKPSDM menyiapkan pengisian jabatan definitif untuk menjaga akuntabilitas.'],
            ['R-DAT-01', 'ingest', 'Sumber Data Melewati SLA Kesegaran', 'Sumber API/import melewati batas waktu sinkronisasi.', 'medium', [], 'Diskominfo cek konektor/ingatkan OPD; tampilkan label Data Tertunda di dashboard.'],
            ['R-DAT-02', 'ingest', 'Perubahan Data Periode Tertutup', 'Angka pada periode yang telah dibekukan berubah di sumber data.', 'high', [], 'Tampilkan riwayat perubahan snapshot dan minta klarifikasi resmi dari OPD.'],
        ];

        foreach ($rules as [$code, $module, $name, $desc, $severity, $thresholds, $template]) {
            RuleDefinition::query()->updateOrCreate(
                ['code' => $code],
                [
                    'module' => $module,
                    'name' => $name,
                    'description' => $desc,
                    'severity' => $severity,
                    'is_active' => true,
                    'is_shadow_mode' => false,
                    'thresholds' => $thresholds,
                    'recommendation_template' => $template,
                ]
            );
        }
    }
}
