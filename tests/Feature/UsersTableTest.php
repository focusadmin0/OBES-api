<?php

/**
 * E2-S2-T2: checks the users table changes.
 *
 * Needs PostgreSQL (the check constraints are PostgreSQL rules), and a
 * separate test database: RefreshDatabase wipes the database it runs on.
 * See phpunit.xml: DB_DATABASE must point to the test database.
 */

use App\Enums\UserStatus;
use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/** A valid row for raw inserts; override one field per test. */
function userRow(array $overrides = []): array
{
    return array_merge([
        'username' => 'jdelacruz',
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'email' => 'juan@example.com',
        'password' => Hash::make('password'),
    ], $overrides);
}

it('has the new columns and no old name column', function () {
    expect(Schema::hasColumns('users', [
        'username', 'first_name', 'middle_name', 'last_name',
        'user_type', 'status', 'last_login_at',
    ]))->toBeTrue()
        ->and(Schema::hasColumn('users', 'name'))->toBeFalse();
});

it('defaults a new user to staff and active', function () {
    $id = DB::table('users')->insertGetId(userRow());

    $row = DB::table('users')->find($id);

    expect($row->user_type)->toBe('staff')
        ->and($row->status)->toBe('active')
        ->and($row->last_login_at)->toBeNull();
});

it('reads user_type and status back as enums', function () {
    $user = User::factory()->faculty()->create()->refresh();

    expect($user->user_type)->toBe(UserType::Faculty)
        ->and($user->status)->toBe(UserStatus::Active);
});

it('rejects a duplicate username', function () {
    User::factory()->create(['username' => 'jdelacruz']);
    User::factory()->create(['username' => 'jdelacruz']);
})->throws(UniqueConstraintViolationException::class);

it('rejects a user_type other than staff, faculty or student', function () {
    DB::table('users')->insert(userRow(['user_type' => 'admin']));
})->throws(QueryException::class);

it('rejects a status other than active or inactive', function () {
    DB::table('users')->insert(userRow(['status' => 'banned']));
})->throws(QueryException::class);

it('requires a first name', function () {
    DB::table('users')->insert(userRow(['first_name' => null]));
})->throws(QueryException::class);

it('requires a username', function () {
    DB::table('users')->insert(userRow(['username' => null]));
})->throws(QueryException::class);

it('lists only active users with User::active()', function () {
    $active = User::factory()->create();
    $inactive = User::factory()->inactive()->create();

    expect(User::active()->pluck('id')->all())->toBe([$active->id])
        ->and($active->isActive())->toBeTrue()
        ->and($inactive->isActive())->toBeFalse();
});

it('builds full_name and skips an empty middle name', function () {
    $withMiddle = User::factory()->make([
        'first_name' => 'Juan', 'middle_name' => 'Santos', 'last_name' => 'Dela Cruz',
    ]);
    $withoutMiddle = User::factory()->make([
        'first_name' => 'Maria', 'middle_name' => null, 'last_name' => 'Reyes',
    ]);

    expect($withMiddle->full_name)->toBe('Juan Santos Dela Cruz')
        ->and($withoutMiddle->full_name)->toBe('Maria Reyes');
});

it('hashes the password and hides it from JSON', function () {
    $user = User::factory()->create(['password' => 'secret123']);

    expect(Hash::check('secret123', $user->password))->toBeTrue()
        ->and($user->toArray())->not->toHaveKey('password');
});

it('can be rolled back and run again', function () {
    $file = glob(database_path('migrations/*_add_profile_and_status_columns_to_users_table.php'))[0];

    Artisan::call('migrate:rollback', ['--path' => $file, '--realpath' => true]);
    expect(Schema::hasColumn('users', 'name'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'username'))->toBeFalse();

    Artisan::call('migrate', ['--path' => $file, '--realpath' => true]);
    expect(Schema::hasColumn('users', 'username'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'name'))->toBeFalse();
});
