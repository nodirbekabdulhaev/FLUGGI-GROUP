<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class SmsTemplate extends Model
{
    use Auditable, BelongsToOrganization;

    protected $guarded = ['id'];
    public const STATUSES = ['draft' => 'Черновик', 'pending' => 'На модерации', 'approved' => 'Утверждён', 'rejected' => 'Отклонён'];
    protected $casts = ['is_shared' => 'boolean'];
}
