@extends('layouts.peserta')

@section('title', 'Dashboard SPMB')

@section('content')
<style>
    /* Cegah dashboard melebar di HP: kolom teks harus boleh menyusut & membungkus */
    .tahapan-list .list-group-item { overflow: hidden; }
    .tahapan-list .flex-grow-1 { min-width: 0; }               /* wajib agar flex child bisa menyusut */
    .tahapan-list .flex-grow-1 > .d-flex { min-width: 0; flex-wrap: wrap; row-gap: .5rem; }
    .tahapan-list .flex-grow-1 > .d-flex > div:first-child { min-width: 0; flex: 1 1 auto; }
    .tahapan-list .flex-shrink-0.ms-3 { margin-left: .75rem !important; }
    /* teks panjang (nomor, catatan, nama tes) tidak memaksa lebar */
    .tahapan-list h6, .tahapan-list p, .tahapan-list .alert, .tahapan-list small, .tahapan-list code {
        overflow-wrap: anywhere; word-break: break-word;
    }
    .tahapan-list .alert { max-width: 100%; }
    /* tombol Kabari boleh turun baris rapi, tidak melebar */
    .tahapan-list .btn { max-width: 100%; white-space: normal; }
    @media (max-width: 575.98px) {
        /* di HP: aksi pindah ke bawah teks, bukan mendorong ke samping */
        .tahapan-list .flex-grow-1 > .d-flex { flex-direction: column; }
        .tahapan-list .flex-shrink-0.ms-3 { margin-left: 0 !important; margin-top: .5rem; }
    }
</style>
<div class="container py-4">
    <div class="row mb-4">
        <div class="col">
            <h4 class="fw-bold">Dashboard SPMB</h4>
            <p class="text-muted">Selamat datang, {{ $peserta->nama }}</p>
        </div>
    </div>

    {{-- Kartu selamat datang & kredensial akun (khusus setelah daftar berhasil) --}}
    @if(session('pendaftaran_berhasil'))
    <div class="card border-0 shadow-sm mb-4 border-start border-4 border-success">
        <div class="card-body">
            <div class="d-flex align-items-start gap-2 mb-2">
                <i class="bi bi-check-circle-fill text-success fs-4"></i>
                <div>
                    <h5 class="mb-1">Pendaftaran Berhasil!</h5>
                    <p class="text-muted small mb-0">Simpan info akun di bawah ini. Anda otomatis sudah masuk ke dashboard.</p>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Informasi biaya tersedia setelah peserta memilih nama daerah. --}}
    @if($rincianBiaya['lengkap'])
        @php
            $urlGambarBiaya = null;
            if ($rincianBiaya['gambar']) {
                $urlGambarBiaya = str_starts_with($rincianBiaya['gambar'], 'biaya-spmb/')
                    ? Storage::url($rincianBiaya['gambar'])
                    : asset($rincianBiaya['gambar']);
            }
        @endphp
        <div class="card border-0 shadow-sm mb-4 border-start border-4 border-warning">
            <div class="card-header bg-warning bg-opacity-25">
                <button class="btn btn-link text-dark text-decoration-none w-100 text-start p-0 d-flex align-items-center justify-content-between"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#informasi-biaya-spmb"
                        aria-expanded="false"
                        aria-controls="informasi-biaya-spmb">
                    <strong><i class="bi bi-cash-stack me-2"></i>Informasi Biaya SPMB</strong>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
            <div class="card-body collapse" id="informasi-biaya-spmb">
                <div class="row align-items-center g-3">
                    <div class="col-md-5">
                        <div class="small text-muted">Biaya formulir (Tahap 3)</div>
                        <div class="fs-4 fw-bold text-success">Rp {{ number_format($rincianBiaya['formulir'], 0, ',', '.') }}</div>
                        <div class="small text-muted mt-2">Total biaya</div>
                        <div class="fs-5 fw-bold">Rp {{ number_format($rincianBiaya['total'], 0, ',', '.') }}</div>
                    </div>
                    @if($urlGambarBiaya)
                        <div class="col-md-7 text-center">
                            <a href="{{ $urlGambarBiaya }}" target="_blank" rel="noopener">
                                <img src="{{ $urlGambarBiaya }}" alt="Rincian biaya SPMB" class="img-fluid rounded border" style="max-height: 420px;">
                            </a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @else
        <div class="alert alert-warning border-0 shadow-sm mb-4">
            <i class="bi bi-geo-alt me-1"></i><strong>Informasi biaya belum dapat ditampilkan.</strong>
            Pilih nama daerah pada formulir agar rincian biaya dapat ditampilkan.
            <a href="{{ route('peserta.formulir.isi') }}" class="alert-link">Isi formulir</a>
        </div>
    @endif

    {{-- Kartu Akun Saya: kredensial tidak pernah ditampilkan atau disalin. --}}
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header bg-white d-flex align-items-center gap-2">
            <button class="btn btn-link text-dark text-decoration-none w-100 text-start p-0 d-flex align-items-center justify-content-between"
                    type="button"
                    data-bs-toggle="collapse"
                    data-bs-target="#akun-saya"
                    aria-expanded="false"
                    aria-controls="akun-saya">
                <span><i class="bi bi-key-fill text-success me-2"></i><strong>Akun Saya</strong></span>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
        </div>
        <div class="card-body collapse" id="akun-saya">
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0 ps-3">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif
            <div class="row g-3">
                <div class="col-12 col-lg-5">
                    <div class="text-muted small">Username & Password</div>
                    <div class="fw-bold">Username: {{ $peserta->telepon }}</div>
                    <div class="text-muted small">Password: tidak ditampilkan demi keamanan.</div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <a class="btn btn-outline-success btn-sm" href="#ubah-username">Ubah Username</a>
                        <a class="btn btn-outline-success btn-sm" href="#ubah-password">Ubah Password</a>
                    </div>
                </div>
                <div class="col-12 col-lg-7">
                    <div class="border rounded-3 p-3 h-100 bg-light">
                        <div class="fw-semibold mb-2">Ubah Username</div>
                        <form method="POST" action="{{ route('peserta.akun.username') }}" id="ubah-username">
                            @csrf
                            <label class="form-label small" for="username">Username baru (nomor HP)</label>
                            <input class="form-control mb-2" id="username" name="username" inputmode="tel" autocomplete="username" maxlength="20" required>
                            <label class="form-label small" for="current_password_username">Password saat ini</label>
                            <input class="form-control mb-2" id="current_password_username" name="current_password" type="password" autocomplete="current-password" required>
                            <button class="btn btn-success btn-sm" type="submit">Simpan Username</button>
                        </form>
                        <hr>
                        <div class="fw-semibold mb-2" id="ubah-password">Ubah Password</div>
                        <form method="POST" action="{{ route('peserta.akun.password') }}">
                            @csrf
                            <label class="form-label small" for="current_password">Password saat ini</label>
                            <input class="form-control mb-2" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                            <label class="form-label small" for="password">Password baru</label>
                            <input class="form-control mb-2" id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
                            <div class="form-text mb-2">Minimal 12 karakter, huruf besar-kecil, angka, dan simbol.</div>
                            <label class="form-label small" for="password_confirmation">Konfirmasi password baru</label>
                            <input class="form-control mb-2" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
                            <button class="btn btn-success btn-sm" type="submit">Simpan Password</button>
                        </form>
                    </div>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <div class="text-muted small">No Pendaftaran</div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="fw-bold text-success">{{ $peserta->nomor_pendaftaran }}</span>
                        <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1"
                                onclick="salinTeks('{{ $peserta->nomor_pendaftaran }}', this)" title="Salin">
                            <i class="bi bi-clipboard"></i>
                        </button>
                    </div>
                    <div class="text-muted" style="font-size:.75rem">Dipakai admin untuk token tes online</div>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <div class="text-muted small">Jalur Pendaftaran</div>
                    <span class="badge bg-{{ $peserta->jenis_pendaftaran === \App\Models\Peserta::JENIS_PINDAHAN ? 'primary' : 'success' }}">
                        {{ $peserta->jenis_pendaftaran_label }}
                    </span>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <div class="text-muted small">Tahun Ajaran</div>
                    <div class="fw-bold">{{ $peserta->tahunAjaran?->nama ?? '-' }}</div>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <div class="text-muted small">Tahap Saat Ini</div>
                    <div class="fw-bold">Tahap {{ $tahapan->tahap_saat_ini ?? 1 }} dari 7</div>
                </div>
                <div class="col-sm-6 col-lg-2">
                    <div class="text-muted small">Status Kuota</div>
                    <span class="badge bg-{{ $peserta->status_kuota_badge }}">{{ $peserta->status_kuota_label }}</span>
                </div>
            </div>
            <div class="alert alert-light border mt-3 mb-0 small">
                <i class="bi bi-info-circle me-1 text-success"></i>
                Login berikutnya gunakan username dan password yang Anda tetapkan. Password tidak pernah ditampilkan di halaman ini.
                Untuk <strong>tes online</strong>, gunakan token yang disiapkan admin.
            </div>
        </div>
    </div>

    {{-- Status kuota pendaftaran dan tindakan berikutnya untuk kedua jalur. --}}
    @php
        $sk = $peserta->status_kuota;
        $jalurPindahan = $peserta->jenis_pendaftaran === \App\Models\Peserta::JENIS_PINDAHAN;
        $pembayaranFormulir = $peserta->pembayaran->firstWhere('jenis', 'formulir');
        $pembayaranPelunasan = $peserta->pembayaran->firstWhere('jenis', 'pertama');
        $buktiFormulirTerkirim = $pembayaranFormulir
            && filled($pembayaranFormulir->bukti_file)
            && $pembayaranFormulir->status !== 'ditolak';
        $statusPembayaranFormulir = $pembayaranFormulir?->status;
        [$alasanBelumLengkap, $saranStatus, $aksiStatusUrl, $aksiStatusLabel] = match (true) {
            ($alurBayarDulu ?? false) && !($pembayaranFormulir?->status === 'terverifikasi') => [
                'Pembayaran formulir belum terverifikasi',
                $pembayaranFormulir ? 'Bukti pembayaran sedang menunggu verifikasi panitia.' : 'Upload bukti pembayaran formulir terlebih dahulu. Setelah terverifikasi, formulir lengkap akan terbuka.',
                $pembayaranFormulir ? route('peserta.pembayaran.status-formulir') : route('peserta.pembayaran.formulir'),
                $pembayaranFormulir ? 'Lihat Status Pembayaran' : 'Bayar Formulir',
            ],
            !($tahapan->tahap_1_selesai ?? false) => [
                'Tahap 1 belum selesai',
                'Lengkapi data awal pendaftaran terlebih dahulu agar formulir biodata dapat dibuka.',
                route('peserta.dashboard'),
                'Lihat Tahap Pendaftaran',
            ],
            !($tahapan->tahap_2_selesai ?? false) => [
                'Tahap 2 belum selesai',
                'Lengkapi dan kirim formulir biodata beserta berkas wajib agar pembayaran formulir dapat dibuka.',
                route('peserta.formulir.isi'),
                'Lengkapi Formulir',
            ],
            default => [
                'Tahap 3 belum selesai',
                $buktiFormulirTerkirim
                    ? 'Bukti pembayaran formulir sudah diterima sistem dan sedang menunggu verifikasi panitia.'
                    : 'Transfer biaya formulir sesuai tagihan lalu unggah bukti pembayaran formulir.',
                $buktiFormulirTerkirim
                    ? route('peserta.pembayaran.status-formulir')
                    : route('peserta.pembayaran.formulir'),
                $buktiFormulirTerkirim && $statusPembayaranFormulir === 'menunggu'
                    ? 'Menunggu Verifikasi'
                    : ($buktiFormulirTerkirim ? 'Lihat Status Pembayaran' : 'Upload Bukti Pembayaran'),
            ],
        };
    @endphp
    @if(($alurBayarDulu ?? false) && !($pembayaranFormulir?->status === 'terverifikasi'))
        <div class="alert alert-warning border-0 shadow-sm mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <strong><i class="bi bi-credit-card me-1"></i>Bayar Formulir Terlebih Dahulu</strong>
                <span class="d-block small">Akun Anda sudah aktif. Setelah bukti pembayaran diverifikasi panitia, formulir lengkap akan terbuka dan data kelompok/desa/daerah awal akan tetap terisi otomatis.</span>
                @if($pembayaranFormulir?->status === 'menunggu')
                    <span class="badge bg-warning text-dark mt-2">Menunggu Verifikasi Pembayaran</span>
                @elseif($pembayaranFormulir?->status === 'ditolak')
                    <span class="badge bg-danger mt-2">Bukti Ditolak — Silakan Upload Ulang</span>
                @endif
            </div>
            <a href="{{ $pembayaranFormulir ? route('peserta.pembayaran.status-formulir') : route('peserta.pembayaran.formulir') }}" class="btn btn-warning text-dark">
                <i class="bi bi-arrow-right me-1"></i>{{ $pembayaranFormulir ? 'Lihat Status Pembayaran' : 'Bayar Formulir' }}
            </a>
        </div>
    @endif
    @if($sk === \App\Models\Peserta::STATUS_KUOTA_WAITING)
        <div class="alert alert-warning border-0 shadow-sm mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="badge bg-warning text-dark me-1">Waiting List #{{ $peserta->urutan_kuota }}</span>
                Bukti pembayaran formulir Anda sudah diterima sistem, tetapi kuota saat upload sudah penuh.
                Posisi waiting list akan diperbarui otomatis bila ada kursi yang dilepas. <strong>Tes online tetap menunggu verifikasi pembayaran panitia.</strong>
            </div>
            <button type="button" class="btn btn-sm btn-outline-dark"
                    data-bs-toggle="modal" data-bs-target="#modalPenjelasanKuota">
                <i class="bi bi-patch-question me-1"></i>Penjelasan Kuota
            </button>
        </div>
    @elseif($sk === \App\Models\Peserta::STATUS_KUOTA_BELUM_LENGKAP)
        <div class="alert alert-secondary border-0 shadow-sm mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <div class="mb-2">
                    <span class="badge bg-secondary me-1">Belum Lengkap</span>
                    <span class="badge bg-warning text-dark">{{ $alasanBelumLengkap }}</span>
                </div>
                @if($jalurPindahan)
                    <strong>Jalur Siswa Pindahan tidak memakai antrean kuota Siswa Baru.</strong>
                    Lengkapi tahapan yang masih terbuka agar proses pendaftaran dapat dilanjutkan.
                @else
                    Pendaftaran Anda <strong>belum berhasil mendapatkan kuota</strong> karena persyaratan belum lengkap.
                @endif
                <span class="d-block mt-1"><strong>Saran:</strong> {{ $saranStatus }}</span>
            </div>
            <a href="{{ $aksiStatusUrl }}" class="btn btn-sm btn-outline-dark">
                <i class="bi bi-arrow-right-circle me-1"></i>{{ $aksiStatusLabel }}
            </a>
        </div>
    @elseif($sk === \App\Models\Peserta::STATUS_KUOTA_DALAM)
        <div class="alert alert-success border-0 shadow-sm mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="badge bg-success me-1">Kuota Diamankan #{{ $peserta->urutan_kuota }}</span>
                Bukti pembayaran formulir Anda sudah diterima sistem dan urutan kuota telah diamankan berdasarkan waktu upload.
                <span class="d-block small">Tes online baru terbuka setelah panitia menyatakan bukti pembayaran valid. Ini bukan keputusan penerimaan; keputusan resmi hanya melalui SK Kelulusan.</span>
            </div>
            <button type="button" class="btn btn-sm btn-outline-success"
                    data-bs-toggle="modal" data-bs-target="#modalPenjelasanKuota">
                <i class="bi bi-patch-question me-1"></i>Penjelasan Kuota
            </button>
        </div>
    @endif
    
    @php
        $statusKelulusan = $tahapan->status_kelulusan ?? 'menunggu';
        $tahapSaatIni = $tahapan->tahap_saat_ini ?? 1;
    @endphp
    
    {{-- Banner Status Kelulusan --}}
    @if($tahapSaatIni >= 6 && ($tahap7Dibuka ?? false))
        @if($statusKelulusan === 'lulus' && ($tahapan->tahap_7_selesai ?? false))
        <div class="alert alert-success border-0 shadow-sm mb-4">
            <div class="d-flex align-items-center">
                <div class="flex-shrink-0 me-3">
                    <i class="bi bi-trophy text-success" style="font-size: 2.5rem;"></i>
                </div>
                <div class="flex-grow-1">
                    <h5 class="alert-heading mb-1">Selamat! Anda Dinyatakan LULUS</h5>
                    <p class="mb-0">Anda resmi diterima sebagai peserta didik baru. Klik tombol di samping untuk melihat detail.</p>
                </div>
                <div class="flex-shrink-0 ms-3">
                    <a href="{{ route('peserta.konfirmasi-diterima') }}" class="btn btn-success">
                        <i class="bi bi-arrow-right me-1"></i>Lihat Detail
                    </a>
                </div>
            </div>
        </div>
        @elseif($statusKelulusan === 'tidak_lulus')
        <div class="alert alert-danger border-0 shadow-sm mb-4">
            <div class="d-flex align-items-center">
                <div class="flex-shrink-0 me-3">
                    <i class="bi bi-x-circle text-danger" style="font-size: 2.5rem;"></i>
                </div>
                <div class="flex-grow-1">
                    <h5 class="alert-heading mb-1">Pengumuman Kelulusan</h5>
                    <p class="mb-0">Mohon maaf, Anda dinyatakan tidak lulus seleksi. Klik tombol di samping untuk melihat detail.</p>
                </div>
                <div class="flex-shrink-0 ms-3">
                    <a href="{{ route('peserta.konfirmasi-diterima') }}" class="btn btn-outline-danger">
                        <i class="bi bi-arrow-right me-1"></i>Lihat Detail
                    </a>
                </div>
            </div>
        </div>
        @elseif($tahapSaatIni == 7 && $statusKelulusan === 'menunggu')
        <div class="alert alert-warning border-0 shadow-sm mb-4">
            <div class="d-flex align-items-center">
                <div class="flex-shrink-0 me-3">
                    <i class="bi bi-hourglass-split text-warning" style="font-size: 2.5rem;"></i>
                </div>
                <div class="flex-grow-1">
                    <h5 class="alert-heading mb-1">Menunggu Pengumuman</h5>
                    <p class="mb-0">Hasil seleksi Anda sedang dalam proses verifikasi. Silakan tunggu pengumuman resmi.</p>
                </div>
                <div class="flex-shrink-0 ms-3">
                    <a href="{{ route('peserta.konfirmasi-diterima') }}" class="btn btn-outline-warning">
                        <i class="bi bi-arrow-right me-1"></i>Lihat Status
                    </a>
                </div>
            </div>
        </div>
        @endif
    @endif

    @if(($kelengkapanPascakelulusan['aktif'] ?? false) && ($tahap7Dibuka ?? false) && $statusKelulusan === 'lulus' && ($tahapan->tahap_7_selesai ?? false))
        <div class="card border-0 shadow-sm mb-4 border-start border-4 border-warning">
            <div class="card-header bg-warning bg-opacity-10 border-0">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div>
                        <h5 class="mb-1 text-warning-emphasis">
                            <i class="bi bi-exclamation-triangle me-2"></i>Data Masih Perlu Dilengkapi
                        </h5>
                        <p class="mb-0 text-muted small">
                            Anda sudah dinyatakan lulus, tetapi masih ada data tahap SPMB yang belum lengkap di sistem.
                        </p>
                    </div>
                    <span class="badge bg-warning text-dark">{{ $kelengkapanPascakelulusan['total'] }} perlu tindakan</span>
                </div>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    @foreach($kelengkapanPascakelulusan['items'] as $item)
                        <div class="col-md-6">
                            <div class="border rounded p-3 h-100">
                                <div class="d-flex gap-3">
                                    <div class="rounded-circle bg-{{ $item['level'] ?? 'warning' }} bg-opacity-10 text-{{ $item['level'] ?? 'warning' }} d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                                        <i class="bi bi-{{ $item['icon'] }}"></i>
                                    </div>
                                    <div class="flex-grow-1">
                                        <h6 class="mb-1">{{ $item['judul'] }}</h6>
                                        <p class="small text-muted mb-3">{{ $item['detail'] }}</p>
                                        <a href="{{ $item['route'] }}" class="btn btn-sm btn-{{ $item['level'] === 'danger' ? 'danger' : 'warning' }}">
                                            <i class="bi bi-arrow-right me-1"></i>{{ $item['aksi'] }}
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
    
    <!-- Progress Tahapan -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="bi bi-list-check me-2"></i>Progress Tahapan SPMB</h5>
        </div>
        <div class="card-body p-0">
            <div class="list-group list-group-flush tahapan-list">
                @foreach($statusTahapan as $nomor => $item)
                <div class="list-group-item py-3">
                    <div class="d-flex align-items-start">
                        <div class="flex-shrink-0 me-3">
                            @if($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'tidak_lulus')
                                {{-- Tahap 7 dengan status tidak lulus - warna merah --}}
                                <div class="rounded-circle bg-danger text-white d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                                    <i class="bi bi-x-lg fs-5"></i>
                                </div>
                            @elseif($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'lulus' && ($tahapan->tahap_7_selesai ?? false))
                                {{-- Tahap 7 dengan status lulus - warna hijau --}}
                                <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                                    <i class="bi bi-check-lg fs-5"></i>
                                </div>
                            @elseif($item['selesai'] && !($nomor == 7 && !($item['dibuka'] ?? false)))
                                <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                                    <i class="bi bi-check-lg fs-5"></i>
                                </div>
                            @elseif($item['dibuka'] && $nomor == ($tahapan->tahap_saat_ini ?? 1))
                                <div class="rounded-circle bg-warning text-dark d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                                    <span class="fw-bold">{{ $nomor }}</span>
                                </div>
                            @else
                                <div class="rounded-circle bg-secondary bg-opacity-25 text-muted d-flex align-items-center justify-content-center" style="width: 45px; height: 45px;">
                                    <span>{{ $nomor }}</span>
                                </div>
                            @endif
                        </div>
                        <div class="flex-grow-1">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    @if($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'tidak_lulus')
                                        {{-- Tahap 7 tidak lulus --}}
                                        <h6 class="mb-1 text-danger">
                                            <span class="stage-title-number">Tahap {{ $nomor }} — </span><i class="bi bi-{{ $item['icon'] }} me-2"></i>{{ $item['label'] }}
                                        </h6>
                                        <p class="text-danger small mb-2">Maaf, Anda belum diqodar menjadi peserta didik {{ $branding['nama_institusi'] ?? 'SMA Al Furqon Boarding School' }}</p>
                                    @elseif($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'lulus' && ($tahapan->tahap_7_selesai ?? false))
                                        {{-- Tahap 7 lulus --}}
                                        <h6 class="mb-1 text-success">
                                            <span class="stage-title-number">Tahap {{ $nomor }} — </span><i class="bi bi-{{ $item['icon'] }} me-2"></i>{{ $item['label'] }}
                                        </h6>
                                        <p class="text-success small mb-2">Selamat! Anda resmi menjadi peserta didik {{ $branding['nama_institusi'] ?? 'SMA Al Furqon Boarding School' }}</p>
                                    @else
                                        <h6 class="mb-1 {{ $item['selesai'] ? 'text-success' : '' }}">
                                            <span class="stage-title-number">Tahap {{ $nomor }} — </span><i class="bi bi-{{ $item['icon'] }} me-2"></i>{{ $item['label'] }}
                                        </h6>
                                        <p class="text-muted small mb-2">{{ $item['deskripsi'] ?? '' }}</p>
                                    @endif

                                    @if(!empty($item['jadwal_label']))
                                        <div class="alert alert-info py-2 px-3 mb-2 small">
                                            <i class="bi bi-calendar-event me-1"></i>{{ $item['jadwal_label'] }}
                                        </div>
                                    @endif

                                    {{-- Catatan/note dari admin untuk tahap ini (per periode) --}}
                                    @if(!empty($item['keterangan']) && !($nomor == 5 && stripos($item['keterangan'] ?? '', 'belum ada jadwal wawancara offline') !== false))
                                        <div class="alert alert-light border py-2 px-3 mb-2 small">
                                            <i class="bi bi-pin-angle me-1 text-success"></i>{{ $item['keterangan'] }}
                                        </div>
                                    @endif

                                    @if($nomor == 5 && ($item['metode_pelaksanaan'] ?? null) === 'online')
                                        @php
                                            $panduanOnline = $item['panduan_online'] ?: 'Wawancara Tahap 5 dilaksanakan secara online. Silakan lengkapi 6 langkah Tahap 5 pada halaman ini. Peserta tidak perlu menunggu jadwal wawancara offline, membawa dokumen fisik, atau hadir langsung.';
                                        @endphp
                                        <div class="alert alert-info border py-2 px-3 mb-2 small">
                                            <i class="bi bi-camera-video me-1"></i>
                                            {!! nl2br(e($panduanOnline)) !!}
                                        </div>
                                    @elseif($nomor == 5 && ($item['metode_pelaksanaan'] ?? null) === 'offline')
                                        <div class="alert alert-warning border py-2 px-3 mb-2 small">
                                            <i class="bi bi-geo-alt me-1"></i>
                                            Wawancara Tahap 5 dilaksanakan secara offline / tatap muka.
                                        </div>
                                    @endif
                                    
                                    @if($nomor == 3 && ($item['dibuka'] || $item['selesai']) && ($rincianBiaya['lengkap'] ?? false))
                                        <div class="alert alert-warning border mt-2 mb-0 py-2 px-3 small">
                                            <div class="fw-semibold mb-1"><i class="bi bi-bank me-1"></i>Pembayaran Biaya Formulir</div>
                                            <div>Bank: <strong>{{ $spmb['rekening_bank'] ?? '-' }}</strong> · No. Rekening: <code>{{ $spmb['nomor_rekening'] ?? '-' }}</code></div>
                                            <div>Atas nama: <strong>{{ $spmb['nama_rekening'] ?? '-' }}</strong> · Nominal: <strong class="text-success">Rp {{ number_format($rincianBiaya['formulir'], 0, ',', '.') }}</strong></div>
                                        </div>
                                    @endif

                                    @if($nomor == 6 && ($item['dibuka'] || $item['selesai']))
                                        @if($pembayaranPelunasan?->status === 'ditolak')
                                            <div class="alert alert-danger border mt-2 mb-0 py-2 px-3 small">
                                                <div class="fw-semibold mb-1"><i class="bi bi-x-circle me-1"></i>Bukti pembayaran pelunasan ditolak</div>
                                                <div>{{ $pembayaranPelunasan->catatan ?: 'Bukti pembayaran belum dapat diterima. Silakan upload ulang bukti yang benar.' }}</div>
                                                <a href="{{ route('peserta.pembayaran.pelunasan') }}" class="btn btn-sm btn-danger mt-2">
                                                    <i class="bi bi-upload me-1"></i>Upload Ulang Bukti
                                                </a>
                                            </div>
                                        @endif
                                        <div class="alert alert-info border mt-2 mb-0 py-2 px-3 small">
                                            <div class="fw-semibold mb-1"><i class="bi bi-bank me-1"></i>Pembayaran Pelunasan</div>
                                            <div>Bank: <strong>{{ $spmb['rekening_bank'] ?? '-' }}</strong> · No. Rekening: <code>{{ $spmb['nomor_rekening'] ?? '-' }}</code></div>
                                            <div>Atas nama: <strong>{{ $spmb['nama_rekening'] ?? '-' }}</strong></div>
                                            <div class="mt-1">Tagihan: <strong>Rp {{ number_format($ringkasanTahapEnam['tagihan'], 0, ',', '.') }}</strong> · Terverifikasi: Rp {{ number_format($ringkasanTahapEnam['terverifikasi'], 0, ',', '.') }} · Sisa: <strong class="text-danger">Rp {{ number_format($ringkasanTahapEnam['sisa'], 0, ',', '.') }}</strong></div>
                                        </div>
                                    @endif

                                    @if($nomor == 4 && !empty($tesTahap4Items ?? []))
                                        <div class="alert alert-info border mt-2 mb-0 py-2 px-3 small">
                                            <div class="fw-semibold mb-2">
                                                <i class="bi bi-list-check me-1"></i>Daftar tes Tahap 4
                                            </div>
                                            <div class="vstack gap-2">
                                                @foreach($tesTahap4Items as $tesTahap4Item)
                                                    @php
                                                        $ulang = ($tesTahap4Item['aksi'] ?? '') === 'Kerjakan Ulang';
                                                        $aktif = ($tesTahap4Item['aksi'] ?? '') === 'Lanjutkan Tes';
                                                        $lulus = in_array(($tesTahap4Item['aksi'] ?? ''), ['Lulus', 'Diloloskan Admin'], true);
                                                        $selesai = ($tesTahap4Item['aksi'] ?? '') === 'Selesai';
                                                    @endphp
                                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border rounded bg-white p-2">
                                                        <div>
                                                            <div class="fw-semibold">{{ $tesTahap4Item['judul'] }}</div>
                                                            <div class="text-muted">{{ $tesTahap4Item['detail'] }}</div>
                                                        </div>
                                                        <a href="{{ $tesTahap4Item['route'] }}" class="btn btn-sm {{ $lulus ? 'btn-success' : ($ulang ? 'btn-danger' : ($selesai ? 'btn-secondary' : 'btn-warning text-dark')) }}">
                                                            <i class="bi bi-{{ $lulus ? 'shield-check' : ($ulang ? 'arrow-repeat' : ($selesai ? 'check-circle' : ($aktif ? 'play-fill' : 'pencil-square'))) }} me-1"></i>{{ $tesTahap4Item['aksi'] }}
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif

                                    {{-- Info berkas belum lengkap untuk tahap 2 (Isi Formulir) --}}
                                    @if($nomor == 2 && $item['selesai'] && isset($berkasBelumLengkap) && $berkasBelumLengkap['count'] > 0)
                                        <div class="alert alert-warning py-2 px-3 mb-2 small">
                                            <i class="bi bi-exclamation-triangle me-1"></i>
                                            <strong>Perhatian:</strong> Ada {{ $berkasBelumLengkap['count'] }} berkas yang belum diunggah. 
                                            <a href="{{ route('peserta.formulir.review') }}" class="alert-link">Lengkapi sekarang</a>
                                        </div>
                                    @endif

                                    {{-- Tombol "Kabari Tim SPMB" saat formulir tahap 2 menunggu verifikasi --}}
                                    @if($nomor == 2 && ($peserta->formulirSpmb->status_verifikasi ?? '') === 'menunggu')
                                        @php
                                            $timList = collect($kontakTimSpmb ?? [])->filter(fn($k) => !empty($k['whatsapp']))->values();
                                            if ($timList->isEmpty() && !empty($whatsappSpmb)) {
                                                $timList = collect([['nama' => 'Tim SPMB', 'whatsapp' => $whatsappSpmb]]);
                                            }
                                            $pesanWa = "Assalamu'alaikum, saya *".($peserta->nama)."* dengan nomor pendaftaran *".($peserta->nomor_pendaftaran)."* sudah mengisi & mengirim formulir SPMB. Mohon segera diverifikasi. Terima kasih.";
                                        @endphp
                                        @if($timList->isNotEmpty())
                                        <div class="alert alert-success py-2 px-3 mb-2 small">
                                            <div class="mb-2"><i class="bi bi-whatsapp me-1"></i>Formulir menunggu verifikasi. <strong>Kabari salah satu</strong> Tim SPMB agar segera diverifikasi:</div>
                                            <div class="d-flex flex-wrap gap-2">
                                                @foreach($timList as $tim)
                                                    @php
                                                        $waLink = 'https://wa.me/' . \App\Services\PengaturanService::nomorWhatsAppInternasional($tim['whatsapp'] ?? '') . '?text=' . urlencode($pesanWa);
                                                    @endphp
                                                    <a href="{{ $waLink }}" target="_blank" rel="noopener" class="btn btn-sm btn-success">
                                                        <i class="bi bi-whatsapp me-1"></i>Kabari {{ $tim['nama'] ?? 'Tim SPMB' }}
                                                    </a>
                                                @endforeach
                                            </div>
                                        </div>
                                        @endif
                                    @endif
                                    
                                    {{-- Tahap 5 (Wawancara): jelaskan progres 6 langkah & apa yang ditunggu --}}
                                    @if($nomor == 5 && !$item['selesai'] && $item['dibuka'])
                                        @php
                                            $w5 = $peserta->wawancara;
                                            $langkah5 = [
                                                1 => ['label' => 'Form Ortu', 'selesai' => !empty($w5?->jawaban_ortu)],
                                                2 => ['label' => 'Form Siswa', 'selesai' => !empty($w5?->jawaban_siswa)],
                                                3 => ['label' => 'Surat Siswa', 'selesai' => !empty($w5?->surat_pernyataan_siswa)],
                                                4 => ['label' => 'Surat Ortu', 'selesai' => !empty($w5?->surat_pernyataan_ortu)],
                                                5 => ['label' => 'Tes Pegon', 'selesai' => !empty($w5?->file_tes_pegon)],
                                                6 => ['label' => 'Bacaan Quran', 'selesai' => !empty($w5?->file_voice_quran)],
                                            ];
                                            $sudah5 = count(array_filter($langkah5, fn($langkah) => $langkah['selesai']));
                                            $hasil5 = $w5?->hasil_wawancara ?? 'menunggu';
                                        @endphp
                                        <div class="alert {{ $sudah5 === 6 ? 'alert-success' : 'alert-info' }} mt-2 mb-0 py-2 px-3 small">
                                            <div class="fw-semibold mb-1">
                                                <i class="bi bi-list-check me-1"></i>Kelengkapan data: {{ $sudah5 }} dari 6 langkah
                                            </div>
                                            <div class="d-flex flex-wrap gap-1 mb-2">
                                                @foreach($langkah5 as $nomorLangkah => $langkah)
                                                    @php $ok = $langkah['selesai']; @endphp
                                                    <a href="{{ route('peserta.wawancara.info') . '#step' . $nomorLangkah }}"
                                                       class="badge text-decoration-none {{ $ok ? 'bg-success' : 'bg-secondary' }}"
                                                       aria-label="Buka {{ $langkah['label'] }}">
                                                        <i class="bi bi-{{ $ok ? 'check' : 'dash' }} me-1"></i>{{ $langkah['label'] }}
                                                    </a>
                                                @endforeach
                                            </div>
                                            @if($sudah5 === 6)
                                                @if($hasil5 === 'tidak_lulus')
                                                    <div class="text-danger">
                                                        <i class="bi bi-x-circle me-1"></i>Hasil wawancara: <strong>Tidak lulus</strong>.
                                                        {{ $w5?->catatan_interviewer ? 'Catatan: '.$w5->catatan_interviewer : 'Silakan hubungi Tim SPMB untuk penjelasan.' }}
                                                    </div>
                                                @else
                                                    <i class="bi bi-hourglass-split me-1"></i>
                                                    Data Anda <strong>sudah lengkap</strong>. Tahap ini selesai setelah <strong>wawancara dilaksanakan</strong>
                                                    dan Tim SPMB menyatakan Anda lulus. Data di atas dipakai sebagai rujukan saat wawancara.
                                                    Tahap 6 terbuka otomatis setelah itu.
                                                @endif
                                            @else
                                                <i class="bi bi-pencil-square me-1"></i>
                                                Lengkapi langkah yang masih abu-abu, lalu tunggu jadwal wawancara dari Tim SPMB.
                                            @endif
                                        </div>
                                    @endif

                                    {{-- Tahap 6 terkunci karena menunggu hasil wawancara --}}
                                    @if($nomor == 6 && !$item['selesai'] && !($peserta->tahapanSpmb?->tahap_5_selesai ?? false))
                                        <div class="alert alert-light border mt-2 mb-0 py-2 px-3 small">
                                            <i class="bi bi-lock me-1"></i>
                                            Terbuka otomatis setelah <strong>Tahap 5 (Wawancara)</strong> dinyatakan lulus oleh Tim SPMB.
                                        </div>
                                    @endif

                                    @if($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'tidak_lulus')
                                        <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i>Tidak Lulus</span>
                                    @elseif($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'lulus' && ($tahapan->tahap_7_selesai ?? false))
                                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Lulus</span>
                                    @elseif($item['selesai'] && !($nomor == 7 && !($item['dibuka'] ?? false)))
                                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Selesai</span>
                                    @elseif($item['dibuka'] && $nomor == ($tahapan->tahap_saat_ini ?? 1))
                                        <span class="badge bg-warning text-dark"><i class="bi bi-clock me-1"></i>Sedang Berlangsung</span>
                                        
                                        {{-- Info khusus untuk tahap 4 (Tes Online) jika sudah mengerjakan tapi tidak lulus --}}
                                        @if($nomor == 4 && isset($sesiTesList) && $sesiTesList->count() > 0)
                                            @foreach($sesiTesList as $sesiItem)
                                                @if($sesiItem->status === 'timeout')
                                                    <div class="alert alert-warning mt-2 mb-0 py-2 px-3 small">
                                                        <i class="bi bi-hourglass-bottom me-1"></i>
                                                        <strong>{{ $sesiItem->tes->nama }}</strong>: Waktu habis.
                                                        @if($sesiItem->permohonan_ulang_status === \App\Models\SesiTes::PERMOHONAN_ULANG_PENDING)
                                                            <br>Permohonan {{ $sesiItem->labelPermohonanUlangTipe() }} sedang menunggu keputusan admin.
                                                        @else
                                                            <br><a href="{{ route('ujian.index') }}" class="alert-link">Ajukan perpanjangan waktu atau ulang dari 0</a>.
                                                        @endif
                                                    </div>
                                                @elseif($sesiItem->status_verifikasi_tes === 'menunggu')
                                                    <div class="alert alert-warning mt-2 mb-0 py-2 px-3 small">
                                                        <i class="bi bi-hourglass-split me-1"></i>
                                                        <strong>{{ $sesiItem->tes->nama }}</strong>: Nilai {{ number_format($sesiItem->nilai, 1) }} (di bawah nilai lulus {{ $sesiItem->tes->nilai_lulus }})
                                                        <br>Hasil tes Anda sedang ditinjau oleh admin.
                                                    </div>
                                                @elseif($sesiItem->status_verifikasi_tes === 'ditolak')
                                                    <div class="alert alert-danger mt-2 mb-0 py-2 px-3 small">
                                                        <i class="bi bi-x-circle me-1"></i>
                                                        <strong>{{ $sesiItem->tes->nama }}</strong>: Tidak Dapat Melanjutkan
                                                        <br>{{ $sesiItem->catatan_verifikasi ?? 'Mohon maaf, Anda tidak dapat melanjutkan ke tahap berikutnya.' }}
                                                    </div>
                                                @endif
                                            @endforeach
                                        @elseif($nomor == 4 && isset($sesiTes) && $sesiTes)
                                            @if($sesiTes->status === 'timeout')
                                                <div class="alert alert-warning mt-2 mb-0 py-2 px-3 small">
                                                    <i class="bi bi-hourglass-bottom me-1"></i>
                                                    <strong>{{ $sesiTes->tes->nama }}</strong>: Waktu habis.
                                                    @if($sesiTes->permohonan_ulang_status === \App\Models\SesiTes::PERMOHONAN_ULANG_PENDING)
                                                        <br>Permohonan {{ $sesiTes->labelPermohonanUlangTipe() }} sedang menunggu keputusan admin.
                                                    @else
                                                        <br><a href="{{ route('ujian.index') }}" class="alert-link">Ajukan perpanjangan waktu atau ulang dari 0</a>.
                                                    @endif
                                                </div>
                                            @elseif($sesiTes->status_verifikasi_tes === 'menunggu')
                                                <div class="alert alert-warning mt-2 mb-0 py-2 px-3 small">
                                                    <i class="bi bi-hourglass-split me-1"></i>
                                                    <strong>{{ $sesiTes->tes->nama }}</strong>: Nilai {{ number_format($sesiTes->nilai, 1) }} (di bawah nilai lulus {{ $sesiTes->tes->nilai_lulus }})
                                                    <br>Hasil tes Anda sedang ditinjau oleh admin.
                                                </div>
                                            @elseif($sesiTes->status_verifikasi_tes === 'ditolak')
                                                <div class="alert alert-danger mt-2 mb-0 py-2 px-3 small">
                                                    <i class="bi bi-x-circle me-1"></i>
                                                    <strong>{{ $sesiTes->tes->nama }}</strong>: Tidak Dapat Melanjutkan
                                                    <br>{{ $sesiTes->catatan_verifikasi ?? 'Mohon maaf, Anda tidak dapat melanjutkan ke tahap berikutnya.' }}
                                                </div>
                                            @endif
                                        @endif
                                    @elseif(!$item['dibuka'])
                                        @php
                                            $alasanTahap = strtolower($item['alasan'] ?? '');
                                            $labelTerkunci = str_contains($alasanTahap, 'sudah ditutup')
                                                ? 'Sudah Ditutup'
                                                : (str_contains($alasanTahap, 'ditutup oleh admin')
                                                    ? 'Ditutup Admin'
                                                    : (str_contains($alasanTahap, 'selesaikan tahap') ? 'Terkunci' : 'Belum Dibuka'));
                                        @endphp
                                        <span class="badge bg-secondary"><i class="bi bi-lock me-1"></i>{{ $labelTerkunci }}</span>
                                        @if(!empty($item['alasan']))
                                        <br><small class="text-muted mt-1 d-inline-block">
                                            <i class="bi bi-info-circle me-1"></i>{{ $item['alasan'] }}
                                        </small>
                                        @endif
                                    @else
                                        <span class="badge bg-light text-muted"><i class="bi bi-hourglass me-1"></i>Menunggu</span>
                                    @endif
                                </div>
                                
                                <div class="flex-shrink-0 ms-3">
                                    @if($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'tidak_lulus')
                                        <a href="{{ route('peserta.konfirmasi-diterima') }}" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-eye me-1"></i>Lihat Detail
                                        </a>
                                    @elseif($nomor == 7 && ($item['dibuka'] ?? false) && $statusKelulusan === 'lulus' && ($tahapan->tahap_7_selesai ?? false))
                                        <a href="{{ route('peserta.konfirmasi-diterima') }}" class="btn btn-sm btn-outline-success">
                                            <i class="bi bi-eye me-1"></i>Lihat Detail
                                        </a>
                                    @elseif($nomor == 7 && ($item['dibuka'] ?? false) && ($tahapan->tahap_6_selesai ?? false))
                                        <a href="{{ route('peserta.konfirmasi-diterima') }}" class="btn btn-sm btn-outline-warning">
                                            <i class="bi bi-clock-history me-1"></i>Lihat Status
                                        </a>
                                    @elseif($item['selesai'] && $item['route'] && !($nomor == 7 && !($item['dibuka'] ?? false)))
                                        <a href="{{ route($item['route']) }}" class="btn btn-sm btn-outline-success">
                                            <i class="bi bi-eye me-1"></i>Lihat
                                        </a>
                                    @elseif($item['dibuka'] && $item['route'] && $nomor == ($tahapan->tahap_saat_ini ?? 1))
                                        <a href="{{ route($item['route']) }}" class="btn btn-sm btn-success">
                                            <i class="bi bi-arrow-right me-1"></i>{{ $item['aksi'] ?? 'Buka' }}
                                        </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
    </div>
    
    <!-- Quick Actions -->
    <div class="row mt-4">
        <div class="col-12">
            <h5 class="mb-3">Aksi Cepat</h5>
        </div>
        @if(!($statusTahapan[2]['selesai'] ?? false) && (($statusTahapan[2]['dibuka'] ?? false) || ($tahapan->tahap_1_selesai ?? false)))
        <div class="col-md-4 mb-3">
            <a href="{{ route('peserta.formulir.isi') }}" class="card border-0 shadow-sm text-decoration-none h-100">
                <div class="card-body text-center py-4">
                    <i class="bi bi-file-earmark-text text-primary fs-1 mb-2"></i>
                    <h6 class="mb-0">Isi Formulir</h6>
                    <small class="text-muted">Lengkapi data pendaftaran</small>
                    @if(!empty($statusTahapan[2]['jadwal_label']))
                        <small class="text-info d-block mt-2">
                            <i class="bi bi-calendar-event me-1"></i>{{ $statusTahapan[2]['jadwal_label'] }}
                        </small>
                    @endif
                </div>
            </a>
        </div>
        @endif
        
        @if(!($statusTahapan[3]['selesai'] ?? false) && ($statusTahapan[3]['dibuka'] ?? false))
        <div class="col-md-4 mb-3">
            <a href="{{ $buktiFormulirTerkirim ? route('peserta.pembayaran.status-formulir') : route('peserta.pembayaran.formulir') }}" class="card border-0 shadow-sm text-decoration-none h-100">
                <div class="card-body text-center py-4">
                    <i class="bi bi-credit-card text-success fs-1 mb-2"></i>
                    <h6 class="mb-0">{{ $buktiFormulirTerkirim && $statusPembayaranFormulir === 'menunggu' ? 'Menunggu Verifikasi' : ($buktiFormulirTerkirim ? 'Lihat Status Pembayaran' : 'Upload Bukti Bayar') }}</h6>
                    <small class="text-muted">{{ $buktiFormulirTerkirim ? 'Bukti pembayaran sedang diperiksa panitia' : 'Upload bukti pembayaran formulir' }}</small>
                    @if(!empty($statusTahapan[3]['jadwal_label']))
                        <small class="text-info d-block mt-2">
                            <i class="bi bi-calendar-event me-1"></i>{{ $statusTahapan[3]['jadwal_label'] }}
                        </small>
                    @endif
                </div>
            </a>
        </div>
        @endif
        
        @if(!($statusTahapan[4]['selesai'] ?? false) && ($statusTahapan[4]['dibuka'] ?? false))
        <div class="col-md-4 mb-3">
            <a href="{{ route('ujian.index') }}" class="card border-0 shadow-sm text-decoration-none h-100">
                <div class="card-body text-center py-4">
                    <i class="bi bi-laptop text-warning fs-1 mb-2"></i>
                    <h6 class="mb-0">Tes Online</h6>
                    <small class="text-muted">Ikuti tes seleksi</small>
                    @if(!empty($statusTahapan[4]['jadwal_label']))
                        <small class="text-info d-block mt-2">
                            <i class="bi bi-calendar-event me-1"></i>{{ $statusTahapan[4]['jadwal_label'] }}
                        </small>
                    @endif
                </div>
            </a>
        </div>
        @endif
        
        {{-- Tombol Bantuan WhatsApp --}}
        <div class="col-md-4 mb-3">
            <div class="card border-0 shadow-sm text-decoration-none h-100 bg-success bg-opacity-10 border-success" role="button" data-bs-toggle="modal" data-bs-target="#modalBantuanWa" style="cursor: pointer;">
                <div class="card-body text-center py-4">
                    <i class="bi bi-whatsapp text-success fs-1 mb-2"></i>
                    <h6 class="mb-0 text-success">Bantuan Tim SPMB</h6>
                    <small class="text-success">Hubungi via WhatsApp</small>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal Bantuan WhatsApp --}}
<div class="modal fade" id="modalBantuanWa" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-success text-white">
                <h5 class="modal-title"><i class="bi bi-whatsapp me-2"></i>Hubungi Tim SPMB</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                @php
                    $kontakTim = app(\App\Services\PengaturanService::class)->ambilKontakTimSpmb();
                    $pesanBantuan = "Assalamu'alaikum,\n\nSaya " . $peserta->nama . " dengan nomor pendaftaran " . $peserta->nomor_pendaftaran . ".\n\nSaya ingin bertanya mengenai proses SPMB.\n\nTerima kasih.";
                @endphp
                
                <p class="text-muted mb-3">Pilih kontak Tim SPMB yang ingin dihubungi:</p>
                <div class="list-group">
                    @forelse($kontakTim as $kontak)
                    @if(!empty($kontak['whatsapp']))
                    @php
                        $waNumber = preg_replace('/[^0-9]/', '', $kontak['whatsapp']);
                        if (substr($waNumber, 0, 1) === '0') {
                            $waNumber = '62' . substr($waNumber, 1);
                        } elseif (substr($waNumber, 0, 2) !== '62') {
                            $waNumber = '62' . $waNumber;
                        }
                    @endphp
                    <a href="https://wa.me/{{ $waNumber }}?text={{ urlencode($pesanBantuan) }}" 
                       target="_blank" 
                       class="list-group-item list-group-item-action d-flex align-items-center">
                        <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center me-3" style="width: 45px; height: 45px;">
                            <i class="bi bi-whatsapp"></i>
                        </div>
                        <div>
                            <h6 class="mb-0">{{ $kontak['nama'] ?: 'Tim SPMB' }}</h6>
                            <small class="text-muted">+62{{ ltrim($kontak['whatsapp'], '0') }}</small>
                        </div>
                        <i class="bi bi-chevron-right ms-auto text-muted"></i>
                    </a>
                    @endif
                    @empty
                    <div class="text-center text-muted py-3">
                        <i class="bi bi-info-circle fs-3 mb-2"></i>
                        <p class="mb-0">Belum ada kontak Tim SPMB yang tersedia.</p>
                    </div>
                    @endforelse
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@include('partials.modal-penjelasan-kuota')
@endsection

@push('scripts')
<script>
function salinTeks(teks, btn){
    const done = () => {
        if(!btn) return;
        const old = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check-lg"></i>';
        btn.classList.add('btn-success','text-white');
        btn.classList.remove('btn-outline-secondary');
        setTimeout(()=>{ btn.innerHTML = old; btn.classList.remove('btn-success','text-white'); btn.classList.add('btn-outline-secondary'); }, 1200);
    };
    if(navigator.clipboard && navigator.clipboard.writeText){
        navigator.clipboard.writeText(teks).then(done).catch(()=>fallbackCopy(teks, done));
    } else {
        fallbackCopy(teks, done);
    }
}
function fallbackCopy(teks, cb){
    const ta = document.createElement('textarea');
    ta.value = teks; ta.style.position='fixed'; ta.style.opacity='0';
    document.body.appendChild(ta); ta.select();
    try { document.execCommand('copy'); cb && cb(); } catch(e){}
    document.body.removeChild(ta);
}
</script>
@endpush
