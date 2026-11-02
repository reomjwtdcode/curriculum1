<?php

namespace App\Models\Curriculum;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WorkingDraft extends Model
{
    protected $table = 'curriculum_working_drafts';

    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['id', 'user_id', 'program_key', 'payload'];
    protected $casts = ['payload' => 'array'];

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->getKey());
    }

    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }
}
