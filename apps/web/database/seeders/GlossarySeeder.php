<?php

namespace Database\Seeders;

use App\Models\GlossaryTerm;
use Illuminate\Database\Seeder;

/**
 * Glosarium istilah Brida dan Pemkot Makassar (C6, KF-13). Dikirim ke layanan AI pada setiap
 * job dan dipakai tahap clean untuk koreksi ejaan istilah (bukan prompt ASR, tanpa menambah fakta).
 *
 * Sumber (riset 4 Des 2026): situs SIGAP Brida, paparan pembentukan Brida (Permendagri 7/2023,
 * Perwali 52/2024), Perda Kota Makassar 8/2023 (perangkat daerah), Pedoman IGA 2026, daftar
 * kecamatan Kota Makassar. Tanpa nama orang.
 *
 * Diuji pada transkrip nyata dan kalimat jebakan dengan ambang fuzzy tahap clean (90):
 * "Perda" dikeluarkan karena mengubah "per dua tahun" menjadi "Perda tahun", dan "Lontara+"
 * karena mengubah kata "lontara" (aksara). Istilah yang sudah ada tidak ditimpa.
 */
class GlossarySeeder extends Seeder
{
    /** @var list<array{0: string, 1: string}> */
    public const TERMS = [
        ['Brida', 'Badan Riset dan Inovasi Daerah Kota Makassar (ditulis juga BRIDA)'],
        ['Balitbangda', 'Badan Penelitian dan Pengembangan Daerah, nama lama Brida'],
        ['Kelompok Jabatan Fungsional', 'Kelompok JF; pengganti bidang di Brida'],
        ['Subbagian Umum dan Kepegawaian', 'Subbagian di Sekretariat Brida'],
        ['Pemkot Makassar', 'Pemerintah Kota Makassar'],
        ['Sekretariat Daerah', 'Setda; dipimpin Sekretaris Daerah'],
        ['Sekretariat DPRD', 'Setwan; sekretariat dewan'],
        ['DPRD', 'Dewan Perwakilan Rakyat Daerah'],
        ['Inspektorat', 'Inspektorat Daerah, pengawas internal Pemkot'],
        ['Bappeda', 'Badan Perencanaan Pembangunan Daerah'],
        ['BPKAD', 'Badan Pengelolaan Keuangan dan Aset Daerah'],
        ['Bapenda', 'Badan Pendapatan Daerah'],
        ['BKPSDMD', 'Badan Kepegawaian dan Pengembangan Sumber Daya Manusia Daerah'],
        ['BPBD', 'Badan Penanggulangan Bencana Daerah'],
        ['Diskominfo', 'Dinas Komunikasi dan Informatika'],
        ['DPMPTSP', 'Dinas Penanaman Modal dan Pelayanan Terpadu Satu Pintu'],
        ['Disdukcapil', 'Dinas Kependudukan dan Pencatatan Sipil'],
        ['Satpol PP', 'Satuan Polisi Pamong Praja'],
        ['DP3A', 'Dinas Pemberdayaan Perempuan dan Perlindungan Anak'],
        ['Disperkim', 'Dinas Perumahan dan Kawasan Permukiman'],
        ['Bappelitbangda', 'Badan Perencanaan Pembangunan, Penelitian dan Pengembangan Daerah Provinsi Sulsel'],
        ['Pemprov Sulsel', 'Pemerintah Provinsi Sulawesi Selatan'],
        ['BRIN', 'Badan Riset dan Inovasi Nasional'],
        ['BSKDN', 'Badan Strategi Kebijakan Dalam Negeri Kemendagri, penilai IID dan IGA'],
        ['Kemendagri', 'Kementerian Dalam Negeri'],
        ['KemenPAN-RB', 'Kementerian Pendayagunaan Aparatur Negara dan Reformasi Birokrasi'],
        ['Ombudsman', 'Ombudsman Republik Indonesia'],
        ['BAPPERIDA', 'Badan Perencanaan, Riset, dan Inovasi Daerah (Permendagri 7/2023)'],
        ['Unhas', 'Universitas Hasanuddin'],
        ['Universitas Hasanuddin', 'Unhas'],
        ['UNM', 'Universitas Negeri Makassar'],
        ['UIN Alauddin', 'Universitas Islam Negeri Alauddin Makassar'],
        ['Unismuh', 'Universitas Muhammadiyah Makassar'],
        ['Politeknik Negeri Ujung Pandang', 'PNUP'],
        ['RPJPD', 'Rencana Pembangunan Jangka Panjang Daerah'],
        ['RPJMD', 'Rencana Pembangunan Jangka Menengah Daerah'],
        ['Renstra', 'Rencana Strategis perangkat daerah (5 tahun)'],
        ['Renja', 'Rencana Kerja perangkat daerah (tahunan)'],
        ['RKPD', 'Rencana Kerja Pemerintah Daerah'],
        ['Musrenbang', 'Musyawarah Perencanaan Pembangunan'],
        ['KUA-PPAS', 'Kebijakan Umum Anggaran dan Prioritas Plafon Anggaran Sementara'],
        ['APBD', 'Anggaran Pendapatan dan Belanja Daerah'],
        ['TAPD', 'Tim Anggaran Pemerintah Daerah'],
        ['DPA', 'Dokumen Pelaksanaan Anggaran'],
        ['SPJ', 'Surat Pertanggungjawaban'],
        ['PPTK', 'Pejabat Pelaksana Teknis Kegiatan'],
        ['SIPD', 'Sistem Informasi Pemerintahan Daerah (Kemendagri)'],
        ['SAKIP', 'Sistem Akuntabilitas Kinerja Instansi Pemerintah'],
        ['LKjIP', 'Laporan Kinerja Instansi Pemerintah'],
        ['LPPD', 'Laporan Penyelenggaraan Pemerintahan Daerah'],
        ['LKPJ', 'Laporan Keterangan Pertanggungjawaban kepala daerah'],
        ['SPBE', 'Sistem Pemerintahan Berbasis Elektronik'],
        ['Satu Data Indonesia', 'Kebijakan tata kelola data pemerintah (Perpres 39/2019)'],
        ['Reformasi Birokrasi', 'RB'],
        ['Ranperda', 'Rancangan Peraturan Daerah'],
        ['Perwali', 'Peraturan Wali Kota'],
        ['Permendagri', 'Peraturan Menteri Dalam Negeri'],
        ['SOTK', 'Susunan Organisasi dan Tata Kerja'],
        ['ASN', 'Aparatur Sipil Negara'],
        ['PPID', 'Pejabat Pengelola Informasi dan Dokumentasi'],
        ['Inovasi Daerah', 'Pembaharuan penyelenggaraan pemerintahan daerah (PP 38/2017)'],
        ['Indeks Inovasi Daerah', 'IID; penilaian tahunan Kemendagri'],
        ['Innovative Government Award', 'IGA; penghargaan inovasi daerah Kemendagri'],
        ['Terinovatif', 'Predikat tertinggi Indeks Inovasi Daerah'],
        ['KIPP', 'Kompetisi Inovasi Pelayanan Publik (KemenPAN-RB)'],
        ['SINOVIK', 'Sistem Informasi Inovasi Pelayanan Publik'],
        ['JIPP', 'Jaringan Inovasi Pelayanan Publik'],
        ['IDSD', 'Indeks Daya Saing Daerah (BRIN)'],
        ['naskah akademik', 'Naskah dasar penyusunan Perda atau Perwali'],
        ['policy brief', 'Ringkasan rekomendasi kebijakan'],
        ['FGD', 'Focus Group Discussion; diskusi kelompok terpumpun'],
        ['Kekayaan Intelektual', 'KI; istilah lama HKI atau HAKI'],
        ['kelitbangan', 'Kegiatan penelitian dan pengembangan'],
        ['hilirisasi riset', 'Pemanfaatan hasil riset ke penerapan'],
        ['Litbangjirap', 'Penelitian, pengembangan, pengkajian, dan penerapan'],
        ['SIGAP Notulensi', 'Modul notula rapat di SIGAP'],
        ['SIGAP Daftar Hadir', 'Modul daftar hadir via QR di SIGAP'],
        ['SIGAP Agenda', 'Modul agenda kegiatan di SIGAP'],
        ['SIGAP Riset', 'Pangkalan data riset, naskah akademik, policy brief'],
        ['SIGAP Inovasi', 'Basis data inovasi daerah OPD Pemkot Makassar'],
        ['Innovative Mayor Award', 'Kompetisi inovasi masyarakat (SIGAP IMA)'],
        ['Inkubatorma', 'Layanan inkubasi bisnis rintisan Brida Makassar'],
        ['Biringkanaya', 'Kecamatan di Kota Makassar'],
        ['Bontoala', 'Kecamatan di Kota Makassar'],
        ['Kepulauan Sangkarrang', 'Kecamatan di Kota Makassar'],
        ['Makassar', 'Kota Makassar; juga nama kecamatan'],
        ['Mamajang', 'Kecamatan di Kota Makassar'],
        ['Manggala', 'Kecamatan di Kota Makassar'],
        ['Mariso', 'Kecamatan di Kota Makassar'],
        ['Panakkukang', 'Kecamatan di Kota Makassar'],
        ['Rappocini', 'Kecamatan di Kota Makassar'],
        ['Tallo', 'Kecamatan di Kota Makassar'],
        ['Tamalanrea', 'Kecamatan di Kota Makassar'],
        ['Tamalate', 'Kecamatan di Kota Makassar'],
        ['Ujung Pandang', 'Kecamatan di Kota Makassar'],
        ['Ujung Tanah', 'Kecamatan di Kota Makassar'],
        ['Wajo', 'Kecamatan di Kota Makassar'],
        ['Wali Kota', 'Kepala daerah kota; ditulis dua kata'],
        ['Wakil Wali Kota', 'Wakil kepala daerah kota'],
        ['Sekretaris Daerah', 'Sekda'],
        ['Staf Ahli Wali Kota', 'Jabatan pimpinan tinggi pratama'],
        ['Kepala Badan', 'Kaban; di Brida disebut Kepala Brida'],
        ['Sekretaris Badan', 'Sekban'],
        ['Kepala Subbagian', 'Kasubbag'],
        ['Pejabat Fungsional', 'Pemangku jabatan fungsional'],
    ];

    public function run(): void
    {
        foreach (self::TERMS as [$term, $note]) {
            GlossaryTerm::query()->firstOrCreate(['term' => $term], ['note' => $note]);
        }
    }
}
