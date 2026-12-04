<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BranchScoped;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use Auditable, BelongsToOrganization, BranchScoped;

    protected $guarded = ['id'];
    protected $casts = ['due_date' => 'date', 'completed_at' => 'datetime'];
    public const STATUSES = ['open' => 'Открыта', 'in_progress' => 'В процессе', 'done' => 'Выполнена'];

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'done' && $this->due_date && $this->due_date->isPast() && ! $this->due_date->isToday();
    }
}
