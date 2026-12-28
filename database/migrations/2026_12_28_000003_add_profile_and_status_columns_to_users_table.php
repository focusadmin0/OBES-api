<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E2-S2-T2: profile and status columns on users.
 *
 * Follows the team's Data Dictionary (Module 1: Users & Access):
 *   username      unique sign-in name (web app and kiosk)
 *   first_name, middle_name, last_name  (replace Laravel's single "name")
 *   user_type     staff / faculty / student
 *   status        active / inactive
 *   last_login_at last successful login
 *
 * employee_no lives on `faculty` and student_no lives on `students` (E2-S4),
 * not here, so they stay one-to-one with their profile tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Add the new columns. Names start nullable so existing rows don't fail.
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable();
            $table->string('first_name', 100)->nullable();
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('user_type', 20)->default('staff');
            $table->string('status', 20)->default('active');
            $table->timestamp('last_login_at')->nullable();

            $table->index(['user_type', 'status']);
        });

        // 2. Fill existing rows: old "name" goes to first_name, email becomes the username.
        DB::table('users')
            ->whereNull('first_name')
            ->update([
                'first_name' => DB::raw('name'),
                'last_name' => '',
            ]);

        DB::table('users')
            ->whereNull('username')
            ->update(['username' => DB::raw('left(email, 50)')]);

        // 3. Make username and names required, username unique, and drop the old column.
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable(false)->change();
            $table->string('first_name', 100)->nullable(false)->change();
            $table->string('last_name', 100)->nullable(false)->change();
            $table->unique('username');
            $table->dropColumn('name');
        });

        // 4. Let PostgreSQL itself reject values outside the allowed lists.
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_user_type_check CHECK (user_type IN ('staff', 'faculty', 'student'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_status_check CHECK (status IN ('active', 'inactive'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_user_type_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_status_check');

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable();
        });

        DB::table('users')->update([
            'name' => DB::raw("trim(concat_ws(' ', first_name, middle_name, last_name))"),
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
            $table->dropIndex(['user_type', 'status']);
            $table->dropUnique(['username']);
            $table->dropColumn([
                'username',
                'first_name',
                'middle_name',
                'last_name',
                'user_type',
                'status',
                'last_login_at',
            ]);
        });
    }
};
