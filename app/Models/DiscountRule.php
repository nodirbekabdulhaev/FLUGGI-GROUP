<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class DiscountRule extends Model
{
    use Auditable, BelongsToOrganization;

    protected $guarded = ['id'];
    protected $casts = ['targets' => 'array', 'value' => 'float', 'active_from' => 'date', 'active_to' => 'date', 'is_active' => 'boolean'];
    public const SCOPES = ['all' => 'Все ученики', 'group' => 'Группы', 'students' => 'Выбранные ученики'];
}
