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
    ): array
    {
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
