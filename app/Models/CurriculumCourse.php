<?php

namespace App\Models;

use App\Enums\Semester;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One course placed in a curriculum: when it is taken and its curriculum-map code (E2-S3-T4).
 *
 * It is a Pivot (with its own id) so it works both as the pivot of
 * Curriculum::courses() / Course::curricula() and as a model of its own;
 * curriculum_course_po (the curriculum map, E2-S6) will point to its id.
 *
 * @property int $id
 * @property int $curriculum_id
 * @property int $course_id
 * @property int $year_level
 * @property Semester $semester
 * @property string|null $map_code
 * @property int $sort_order
 */
class CurriculumCourse extends Pivot
{
    protected $table = 'curriculum_courses';

    public $incrementing = true;

    protected $fillable = [
        'curriculum_id',
        'course_id',
        'year_level',
        'semester',
        'map_code',
        'sort_order',
    ];

    /**
     * Matches the column default.
     */
    protected $attributes = [
        'sort_order' => 0,
    ];

    protected function casts(): array
    {
        return [
            'year_level' => 'integer',
            'semester' => Semester::class,
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Curriculum, $this>
     */
    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class);
    }

    /**
     * @return BelongsTo<Course, $this>
     */
    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
