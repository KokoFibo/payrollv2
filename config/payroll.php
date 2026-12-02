<?php

return [
    'company_code' => env('PAYROLL_COMPANY_CODE', 'factory'),
    'company_name' => env('PAYROLL_COMPANY_NAME', 'Yifang Factory'),
    'seed_user_password' => env('PAYROLL_SEED_USER_PASSWORD', '12345678'),
    'currency' => 'IDR',
    'files' => [
        'visibility' => env('PAYROLL_FILE_VISIBILITY', 'private'),
        'url_ttl_minutes' => (int) env('PAYROLL_FILE_URL_TTL_MINUTES', 10),
        'legacy_prefix' => env('PAYROLL_FILE_LEGACY_PREFIX', 'Applicants'),
    ],
    'applicant_document_labels' => [
        'ktp' => 'KTP / Passport',
        'kk' => 'Kartu Keluarga',
        'ijazah' => 'Ijazah',
        'nilai' => 'Transkrip Nilai / SKHUN',
        'cv' => 'CV',
        'pasfoto' => 'Pas Foto',
        'npwp' => 'NPWP',
        'sertifikat' => 'Sertifikat',
        'paklaring' => 'Paklaring',
        'bpjs' => 'BPJS Ketenagakerjaan',
        'skck' => 'SKCK',
        'bri' => 'Buku Tabungan BRI',
    ],
    'employee_documents' => [
        'ktp' => ['label' => 'KTP / Passport', 'required' => true, 'max_files' => 2, 'hint' => 'Foto KTP atau halaman data paspor.'],
        'kk' => ['label' => 'Kartu Keluarga', 'required' => true, 'max_files' => 2, 'hint' => 'Kartu keluarga terbaru.'],
        'ijazah' => ['label' => 'Ijazah', 'required' => true, 'max_files' => 3, 'hint' => 'Ijazah pendidikan terakhir.'],
        'nilai' => ['label' => 'Transkrip Nilai / SKHUN', 'required' => true, 'max_files' => 3, 'hint' => 'Transkrip nilai atau SKHUN.'],
        'cv' => ['label' => 'CV', 'required' => true, 'max_files' => 5, 'hint' => 'CV terbaru.'],
        'pasfoto' => ['label' => 'Pas Foto', 'required' => true, 'max_files' => 1, 'hint' => 'Foto formal dengan latar polos.'],
        'npwp' => ['label' => 'NPWP', 'required' => false, 'max_files' => 1, 'hint' => 'Dokumen NPWP jika tersedia.'],
        'sertifikat' => ['label' => 'Sertifikat', 'required' => false, 'max_files' => 5, 'hint' => 'Sertifikat pelatihan atau keahlian.'],
        'paklaring' => ['label' => 'Paklaring', 'required' => false, 'max_files' => 3, 'hint' => 'Surat keterangan kerja sebelumnya.'],
        'bpjs' => ['label' => 'BPJS Ketenagakerjaan', 'required' => false, 'max_files' => 2, 'hint' => 'Kartu atau saldo BPJS Ketenagakerjaan.'],
        'skck' => ['label' => 'SKCK', 'required' => false, 'max_files' => 1, 'hint' => 'SKCK yang masih berlaku.'],
        'bri' => ['label' => 'Buku Tabungan BRI', 'required' => false, 'max_files' => 1, 'hint' => 'Halaman depan buku tabungan BRI.'],
    ],
    'employee_document_upload' => [
        'max_size_kb' => 10240,
        'extensions' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
    ],
    'settings' => [
        'general' => [
            'company_name' => [
                'label' => 'Nama Organisasi',
                'value' => env('PAYROLL_COMPANY_NAME', 'Yifang Factory'),
                'type' => 'string',
            ],
            'locale' => [
                'label' => 'Bahasa',
                'value' => 'id',
                'type' => 'string',
            ],
            'timezone' => [
                'label' => 'Zona Waktu',
                'value' => 'Asia/Jakarta',
                'type' => 'string',
            ],
        ],
        'payroll' => [
            'cutoff_start_day' => [
                'label' => 'Tanggal Awal Cutoff',
                'value' => '25',
                'type' => 'integer',
            ],
            'cutoff_end_day' => [
                'label' => 'Tanggal Akhir Cutoff',
                'value' => '24',
                'type' => 'integer',
            ],
            'pay_date' => [
                'label' => 'Tanggal Pembayaran',
                'value' => '25',
                'type' => 'integer',
            ],
            'global_mutation_lock' => [
                'label' => 'Kunci Semua Perubahan',
                'value' => '0',
                'type' => 'boolean',
            ],
        ],
        'attendance' => [
            'work_start_time' => [
                'label' => 'Jam Masuk',
                'value' => '08:00',
                'type' => 'string',
            ],
        ],
    ],
];
