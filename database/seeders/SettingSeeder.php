<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Setting;

class SettingSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            // 1. Profil & Wilayah Desa Jarak
            [
                'key' => 'village.name',
                'value' => 'Desa Jarak',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nama resmi pemerintah desa',
            ],
            [
                'key' => 'village.district',
                'value' => 'Kecamatan Plosoklaten',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nama kecamatan wilayah desa',
            ],
            [
                'key' => 'village.regency',
                'value' => 'Kabupaten Kediri',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nama kabupaten wilayah desa',
            ],
            [
                'key' => 'village.province',
                'value' => 'Jawa Timur',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Provinsi wilayah desa',
            ],
            [
                'key' => 'village.postal_code',
                'value' => '64175',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Kode pos kantor desa',
            ],
            [
                'key' => 'village.office_address',
                'value' => 'Jl. Raya Jarak No. 12, Desa Jarak, Kec. Plosoklaten, Kab. Kediri',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Alamat kantor balai desa',
            ],
            [
                'key' => 'village.office_phone',
                'value' => '(0354) 7482910',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nomor telepon kantor balai desa',
            ],
            [
                'key' => 'village.whatsapp_center',
                'value' => '0812-3456-7890',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nomor WhatsApp resmi layanan aduan desa',
            ],
            [
                'key' => 'village.email',
                'value' => 'pemdes@jarak-kediri.desa.id',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Alamat surel resmi pemerintah desa',
            ],
            [
                'key' => 'village.operating_hours',
                'value' => 'Senin – Jumat: 08.00 – 15.30 WIB',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Jam operasional kantor balai desa',
            ],
            [
                'key' => 'village.head_name',
                'value' => 'Bpk. Drs. H. Supriyadi',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nama Kepala Desa Jarak aktif',
            ],
            [
                'key' => 'village.secretary_name',
                'value' => 'Bpk. Hendro Siswanto',
                'group' => 'village',
                'type' => 'string',
                'description' => 'Nama Sekretaris Desa Jarak aktif',
            ],
            [
                'key' => 'village.active_budget_year',
                'value' => '2026',
                'group' => 'village',
                'type' => 'integer',
                'description' => 'Tahun anggaran APBDes yang sedang berjalan',
            ],
            [
                'key' => 'village.coordinates',
                'value' => json_encode(['lat' => -7.904512, 'lng' => 112.189421]),
                'group' => 'village',
                'type' => 'json',
                'description' => 'Koordinat lintang dan bujur kantor desa Jarak',
            ],
            [
                'key' => 'letter.number_format',
                'value' => '[Format nomor surat]',
                'group' => 'letter',
                'type' => 'string',
                'description' => 'Format nomor surat pengantar ke dinas',
            ],
            [
                'key' => 'letter.signatory_name',
                'value' => '[Nama Kepala Desa]',
                'group' => 'letter',
                'type' => 'string',
                'description' => 'Nama penandatangan surat pengantar',
            ],
            [
                'key' => 'letter.signatory_title',
                'value' => 'Kepala Desa',
                'group' => 'letter',
                'type' => 'string',
                'description' => 'Jabatan penandatangan surat pengantar; default Kepala Desa',
            ],
            [
                'key' => 'letter.header_name',
                'value' => '[Nama kop Pemerintah Desa]',
                'group' => 'letter',
                'type' => 'string',
                'description' => 'Nama instansi pada kop surat pengantar',
            ],

            // 2. Pengaturan Notifikasi & Gateway
            [
                'key' => 'notification.whatsapp_enabled',
                'value' => '1',
                'group' => 'notification',
                'type' => 'boolean',
                'description' => 'Status aktif pengiriman notifikasi WhatsApp',
            ],
            [
                'key' => 'notification.simulation_mode',
                'value' => '1',
                'group' => 'notification',
                'type' => 'boolean',
                'description' => 'Mode simulasi sandbox WhatsApp tanpa memotong kuota gateway',
            ],
            [
                'key' => 'notification.auto_notify_kasun',
                'value' => '1',
                'group' => 'notification',
                'type' => 'boolean',
                'description' => 'Kirim notifikasi otomatis ke Kasun saat ada pengajuan baru di wilayahnya',
            ],
            [
                'key' => 'notification.auto_notify_applicant',
                'value' => '1',
                'group' => 'notification',
                'type' => 'boolean',
                'description' => 'Kirim notifikasi otomatis ke pelapor/warga saat status tiket berubah',
            ],

        ];

        foreach ($settings as $setting) {
            Setting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}
