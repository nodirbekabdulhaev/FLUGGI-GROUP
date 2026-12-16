<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

/** Аппаратура для съёмок (инвентаризация). */
class ShootEquipment extends Model
{
    use SoftDeletes;

    protected $table = 'shoot_equipment';

    protected $casts = ['quantity' => 'integer', 'is_active' => 'boolean', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'deleted_at' => 'datetime'];
}
