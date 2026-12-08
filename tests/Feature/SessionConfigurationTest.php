<?php

test('admin web session cookie is isolated and lasts at least eight idle hours', function () {
    expect(config('session.cookie'))->toBe('payrollv2-session')
        ->and(config('session.lifetime'))->toBeGreaterThanOrEqual(480);
});
