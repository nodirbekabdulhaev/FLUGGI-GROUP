<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class SmsMessage extends Model
{
    use BelongsToOrganization;

    protected $guarded = ['id'];
    protected $casts = ['sent_at' => 'datetime'];

    public function recipient()
    {
        return $this->morphTo();
    }
}
