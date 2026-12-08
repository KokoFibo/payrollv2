<?php

use Illuminate\Support\Facades\File;

test('database schema changes stay in their parent migrations', function () {
    $addMigrations = collect(File::files(database_path('migrations')))
        ->map(fn ($file): string => $file->getFilename())
        ->filter(fn (string $filename): bool => preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_add_/', $filename) === 1)
        ->values()
        ->all();

    expect($addMigrations)->toBe([]);
});
