<?php

namespace App\Models;

use App\Enums\Semester;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * One school year + semester (E2-S3-T1). Only one term can be active at a time.
 *
 * @property int $id
 * @property string $school_year
 * @property Semester $semester
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property bool $is_active
 * @property-read string $label
 */
class Term extends Model
{
    /**
     * is_active is left out on purpose: use activate(), which switches the old term off first.
     */
    protected $fillable = [
        'school_year',
        'semester',
        'start_date',
        'end_date',
    ];

    /**
     * Matches the column default: a new term is not active until activate() is called.
     */
    protected $attributes = [
        'is_active' => false,
    ];

    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /**
     * $term->label  →  "2027-2028 First Semester"
     */
    protected function label(): Attribute
    {
        return Attribute::get(fn () => "{$this->school_year} {$this->semester->label()}");
    }

    /**
     * Sections that exist in this term.
     *
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class);
    }


    /**
     * Term::active()->first()
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * The current term, or null if none is set yet.
     */
    public static function current(): ?self
    {
        return static::query()->active()->first();
    }

    /**
     * Make this the only active term. The database allows just one active term,
     * so the old one is switched off first, in the same transaction.
     */
    public function activate(): void
    {
        DB::transaction(function () {
            static::query()->active()->whereKeyNot($this->getKey())->update(['is_active' => false]);

            $this->forceFill(['is_active' => true])->save();
        });
    }

    /**
     * Terms in calendar order: 2027-2028 first, second, summer, then 2028-2029 ...
     */
    public function scopeChronological(Builder $query): void
    {
        $query->orderBy('school_year')->orderBy('semester');
    }
}
