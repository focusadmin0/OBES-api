<?php

namespace App\Models;

use App\Enums\UserStatus;
use App\Enums\UserType;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * last_login_at is left out on purpose: only the login code sets it.
     */
    protected $fillable = [
        'username',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'password',
        'user_type',
        'status',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'user_type' => UserType::class,
            'status' => UserStatus::class,
        ];
    }

    /**
     * $user->full_name  →  "Juan Santos Dela Cruz"
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn () => collect([
            $this->first_name,
            $this->middle_name,
            $this->last_name,
        ])->filter()->implode(' '));
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    /**
     * Departments where this user is the dean.
     *
     * @return HasMany<Department, $this>
     */
    public function deanOfDepartments(): HasMany
    {
        return $this->hasMany(Department::class, 'dean_user_id');
    }

    /**
     * Programs where this user is the program chair.
     *
     * @return HasMany<Program, $this>
     */
    public function chairedPrograms(): HasMany
    {
        return $this->hasMany(Program::class, 'chair_user_id');
    }

    /**
     * The faculty profile, when this user is a faculty member.
     *
     * @return HasOne<Faculty, $this>
     */
    public function facultyProfile(): HasOne
    {
        return $this->hasOne(Faculty::class);
    }

    /**
     * The student profile, when this user is a student.
     *
     * @return HasOne<Student, $this>
     */
    public function studentProfile(): HasOne
    {
        return $this->hasOne(Student::class);
    }

    /**
     * User::active()->get()
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', UserStatus::Active);
    }
}
