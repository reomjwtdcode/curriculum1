<?php

namespace App\Models\Cais;

use Illuminate\Database\Eloquent\Model;

abstract class CaisModel extends Model
{
    protected $fillable = [];

    /** The CAIS connection (config `curriculum.connection`), unless the model names its own. */
    public function getConnectionName()
    {
        return $this->connection ?? config('curriculum.connection');
    }
}
