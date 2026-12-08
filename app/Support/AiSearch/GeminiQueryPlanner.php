<?php

namespace App\Support\AiSearch;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class GeminiQueryPlanner
{
    public function __construct(
        private AiSearchSchema $schema,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    public function plan(
        string $scope,
        string $prompt,
        User $user,
        array $context = [],
    ): array {
        $apiKey = trim((string) config('services.gemini.api_key', ''));
        $model = trim((string) config('services.gemini.model', ''));

        if ($apiKey === '' || $model === '') {
            throw ValidationException::withMessages([
                'prompt' => 'GEMINI_API_KEY atau GEMINI_MODEL belum dikonfigurasi.',
            ]);
        }

        $fields = $this->schema->aiFields($scope, $user);
        $scopeDescription = $scope === AiSearchSchema::Employee
            ? 'Scope ini HANYA untuk pertanyaan tentang profil, status, organisasi, pendidikan, dan kompensasi karyawan. Jangan menampilkan daftar record attendance. Gunakan field count attendance hanya jika pengguna meminta jumlah. Default hanya karyawan berstatus aktif (PKWT/PKWTT) kecuali user secara eksplisit meminta status lain.'
            : 'Scope ini HANYA untuk pertanyaan tentang record attendance, punch, jam kerja, lembur, keterlambatan, review, import attendance, dan kalender kerja. Jangan menjawab pertanyaan profil karyawan yang tidak berkaitan dengan attendance. Relasi employee hanya boleh dipakai untuk melengkapi identitas dan organisasi record attendance. Default hanya attendance milik karyawan aktif (PKWT/PKWTT) kecuali user secara eksplisit meminta status karyawan lain.';
        $contextDescription = $scope === AiSearchSchema::Attendance
            && filled($context['attendance_date'] ?? null)
                ? "\nTanggal attendance yang sedang dipilih di halaman: {$context['attendance_date']}."
                    .' Jika pengguna menyebut hari ini, tanggal ini, atau tidak menyebut tanggal lain,'
                    .' gunakan tanggal tersebut sebagai filter attendance_date. Jika prompt menyebut tanggal lain,'
                    .' gunakan tanggal yang disebut pengguna.'
                : '';
        $attendanceGuidance = $scope === AiSearchSchema::Attendance
            ? <<<'PROMPT'

Kamus istilah attendance yang wajib dipakai:
- first_in = jam masuk kerja.
- first_out = jam keluar kerja menuju istirahat, bukan jam pulang kerja.
- second_in = jam kembali masuk kerja setelah istirahat.
- second_out = jam pulang kerja reguler. Istilah "jam pulang" atau "checkout" memakai field ini.
- overtime_in = jam mulai lembur atau OT in.
- overtime_out = jam selesai lembur atau OT out.
- last_out = punch keluar terakhir. Gunakan hanya jika pengguna meminta keluar terakhir, bukan untuk jam pulang biasa.
- expected_check_in = jadwal masuk kerja.
- expected_check_out = jadwal pulang kerja.
- worked_hours = jam kerja aktual. overtime_hours = jam lembur.
- late_minutes = menit terlambat. early_leave_minutes = menit pulang awal.
- has_missing_punch = punch belum lengkap. requires_review = attendance perlu review.
- shift day = shift pagi. shift night = shift malam.

Aturan membaca jadwal:
- Jadwal dan punch aktual adalah hal berbeda. expected_check_in dan expected_check_out adalah jadwal yang sudah dihitung sistem untuk tanggal dan karyawan tersebut.
- Jangan menganggap semua karyawan memakai jadwal 08:00-17:00. Jadwal dapat berbeda karena profile, hari, shift, hari libur, pengecualian kalender, jadwal khusus, atau jadwal Ramadan.
- Day offset 1 atau keterangan +1d berarti punch terjadi pada hari berikutnya, terutama untuk shift malam.
- Istirahat dibaca dari pasangan first_out dan second_in. Jam pulang tidak boleh diambil dari first_out.
- "Lembur" mengacu pada overtime_hours, overtime_in, atau overtime_out sesuai konteks. "Jam kerja" mengacu pada worked_hours.
- Jika pengguna meminta data terlambat, gunakan late_minutes atau status terkait. Jika meminta pulang awal, gunakan early_leave_minutes.
PROMPT
            : '';
        $instruction = <<<'PROMPT'
Kamu adalah query planner untuk aplikasi payroll. Kamu tidak memiliki akses database dan tidak boleh mengarang field.
Hasilkan HANYA JSON object dengan bentuk:
{
  "select": ["field_key"],
  "filters": [{"field": "field_key", "operator": "=", "value": "..."}],
  "sorts": [{"field": "field_key", "direction": "asc"}]
}
Operator yang diizinkan: =, !=, >, >=, <, <=, like, in, between, is_null, not_null.
Untuk operator "in", value wajib berupa array JSON dengan minimal satu nilai.
Untuk operator "between", value wajib berupa array JSON berisi tepat dua nilai.
Pilih maksimal 12 select fields. Kosongkan filters atau sorts jika tidak diperlukan.
Gunakan nama field_key persis dari daftar. Jangan menulis SQL, nama tabel, join, atau field lain.
PROMPT;
        $payload = [
            'contents' => [[
                'parts' => [[
                    'text' => $instruction
                        ."\nScope: {$scope}\nDeskripsi: {$scopeDescription}"
                        .$contextDescription
                        .$attendanceGuidance
                        ."\nField tersedia:\n".json_encode($fields, JSON_THROW_ON_ERROR)
                        ."\nPermintaan user:\n{$prompt}",
                ]],
            ]],
            'generationConfig' => [
                'temperature' => 0,
                'responseMimeType' => 'application/json',
            ],
        ];
        $baseUrl = rtrim((string) config(
            'services.gemini.base_url',
            'https://generativelanguage.googleapis.com/v1beta',
        ), '/');

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $apiKey])
                ->acceptJson()
                ->timeout((int) config('services.gemini.timeout', 45))
                ->post("{$baseUrl}/models/{$model}:generateContent", $payload)
                ->throw();
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'prompt' => 'Gemini gagal membuat query: '.$exception->getMessage(),
            ]);
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');

        if (! is_string($text) || trim($text) === '') {
            throw new RuntimeException('Gemini tidak mengembalikan query plan.');
        }

        $decoded = json_decode($this->stripCodeFence($text), true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'prompt' => 'Gemini mengembalikan query plan yang tidak valid.',
            ]);
        }

        return $decoded;
    }

    private function stripCodeFence(string $text): string
    {
        $text = trim($text);

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $text, $matches) === 1) {
            return $matches[1];
        }

        return $text;
    }
}
