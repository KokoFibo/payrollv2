<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guide page is available to payroll admin roles', function (int $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)
        ->get(route('admin.guide.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Panduan/Index'));
})->with([
    'admin' => [5],
    'senior admin' => [6],
    'super admin' => [7],
    'developer' => [8],
]);

test('guide page requires an authenticated user', function () {
    $this->get(route('admin.guide.index'))
        ->assertRedirect(route('login'));
});

test('guide page rejects roles without payroll access', function () {
    $user = User::factory()->create(['role' => 4]);

    $this->actingAs($user)
        ->get(route('admin.guide.index'))
        ->assertForbidden();
});

test('attendance schedule guide workbook contains the QC aging rules', function () {
    $user = User::factory()->create(['role' => 5]);
    $response = $this->actingAs($user)
        ->get(route('admin.attendance.schedule-guide.download'))
        ->assertOk();
    $path = tempnam(sys_get_temp_dir(), 'attendance-guide-');
    file_put_contents($path, $response->baseResponse->getContent());
    $archive = new ZipArchive;

    expect($archive->open($path))->toBeTrue();
    $sharedStrings = $archive->getFromName('xl/sharedStrings.xml');
    $rulesSheet = $archive->getFromName('xl/worksheets/sheet2.xml');
    $archive->close();
    unlink($path);

    expect($sharedStrings.$rulesSheet)
        ->toContain('8 jam kerja + 2 jam OT')
        ->toContain('SO 04:00-04:29 mengurangi OT 1 jam')
        ->toContain('Denda keterlambatan hanya berlaku jika SO sebelum 16:00')
        ->toContain('Bonus malam tidak diberikan jika pulang sebelum 05:00')
        ->toContain('First in, first out, second in, dan second out wajib');
});
