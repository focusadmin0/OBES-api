<?php

namespace App\Models;

use App\Enums\RoomType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A classroom, lab or special room, e.g. MH501 (E2-S4-T3).
 *
 * @property int $id
 * @property int $building_id
 * @property string $code
 * @property string|null $name
 * @property array<int, string> $aliases other spellings from old loading sheets
 * @property RoomType $room_type
 * @property string|null $lab_type e.g. "computer"; empty on lecture rooms and general labs
 * @property int $capacity
 * @property int|null $floor
 * @property bool $is_active
 * @property-read string $display_name
 */
class Room extends Model
{
    protected $fillable = [
        'building_id',
        'code',
        'name',
        'aliases',
        'room_type',
        'lab_type',
        'capacity',
        'floor',
        'is_active',
    ];

    /**
     * Matches the column defaults, so a new model reads correctly before it is reloaded.
     */
    protected $attributes = [
        'aliases' => '[]',
        'room_type' => 'lecture',
        'capacity' => 40,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'aliases' => 'array',
            'room_type' => RoomType::class,
            'capacity' => 'integer',
            'floor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * $room->display_name  →  "EB301 (Computer Lab 1)", or just "MH501" when it has no name
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->name ? "{$this->code} ({$this->name})" : $this->code);
    }

    public function isLab(): bool
    {
        return $this->room_type === RoomType::Lab;
    }

    /**
     * Can this room hold the course's lab hours? It must be a lab, and when the course needs
     * a kind of lab (courses.required_lab_type), the room must be that kind.
     */
    public function suitsLabOf(Course $course): bool
    {
        return $this->isLab()
            && ($course->required_lab_type === null || $course->required_lab_type === $this->lab_type);
    }

    /**
     * Room::active()->get()  →  rooms usable this term
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Room::matching('smart lab')  →  rooms whose code or one of whose aliases is that name,
     * ignoring case and outer spaces. Used when importing old loading sheets.
     */
    public function scopeMatching(Builder $query, string $name): void
    {
        $name = trim($name);

        $query->where(fn (Builder $q) => $q
            ->whereRaw('lower(code) = lower(?)', [$name])
            ->orWhereRaw('EXISTS (SELECT 1 FROM jsonb_array_elements_text(aliases) AS alias WHERE lower(alias) = lower(?))', [$name]));
    }
}
