<?php

use Illuminate\Support\Facades\DB;

it('uses the PostgreSQL test database', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::connection()->getDatabaseName())->toBe('OBES-test');
});

it('answers the health check', function () {
    $this->get('/up')->assertOk();
});
