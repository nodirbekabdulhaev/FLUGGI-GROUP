<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Внешняя съёмка: дата и слоты дня, статус согласования, нужная аппаратура. */
class Shoot extends Model
{
    use SoftDeletes;

    protected $table = 'shoots';

    protected $casts = ['date' => 'date', 'decided_at' => 'datetime', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'deleted_at' => 'datetime'];

    public function equipment(): BelongsToMany
    {
        return $this->belongsToMany(ShootEquipment::class, 'shoot_equipment_items', 'shoot_id', 'equipment_id')->withPivot('qty')->withTrashed();
    }

    public function proposedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by_id');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_id');
    }

    /** «10:00–12:00». */
    public function timeLabel(): string
    {
        return substr((string) $this->start_time, 0, 5).'–'.substr((string) $this->end_time, 0, 5);
    }
}
