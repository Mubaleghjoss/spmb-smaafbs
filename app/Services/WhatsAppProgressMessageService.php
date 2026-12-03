<?php

namespace App\Services;

use App\Models\Peserta;
use Carbon\Carbon;

class WhatsAppProgressMessageService
{
    private const LABELS = [
        1 => 'Pendaftaran',
        2 => 'Pengisian Formulir',
        3 => 'Pembayaran Formulir',
        4 => 'Tes Online',
        5 => 'Wawancara Online',
        6 => 'Pelunasan Tahap Pertama',
        7 => 'Pengumuman Kelulusan',
    ];

    private const INSTRUCTIONS = [
        1 => ['Membuat akun peserta', 'Mengisi data awal', 'Memastikan nomor telepon/WhatsApp aktif'],
        2 => ['Melengkapi data peserta dan orang tua', 'Melengkapi data sekolah dan domisili', 'Mengunggah berkas yang diminta', 'Memeriksa data sebelum dikirim'],
        3 => ['Melakukan pembayaran sesuai ketentuan', 'Menyimpan bukti pembayaran', 'Mengunggah bukti pembayaran jika diminta'],
        4 => ['Menyelesaikan seluruh tes online', 'Memeriksa apakah masih ada tes bertuliskan Kerjakan Ulang', 'Mengulang tes yang belum selesai atau belum memenuhi ketentuan'],
        5 => ['Melengkapi Form Orang Tua dan Form Siswa', 'Melengkapi Surat Pernyataan Siswa dan Orang Tua', 'Menyelesaikan Tes Pegon', 'Mengunggah rekaman bacaan Al-Qur\'an'],
        6 => ['Melakukan pembayaran pelunasan tahap pertama', 'Menyimpan dan mengunggah bukti pembayaran jika diminta'],
        7 => ['Memeriksa pengumuman kelulusan', 'Membaca arahan daftar ulang atau persiapan masuk sekolah'],
    ];

    public function __construct(private JadwalAlurService $jadwalAlur) {}

    public function buildMessage(Peserta $peserta): string
    {
        $tahapSaatIni = (int) ($peserta->tahapanSpmb?->tahap_saat_ini ?? 1);
        $jadwal = $peserta->tahun_ajaran_id
            ? $this->jadwalAlur->jadwalGelombang($peserta->tahun_ajaran_id, $peserta->gelombang_pendaftaran_id)
            : [];
        $gelombang = trim((string) ($peserta->gelombangPendaftaran?->nama ?? '')) ?: 'Belum ditentukan';
        $lines = [
            "Assalamu'alaikum warahmatullahi wabarakatuh.",
            '',
            'Yth. Bapak/Ibu,',
            '',
            'Berikut informasi proses SPMB calon peserta didik:',
            'Nama peserta: ' . $peserta->nama,
            'Nomor pendaftaran: ' . $peserta->nomor_pendaftaran,
            'Gelombang: ' . $gelombang,
            '',
            'TAHAP SAAT INI',
            'Tahap ' . $tahapSaatIni . ' — ' . (self::LABELS[$tahapSaatIni] ?? 'Proses SPMB'),
        ];

        foreach (self::INSTRUCTIONS[$tahapSaatIni] ?? [] as $instruction) {
            $lines[] = '• ' . $instruction;
        }

        $deadline = $this->scheduleLabel($jadwal[$tahapSaatIni] ?? null);
        $lines[] = '';
        $lines[] = $deadline === null
            ? 'Batas waktu: Jadwal belum ditentukan oleh panitia.'
            : 'Batas waktu: ' . $deadline;

        $nextStages = range(min(7, $tahapSaatIni + 1), 7);
        if ($nextStages !== []) {
            $lines[] = '';
            $lines[] = 'TIMELINE TAHAP BERIKUTNYA';
            foreach ($nextStages as $tahap) {
                $label = '• Tahap ' . $tahap . ' — ' . self::LABELS[$tahap];
                $schedule = $this->scheduleLabel($jadwal[$tahap] ?? null);
                $lines[] = $label;
                $lines[] = '  ' . ($schedule ?? 'Jadwal belum ditentukan oleh panitia.');
            }
        }

        $lines = array_merge($lines, [
            '',
            'Mohon menyelesaikan setiap tahap sesuai urutan dan tidak menunggu sampai mendekati batas waktu.',
            'Silakan membuka dashboard peserta untuk melanjutkan proses pendaftaran:',
            'https://seleksi.smaafbs.sch.id/peserta/login',
            '',
            'Apabila ada kendala, silakan menghubungi Tim SPMB.',
            '',
            'Wassalamu’alaikum warahmatullahi wabarakatuh.',
        ]);

        return implode("\n", $lines);
    }

    private function scheduleLabel(?array $schedule): ?string
    {
        if (! $schedule) {
            return null;
        }

        $start = $this->dateTime($schedule['tanggal_buka'] ?? null, $schedule['waktu_mulai'] ?? null, false);
        $end = $this->dateTime($schedule['tanggal_tutup'] ?? null, $schedule['waktu_selesai'] ?? null, true);
        if (! $start && ! $end) {
            return null;
        }

        if ($start && $end) {
            return $this->formatDateTime($start) . ' s.d. ' . $this->formatDateTime($end);
        }

        return $start
            ? 'Mulai ' . $this->formatDateTime($start)
            : 'Sampai ' . $this->formatDateTime($end);
    }

    private function dateTime(?string $date, ?string $time, bool $endOfDay): ?Carbon
    {
        if (! $date) {
            return null;
        }

        return Carbon::parse($date . ' ' . ($time ?: ($endOfDay ? '23:59:59' : '00:00:00')));
    }

    private function formatDateTime(Carbon $date): string
    {
        $days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $months = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        return $days[$date->dayOfWeek] . ', ' . $date->day . ' ' . $months[$date->month] . ' ' . $date->year
            . ($date->format('H:i') !== '00:00' && $date->format('H:i') !== '23:59' ? ' pukul ' . $date->format('H.i') . ' WIB' : '');
    }
}
