<?php

namespace App\Services;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FiturTambahanSchemaService
{
    private static bool $checked = false;

    /**
     * Auto-healing schema initializer for the 4 integrated Aku Hadir features.
     * Safe for live production even before `php artisan migrate` is executed.
     */
    public static function ensureTablesExist(): void
    {
        if (self::$checked) {
            return;
        }

        try {
            if (!Schema::hasTable('pengumuman')) {
                Schema::create('pengumuman', function (Blueprint $table) {
                    $table->id();
                    $table->string('judul', 180);
                    $table->text('isi');
                    $table->enum('kategori', ['umum', 'penting', 'kebijakan', 'agenda', 'darurat'])->default('umum');
                    $table->enum('prioritas', ['rendah', 'normal', 'tinggi'])->default('normal');
                    $table->string('lampiran', 255)->nullable();
                    $table->date('tanggal_tayang');
                    $table->date('tanggal_berakhir')->nullable();
                    $table->tinyInteger('status_aktif')->default(1);
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('pengumuman_pegawai')) {
                Schema::create('pengumuman_pegawai', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('pengumuman_id')->index();
                    $table->string('nik', 30)->index();
                    $table->tinyInteger('is_dibaca')->default(0);
                    $table->dateTime('dibaca_pada')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('pinjaman_pegawai')) {
                Schema::create('pinjaman_pegawai', function (Blueprint $table) {
                    $table->id();
                    $table->string('nomor_pinjaman', 50)->unique();
                    $table->string('nik', 30)->index();
                    $table->date('tanggal_pinjaman');
                    $table->decimal('jumlah_pinjaman', 14, 2)->default(0);
                    $table->integer('tenor_bulan')->default(1);
                    $table->decimal('nominal_angsuran_per_bulan', 14, 2)->default(0);
                    $table->string('mulai_cicil_bulan', 7)->nullable(); // YYYY-MM
                    $table->tinyInteger('potong_gaji')->default(1);
                    $table->decimal('total_dibayar', 14, 2)->default(0);
                    $table->decimal('sisa_pinjaman', 14, 2)->default(0);
                    $table->enum('status', ['berjalan', 'lunas', 'dibatalkan'])->default('berjalan');
                    $table->text('keterangan')->nullable();
                    $table->unsignedBigInteger('created_by')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('pinjaman_angsuran')) {
                Schema::create('pinjaman_angsuran', function (Blueprint $table) {
                    $table->id();
                    $table->unsignedBigInteger('pinjaman_pegawai_id')->index();
                    $table->string('nomor_transaksi', 50)->nullable();
                    $table->integer('angsuran_ke')->default(1);
                    $table->date('tanggal_bayar');
                    $table->decimal('jumlah_bayar', 14, 2)->default(0);
                    $table->enum('metode_pembayaran', ['potong_gaji', 'tunai', 'transfer'])->default('potong_gaji');
                    $table->unsignedBigInteger('periode_gaji_id')->nullable()->index();
                    $table->text('keterangan')->nullable();
                    $table->unsignedBigInteger('diterima_oleh')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('pengajuan_masalah')) {
                Schema::create('pengajuan_masalah', function (Blueprint $table) {
                    $table->id();
                    $table->string('nomor_tiket', 40)->unique();
                    $table->string('nik', 30)->index();
                    $table->enum('kategori_masalah', [
                        'lupa_absen_masuk',
                        'lupa_absen_pulang',
                        'aplikasi_error',
                        'gps_tidak_akurat',
                        'kamera_error',
                        'perubahan_jam_kerja',
                        'lainnya',
                    ])->default('lupa_absen_pulang');
                    $table->string('judul', 150);
                    $table->date('tanggal_kejadian');
                    $table->time('jam_kejadian')->nullable();
                    $table->text('deskripsi');
                    $table->string('foto_bukti', 255)->nullable();
                    $table->enum('status', ['diajukan', 'diproses', 'selesai', 'ditolak'])->default('diajukan');
                    $table->enum('tindakan_admin', [
                        'koreksi_absen_masuk',
                        'koreksi_absen_pulang',
                        'koreksi_penuh',
                        'tanpa_perubahan_data',
                    ])->nullable();
                    $table->text('catatan_admin')->nullable();
                    $table->unsignedBigInteger('diproses_oleh_user_id')->nullable();
                    $table->dateTime('tanggal_diproses')->nullable();
                    $table->timestamps();
                });
            }

            if (!Schema::hasTable('revisi_absensi')) {
                Schema::create('revisi_absensi', function (Blueprint $table) {
                    $table->id();
                    $table->string('nik', 30)->index();
                    $table->date('tgl_presensi')->index();
                    $table->enum('jenis_tindakan', ['insert_manual', 'update_data', 'tiket_kendala', 'hapus_data'])->default('update_data');
                    $table->unsignedBigInteger('user_id_eksekutor')->nullable();
                    $table->string('nama_eksekutor', 120)->nullable();
                    $table->text('alasan')->nullable();
                    $table->text('data_sebelumnya')->nullable();
                    $table->text('data_perubahan')->nullable();
                    $table->timestamps();
                });
            }

            self::$checked = true;
        } catch (\Throwable $e) {
            // Never crash live requests if schema check encounters transient lock
        }
    }

    /**
     * Resolve all NIKs belonging to the same employee (multi-branch consolidation by nama_lengkap).
     */
    public static function getAllNiksForKaryawan(?string $nik): array
    {
        if (empty($nik)) {
            return [];
        }

        try {
            $karyawan = DB::table('karyawan')->where('nik', $nik)->first();
            if ($karyawan && !empty($karyawan->nama_lengkap)) {
                $normName = trim(strtoupper($karyawan->nama_lengkap));
                $allNiks = DB::table('karyawan')
                    ->whereRaw('TRIM(UPPER(nama_lengkap)) = ?', [$normName])
                    ->pluck('nik')
                    ->toArray();
                if (!empty($allNiks)) {
                    return array_values(array_unique(array_merge([$nik], $allNiks)));
                }
            }
        } catch (\Throwable $e) {
        }

        return [$nik];
    }

    /**
     * Calculate active kasbon installment for an employee (across all their branch NIKs).
     */
    public static function getActiveKasbonInstallment(array $niks, ?string $periodeYyyyMm = null): array
    {
        self::ensureTablesExist();

        $result = [
            'nominal' => 0,
            'keterangan' => null,
            'loans' => [],
        ];

        if (empty($niks)) {
            return $result;
        }

        try {
            $loans = DB::table('pinjaman_pegawai')
                ->whereIn('nik', $niks)
                ->where('status', 'berjalan')
                ->where('potong_gaji', 1)
                ->where('sisa_pinjaman', '>', 0)
                ->orderBy('tanggal_pinjaman', 'asc')
                ->get();

            if ($loans->isEmpty()) {
                return $result;
            }

            $totalCicilan = 0;
            $ketParts = [];

            foreach ($loans as $loan) {
                if (!empty($periodeYyyyMm) && !empty($loan->mulai_cicil_bulan)) {
                    if ($periodeYyyyMm < $loan->mulai_cicil_bulan) {
                        continue;
                    }
                }

                $cicilan = min((float) $loan->nominal_angsuran_per_bulan, (float) $loan->sisa_pinjaman);
                if ($cicilan <= 0) {
                    continue;
                }

                $paidCount = DB::table('pinjaman_angsuran')
                    ->where('pinjaman_pegawai_id', $loan->id)
                    ->count();
                $angsuranKe = $paidCount + 1;

                $totalCicilan += $cicilan;
                $ketParts[] = 'Cicilan ke-' . $angsuranKe . '/' . $loan->tenor_bulan . ' (' . $loan->nomor_pinjaman . ')';
                $result['loans'][] = [
                    'loan' => $loan,
                    'cicilan' => $cicilan,
                    'angsuran_ke' => $angsuranKe,
                ];
            }

            $result['nominal'] = round($totalCicilan, 0);
            $result['keterangan'] = !empty($ketParts) ? implode(', ', $ketParts) : null;
        } catch (\Throwable $e) {
        }

        return $result;
    }

    /**
     * Sync an employee's active kasbon deduction to `gaji_master` across all their branch NIKs,
     * and propagate the updated deduction + net salary (`gaji_bersih`) to active/draft payroll periods.
     */
    public static function syncKasbonToMasterAndPayroll(string $nik): float
    {
        self::ensureTablesExist();

        try {
            if (!Schema::hasTable('gaji_master')) {
                return 0;
            }

            $allNiks = self::getAllNiksForKaryawan($nik);
            $kasbonInfo = self::getActiveKasbonInstallment($allNiks);
            $hasKetCol = Schema::hasColumn('gaji_master', 'ket_potongan_kasbon');

            foreach ($allNiks as $targetNik) {
                $exists = DB::table('gaji_master')->where('nik', $targetNik)->first();
                $payload = [
                    'potongan_kasbon' => $kasbonInfo['nominal'],
                    'updated_at' => now(),
                ];
                if ($hasKetCol) {
                    $payload['ket_potongan_kasbon'] = $kasbonInfo['keterangan'];
                }

                if ($exists) {
                    DB::table('gaji_master')->where('nik', $targetNik)->update($payload);
                } elseif ($kasbonInfo['nominal'] > 0) {
                    $payload['nik'] = $targetNik;
                    $payload['gaji_pokok'] = 0;
                    $payload['tunjangan_transportasi'] = 0;
                    $payload['created_at'] = now();
                    DB::table('gaji_master')->insert($payload);
                }
            }

            // Propagate to active/draft payroll periods so `gaji_bersih` (saldo akhir gaji) stays in sync
            if (Schema::hasTable('penggajian_periode') && Schema::hasTable('penggajian_detail')) {
                $activePeriods = DB::table('penggajian_periode')
                    ->where('status', 'draft')
                    ->get();

                if ($activePeriods->isEmpty()) {
                    $latestPeriod = DB::table('penggajian_periode')->orderBy('id', 'desc')->first();
                    if ($latestPeriod && $latestPeriod->status !== 'terbayar') {
                        $activePeriods = collect([$latestPeriod]);
                    }
                }

                foreach ($activePeriods as $periode) {
                    $periodeYyyyMm = (!empty($periode->tahun) && !empty($periode->bulan))
                        ? sprintf('%04d-%02d', $periode->tahun, $periode->bulan)
                        : (!empty($periode->tgl_selesai) ? substr($periode->tgl_selesai, 0, 7) : null);

                    $periodKasbon = self::getActiveKasbonInstallment($allNiks, $periodeYyyyMm);

                    $details = DB::table('penggajian_detail')
                        ->where('periode_id', $periode->id)
                        ->whereIn('nik', $allNiks)
                        ->get();

                    if ($details->isEmpty()) {
                        continue;
                    }

                    $updatedAnyDetail = false;
                    foreach ($details as $d) {
                        $wasAutoKasbon = str_contains((string) ($d->ket_potongan_kasbon ?? ''), '(KSB-');
                        if ($periodKasbon['nominal'] <= 0 && !$wasAutoKasbon) {
                            // Jangan timpa potongan kasbon historis/manual pada periode draft bulan sebelumnya
                            continue;
                        }

                        $totalPotongan = (float) ($d->potongan_absen ?? 0)
                            + (float) ($d->potongan_terlambat ?? 0)
                            + (float) $periodKasbon['nominal']
                            + (float) ($d->potongan_bpjs ?? 0)
                            + (float) ($d->potongan_lainnya ?? 0);

                        $gajiBersih = max(0, (float) ($d->total_penghasilan ?? 0) - $totalPotongan);

                        DB::table('penggajian_detail')->where('id', $d->id)->update([
                            'potongan_kasbon' => $periodKasbon['nominal'],
                            'ket_potongan_kasbon' => $periodKasbon['keterangan'],
                            'total_potongan' => $totalPotongan,
                            'gaji_bersih' => $gajiBersih,
                            'updated_at' => now(),
                        ]);

                        if (!empty($d->pdf_path)) {
                            $freshDetail = DB::table('penggajian_detail')
                                ->join('karyawan', 'penggajian_detail.nik', '=', 'karyawan.nik')
                                ->join('penggajian_periode', 'penggajian_detail.periode_id', '=', 'penggajian_periode.id')
                                ->leftJoin('cabang', 'penggajian_detail.kode_cabang', '=', 'cabang.kode_cabang')
                                ->where('penggajian_detail.id', $d->id)
                                ->select('penggajian_detail.*', 'karyawan.nama_lengkap', 'karyawan.no_hp', 'penggajian_periode.nama_periode', 'penggajian_periode.tgl_selesai', 'cabang.nama_cabang')
                                ->first();
                            if ($freshDetail) {
                                $pdfRelPath = SlipPdfService::generatePdf($freshDetail);
                                DB::table('penggajian_detail')->where('id', $d->id)->update(['pdf_path' => $pdfRelPath]);
                            }
                        }

                        $updatedAnyDetail = true;
                    }

                    if (!$updatedAnyDetail) {
                        continue;
                    }

                    $periodeUpdate = ['updated_at' => now()];
                    if (Schema::hasColumn('penggajian_periode', 'total_gaji')) {
                        $periodeUpdate['total_gaji'] = DB::table('penggajian_detail')->where('periode_id', $periode->id)->sum('gaji_bersih');
                    }
                    DB::table('penggajian_periode')->where('id', $periode->id)->update($periodeUpdate);
                }
            }

            return (float) $kasbonInfo['nominal'];
        } catch (\Throwable $e) {
            Log::error('Gagal sinkron kasbon ke master gaji & periode aktif: ' . $e->getMessage(), ['nik' => $nik]);
            return 0;
        }
    }

    /**
     * Ensure all employees with active auto-deduct loans have up-to-date `potongan_kasbon` in `gaji_master`.
     */
    public static function syncAllActiveKasbonToGajiMaster(): void
    {
        self::ensureTablesExist();

        try {
            if (!Schema::hasTable('pinjaman_pegawai') || !Schema::hasTable('gaji_master')) {
                return;
            }

            $activeNiks = DB::table('pinjaman_pegawai')
                ->where('status', 'berjalan')
                ->where('potong_gaji', 1)
                ->where('sisa_pinjaman', '>', 0)
                ->distinct()
                ->pluck('nik')
                ->toArray();

            if (empty($activeNiks)) {
                return;
            }

            $hasKetCol = Schema::hasColumn('gaji_master', 'ket_potongan_kasbon');
            $processedNiks = [];

            foreach ($activeNiks as $nik) {
                if (isset($processedNiks[$nik])) {
                    continue;
                }

                $allNiks = self::getAllNiksForKaryawan($nik);
                foreach ($allNiks as $n) {
                    $processedNiks[$n] = true;
                }

                $kasbonInfo = self::getActiveKasbonInstallment($allNiks);
                if ($kasbonInfo['nominal'] <= 0) {
                    continue;
                }

                foreach ($allNiks as $targetNik) {
                    $exists = DB::table('gaji_master')->where('nik', $targetNik)->first();
                    $payload = [
                        'potongan_kasbon' => $kasbonInfo['nominal'],
                        'updated_at' => now(),
                    ];
                    if ($hasKetCol) {
                        $payload['ket_potongan_kasbon'] = $kasbonInfo['keterangan'];
                    }

                    if ($exists) {
                        DB::table('gaji_master')->where('nik', $targetNik)->update($payload);
                    } else {
                        $payload['nik'] = $targetNik;
                        $payload['gaji_pokok'] = 0;
                        $payload['tunjangan_transportasi'] = 0;
                        $payload['created_at'] = now();
                        DB::table('gaji_master')->insert($payload);
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::error('Gagal sinkron semua kasbon aktif ke gaji_master: ' . $e->getMessage());
        }
    }
}
