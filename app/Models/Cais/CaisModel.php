<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Model;

abstract class CaisModel extends Model
{
    protected $fillable = [];

    public function getConnectionName()
    {
        return $this->connection ?? config('curriculum.connection');
    }
}
