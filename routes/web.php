<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CabangController;
use App\Http\Controllers\CutiController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartemenController;
use App\Http\Controllers\GajiController;
use App\Http\Controllers\HariliburController;
use App\Http\Controllers\IzinabsenController;
use App\Http\Controllers\IzincutiController;
use App\Http\Controllers\IzinsakitController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\KendalaController;
use App\Http\Controllers\KonfigurasiController;
use App\Http\Controllers\PengumumanController;
use App\Http\Controllers\PinjamanController;
use App\Http\Controllers\PresensiController;
use App\Http\Controllers\UserController;
use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Psy\VarDumper\Presenter;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/




// Public Access Slip Gaji (via WhatsApp link - no login required)
Route::get('/slip-gaji/dokumen/{id}/{token}', [GajiController::class, 'viewPublicSlip']);
Route::get('/slip-gaji/download/{id}/{token}', [GajiController::class, 'downloadPublicSlip']);
Route::get('/uploads/slip/{filename}', [GajiController::class, 'serveSlipFile']);

// Route untuk menyajikan file storage publik (foto selfie presensi, avatar karyawan, surat izin sakit)
// Memastikan foto selfie dan dokumen tetap muncul di panel dashboard meskipun symlink storage webserver tidak aktif
Route::get('/storage/{path}', function ($path) {
    // KEAMANAN: tolak path traversal & jangan pernah menyajikan PDF slip gaji lewat route ini.
    // Slip gaji hanya boleh diakses lewat link publik bertoken (/slip-gaji/dokumen/{id}/{token}).
    $normalizedPath = strtolower(str_replace('\\', '/', rawurldecode($path)));
    if (str_contains($normalizedPath, '..') || str_contains($normalizedPath, 'uploads/slip') || str_starts_with($normalizedPath, 'slip')) {
        abort(404);
    }

    $candidates = [
        storage_path('app/public/' . $path),
        public_path('storage/' . $path),
        public_path($path),
        storage_path('app/' . $path),
        base_path('public_html/storage/' . $path),
        base_path('public_html/' . $path),
    ];

    foreach ($candidates as $candidate) {
        if (file_exists($candidate) && is_file($candidate)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $candidate) ?: 'application/octet-stream';
            finfo_close($finfo);
            return response()->file($candidate, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }
    }

    abort(404);
})->where('path', '.*');

Route::get('/uploads/absensi/{filename}', function ($filename) {
    $candidates = [
        storage_path('app/public/uploads/absensi/' . $filename),
        public_path('storage/uploads/absensi/' . $filename),
        public_path('uploads/absensi/' . $filename),
        base_path('public_html/storage/uploads/absensi/' . $filename),
        base_path('public_html/uploads/absensi/' . $filename),
    ];

    foreach ($candidates as $candidate) {
        if (file_exists($candidate) && is_file($candidate)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $candidate) ?: 'application/octet-stream';
            finfo_close($finfo);
            return response()->file($candidate, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }
    }

    abort(404);
});

Route::get('/uploads/{folder}/{filename}', function ($folder, $filename) {
    if (!in_array($folder, ['pengumuman', 'kendala'])) {
        abort(404);
    }
    $candidates = [
        public_path('uploads/' . $folder . '/' . $filename),
        storage_path('app/public/uploads/' . $folder . '/' . $filename),
        base_path('public_html/uploads/' . $folder . '/' . $filename),
    ];
    foreach ($candidates as $candidate) {
        if (file_exists($candidate) && is_file($candidate)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $candidate) ?: 'application/octet-stream';
            finfo_close($finfo);
            return response()->file($candidate, [
                'Content-Type' => $mime,
                'Cache-Control' => 'public, max-age=86400',
            ]);
        }
    }
    abort(404);
});

Route::middleware(['guest:karyawan'])->group(function () {
    Route::get('/', function () {
        return view('auth.login');
    })->name('login');

    Route::post('/proseslogin', [AuthController::class, 'proseslogin']);
});


Route::middleware(['guest:user'])->group(function () {
    Route::get('/panel', function () {
        return view('auth.loginadmin');
    })->name('loginadmin');

    Route::post('/prosesloginadmin', [AuthController::class, 'prosesloginadmin']);
});

Route::middleware(['auth:karyawan'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/proseslogout', [AuthController::class, 'proseslogout']);

    //Presensi
    Route::get('/presensi/{kode_jam_kerja}/create', [PresensiController::class, 'create']);
    Route::get('/presensi/pilihjamkerja', [PresensiController::class, 'pilihjamkerja']);
    Route::post('/presensi/store', [PresensiController::class, 'store']);
    Route::get('/presensi/scanqr', [PresensiController::class, 'scanqr']);
    Route::post('/presensi/storeqr', [PresensiController::class, 'storeqr']);
    //Edit Profile
    Route::get('/editprofile', [PresensiController::class, 'editprofile']);
    Route::post('/presensi/{nik}/updateprofile', [PresensiController::class, 'updateprofile']);

    //Histori
    Route::get('/presensi/histori', [PresensiController::class, 'histori']);
    Route::post('/gethistori', [PresensiController::class, 'gethistori']);

    //Izin
    Route::get('/presensi/izin', [PresensiController::class, 'izin']);
    Route::get('/presensi/buatizin', [PresensiController::class, 'buatizin']);
    Route::post('/presensi/storeizin', [PresensiController::class, 'storeizin']);
    Route::post('/presensi/cekpengajuanizin', [PresensiController::class, 'cekpengajuanizin']);

    //Izin Absen

    Route::get('/izinabsen', [IzinabsenController::class, 'create']);
    Route::post('/izinabsen/store', [IzinabsenController::class, 'store']);
    Route::get('/izinabsen/{kode_izin}/edit', [IzinabsenController::class, 'edit']);
    Route::post('/izinabsen/{kode_izin}/update', [IzinabsenController::class, 'update']);
    //Izin Sakit
    Route::get('/izinsakit', [IzinsakitController::class, 'create']);
    Route::post('/izinsakit/store', [IzinsakitController::class, 'store']);
    Route::get('/izinsakit/{kode_izin}/edit', [IzinsakitController::class, 'edit']);
    Route::post('/izinsakit/{kode_izin}/update', [IzinsakitController::class, 'update']);
    //Izin Cuti
    Route::get('/izincuti', [IzincutiController::class, 'create']);
    Route::post('/izincuti/store', [IzincutiController::class, 'store']);
    Route::get('/izincuti/{kode_izin}/edit', [IzincutiController::class, 'edit']);
    Route::post('/izincuti/{kode_izin}/update', [IzincutiController::class, 'update']);
    Route::post('/izincuti/getmaxcuti', [IzincutiController::class, 'getmaxcuti']);

    Route::get('/izin/{kode_izin}/showact', [PresensiController::class, 'showact']);
    Route::get('/izin/{kode_izin}/delete', [PresensiController::class, 'deleteizin']);

    // KEAMANAN: Karyawan TIDAK punya halaman/link web apapun terkait gaji (slip gaji, kasbon, dll).
    // Satu-satunya akses adalah file PDF slip yang dikirim Superadmin lewat link publik bertoken (di atas).

    // Papan Pengumuman Yayasan (Guru/Karyawan Mobile)
    Route::get('/presensi/pengumuman', [PengumumanController::class, 'karyawanIndex']);
    Route::get('/presensi/pengumuman/{id}', [PengumumanController::class, 'karyawanShow']);

    // Lapor Kendala Absen Mandiri (Guru/Karyawan Mobile)
    Route::get('/presensi/kendala', [KendalaController::class, 'karyawanIndex']);
    Route::get('/presensi/kendala/create', [KendalaController::class, 'karyawanCreate']);
    Route::post('/presensi/kendala/store', [KendalaController::class, 'karyawanStore']);
});


//Route Yang Bisa di AKses Oleh Administrator dan Admin Departemen
Route::group(['middleware' => ['role:administrator|admin departemen,user']], function () {
    Route::get('/proseslogoutadmin', [AuthController::class, 'proseslogoutadmin']);
    Route::get('/panel/dashboardadmin', [DashboardController::class, 'dashboardadmin']);

    //Karyawan
    Route::get('/karyawan', [KaryawanController::class, 'index']);
    Route::get('/karyawan/{nik}/resetpassword', [KaryawanController::class, 'resetpassword']);

    //Konfigruasi Jam Kerja
    Route::get('/konfigurasi/{nik}/setjamkerja', [KonfigurasiController::class, 'setjamkerja']);
    Route::post('/konfigurasi/storesetjamkerja', [KonfigurasiController::class, 'storesetjamkerja']);
    Route::post('/konfigurasi/updatesetjamkerja', [KonfigurasiController::class, 'updatesetjamkerja']);
    Route::post('/konfigurasi/storesetjamkerjabydate', [KonfigurasiController::class, 'storesetjamkerjabydate']);
    Route::get('/konfigurasi/{nik}/{bulan}/{tahun}/getjamkerjabydate', [KonfigurasiController::class, 'getjamkerjabydate']);
    Route::post('/konfigurasi/deletejamkerjabydate', [KonfigurasiController::class, 'deletejamkerjabydate']);
    //Presensi
    Route::get('/presensi/monitoring', [PresensiController::class, 'monitoring']);
    Route::post('/getpresensi', [PresensiController::class, 'getpresensi']);
    Route::post('/tampilkanpeta', [PresensiController::class, 'tampilkanpeta']);
    Route::get('/presensi/laporan', [PresensiController::class, 'laporan']);
    Route::post('/presensi/cetaklaporan', [PresensiController::class, 'cetaklaporan']);
    Route::get('/presensi/rekap', [PresensiController::class, 'rekap']);
    Route::post('/presensi/cetakrekap', [PresensiController::class, 'cetakrekap']);

    Route::get('/presensi/izinsakit', [PresensiController::class, 'izinsakit']);

    Route::post('/koreksipresensi', [PresensiController::class, 'koreksipresensi']);
    Route::post('/storekoreksipresensi', [PresensiController::class, 'storekoreksipresensi']);

    // Tiket Kendala Absen & Log Audit Koreksi Presensi (Admin)
    Route::get('/presensi/kendala-absen', [KendalaController::class, 'adminIndex']);
    Route::post('/presensi/kendala-absen/{id}/proses', [KendalaController::class, 'adminProses']);
    Route::get('/presensi/log-koreksi', [KendalaController::class, 'logKoreksi']);

    // Penggajian, Master Gaji, Slip Gaji & Pinjaman/Kasbon: HANYA Superadmin (masaditfb@gmail.com)
    Route::middleware(['superadmin'])->group(function () {
    // Penggajian & Slip Gaji
    Route::get('/gaji', [GajiController::class, 'index']);
    Route::post('/gaji/storeperiode', [GajiController::class, 'storePeriode']);
    Route::get('/gaji/periode/{id}', [GajiController::class, 'showPeriode']);
    Route::get('/gaji/edit/{id}', [GajiController::class, 'editDetail']);
    Route::post('/gaji/update/{id}', [GajiController::class, 'updateDetail']);
    Route::post('/gaji/delete/{id}', [GajiController::class, 'deleteDetail']);
    Route::post('/gaji/periode/{id}/delete', [GajiController::class, 'deletePeriode']);
    Route::post('/gaji/periode/{id}/regenerate', [GajiController::class, 'regeneratePeriode']);
    Route::post('/gaji/periode/{id}/sync-master', [GajiController::class, 'syncPeriodeFromMaster']);
    Route::get('/gaji/cetak/{id}', [GajiController::class, 'cetakSlip']);
    Route::get('/gaji/download-pdf/{id}', [GajiController::class, 'downloadPdf']);
    Route::match(['get', 'post'], '/gaji/kirimwa/{id}', [GajiController::class, 'kirimWa']);
    Route::post('/gaji/kirimwa-semua/{periode_id}', [GajiController::class, 'kirimWaSemua']);
    Route::post('/gaji/reset-link/{id}', [GajiController::class, 'resetLink']);
    Route::post('/gaji/reset-link-semua/{periode_id}', [GajiController::class, 'resetLinkSemua']);
    Route::get('/gaji/master/sync-excel', [GajiController::class, 'syncMasterExcel']);
    Route::get('/gaji/master', [GajiController::class, 'master']);
    Route::post('/gaji/master/{nik}/update', [GajiController::class, 'updateMaster']);

    // Modul Pinjaman / Kasbon & Cicilan (Admin)
    Route::get('/pinjaman', [PinjamanController::class, 'index']);
    Route::post('/pinjaman/store', [PinjamanController::class, 'store']);
    Route::get('/pinjaman/{id}', [PinjamanController::class, 'show']);
    Route::post('/pinjaman/{id}/update', [PinjamanController::class, 'update']);
    Route::post('/pinjaman/{id}/angsuran', [PinjamanController::class, 'storeAngsuran']);
    Route::post('/pinjaman/angsuran/{id}/delete', [PinjamanController::class, 'deleteAngsuran']);
    Route::post('/pinjaman/{id}/delete', [PinjamanController::class, 'destroy']);
    });

    // Papan Pengumuman Yayasan (Admin)
    Route::get('/pengumuman', [PengumumanController::class, 'index']);
    Route::post('/pengumuman/store', [PengumumanController::class, 'store']);
    Route::get('/pengumuman/{id}', [PengumumanController::class, 'show']);
    Route::post('/pengumuman/{id}/update', [PengumumanController::class, 'update']);
    Route::post('/pengumuman/{id}/delete', [PengumumanController::class, 'destroy']);
});


//ROute yang Hanya bisa di akses oleh Administrator
Route::group(['middleware' => ['role:administrator,user']], function () {



    //Karyawan

    Route::post('/karyawan/store', [KaryawanController::class, 'store']);
    Route::post('/karyawan/edit', [KaryawanController::class, 'edit']);
    Route::post('/karyawan/{nik}/update', [KaryawanController::class, 'update']);
    Route::post('/karyawan/{nik}/delete', [KaryawanController::class, 'delete']);
    Route::get('/karyawan/{nik}/lockandunlocklocation', [KaryawanController::class, 'lockandunlocklocation']);
    Route::get('/karyawan/{nik}/lockandunlockjamkerja', [KaryawanController::class, 'lockandunlockjamkerja']);
    //Departemen
    Route::get('/departemen', [DepartemenController::class, 'index'])->middleware('permission:view-departemen,user');;
    Route::post('/departemen/store', [DepartemenController::class, 'store']);
    Route::post('/departemen/edit', [DepartemenController::class, 'edit']);
    Route::post('/departemen/{kode_dept}/update', [DepartemenController::class, 'update']);
    Route::post('/departemen/{kode_dept}/delete', [DepartemenController::class, 'delete']);

    //Presensi

    Route::post('/presensi/approveizinsakit', [PresensiController::class, 'approveizinsakit']);
    Route::get('/presensi/{kode_izin}/batalkanizinsakit', [PresensiController::class, 'batalkanizinsakit']);


    //Cabang
    Route::get('/cabang', [CabangController::class, 'index']);
    Route::post('/cabang/store', [CabangController::class, 'store']);
    Route::post('/cabang/edit', [CabangController::class, 'edit']);
    Route::post('/cabang/update', [CabangController::class, 'update']);
    Route::post('/cabang/{kode_cabang}/delete', [CabangController::class, 'delete']);

    //Konfigurasi

    Route::get('/konfigurasi/lokasikantor', [KonfigurasiController::class, 'lokasikantor']);
    Route::post('/konfigurasi/updatelokasikantor', [KonfigurasiController::class, 'updatelokasikantor']);

    Route::get('/konfigurasi/jamkerja', [KonfigurasiController::class, 'jamkerja']);
    Route::post('/konfigurasi/storejamkerja', [KonfigurasiController::class, 'storejamkerja']);
    Route::post('/konfigurasi/editjamkerja', [KonfigurasiController::class, 'editjamkerja']);
    Route::post('/konfigurasi/updatejamkerja', [KonfigurasiController::class, 'updatejamkerja']);

    Route::post('/konfigurasi/jamkerja/{kode_jam_kerja}/delete', [KonfigurasiController::class, 'deletejamkerja']);


    Route::get('/konfigurasi/jamkerjadept', [KonfigurasiController::class, 'jamkerjadept']);
    Route::get('/konfigurasi/jamkerjadept/create', [KonfigurasiController::class, 'createjamkerjadept']);
    Route::post('/konfigurasi/jamkerjadept/store', [KonfigurasiController::class, 'storejamkerjadept']);
    Route::get('/konfigurasi/jamkerjadept/{kode_jk_dept}/edit', [KonfigurasiController::class, 'editjamkerjadept']);
    Route::post('/konfigurasi/jamkerjadept/{kode_jk_dept}/update', [KonfigurasiController::class, 'updatejamkerjadept']);
    Route::get('/konfigurasi/jamkerjadept/{kode_jk_dept}/show', [KonfigurasiController::class, 'showjamkerjadept']);
    Route::get('/konfigurasi/jamkerjadept/{kode_jk_dept}/delete', [KonfigurasiController::class, 'deletejamkerjadept']);

    //User
    Route::get('/konfigurasi/users', [UserController::class, 'index']);
    Route::post('/konfigurasi/users/store', [UserController::class, 'store']);
    Route::post('/konfigurasi/users/edit', [UserController::class, 'edit']);
    Route::post('/konfigurasi/users/{id_user}/update', [UserController::class, 'update']);
    Route::post('/konfigurasi/users/{id_user}/delete', [UserController::class, 'delete']);


    //Harilibur

    Route::get('/konfigurasi/harilibur', [HariliburController::class, 'index']);
    Route::get('/konfigurasi/harilibur/create', [HariliburController::class, 'create']);
    Route::post('/konfigurasi/harilibur/store', [HariliburController::class, 'store']);
    Route::post('/konfigurasi/harilibur/edit', [HariliburController::class, 'edit']);
    Route::post('/konfigurasi/harilibur/{kode_libur}/update', [HariliburController::class, 'update']);
    Route::post('/konfigurasi/harilibur/{kode_libur}/delete', [HariliburController::class, 'delete']);
    Route::get('/konfigurasi/harilibur/{kode_libur}/setkaryawanlibur', [HariliburController::class, 'setkaryawanlibur']);
    Route::get('/konfigurasi/harilibur/{kode_libur}/setlistkaryawanlibur', [HariliburController::class, 'setlistkaryawanlibur']);
    Route::get('/konfigurasi/harilibur/{kode_libur}/getsetlistkaryawanlibur', [HariliburController::class, 'getsetlistkaryawanlibur']);
    Route::post('/konfigurasi/harilibur/storekaryawanlibur', [HariliburController::class, 'storekaryawanlibur']);
    Route::post('/konfigurasi/harilibur/removekaryawanlibur', [HariliburController::class, 'removekaryawanlibur']);
    Route::get('/konfigurasi/harilibur/{kode_libur}/getkaryawanlibur', [HariliburController::class, 'getkaryawanlibur']);
    //Cuti

    Route::get('/cuti', [CutiController::class, 'index']);
    Route::post('/cuti/store', [CutiController::class, 'store']);
    Route::post('/cuti/edit', [CutiController::class, 'edit']);
    Route::post('/cuti/{kode_cuti}/update', [CutiController::class, 'update']);
    Route::post('/cuti/{kode_cuti}/delete', [CutiController::class, 'delete']);
});


Route::get('/createrolepermission', function () {

    try {
        Role::create(['name' => 'admin departemen']);
        // Permission::create(['name' => 'view-karyawan']);
        // Permission::create(['name' => 'view-departemen']);
        echo "Sukses";
    } catch (\Exception $e) {
        echo "Error";
    }
});


Route::get('/give-user-role', function () {
    try {
        $user = User::findorfail(1);
        $user->assignRole('administrator');
        echo "Sukses";
    } catch (\Exception $e) {
        //throw $th;
        echo "Error";
    }
});


Route::get('/give-role-permission', function () {
    try {
        $role = Role::findorfail(1);
        $role->givePermissionTo('view-departemen');
        echo "Sukses";
    } catch (\Exception $e) {
        //throw $th;
        echo "Error";
    }
});
