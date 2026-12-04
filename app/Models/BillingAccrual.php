<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class BillingAccrual extends Model
{
    use Auditable, BelongsToOrganization;

    protected $guarded = ['id'];
    protected $casts = ['amount' => 'float'];
}
