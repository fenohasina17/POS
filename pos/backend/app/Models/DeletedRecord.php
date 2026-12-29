<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Trace d'une suppression faite ici, gardée jusqu'à son envoi au Central et après. */
class DeletedRecord extends Model
{
    protected $fillable = ['resource', 'record'];

    protected $casts = ['record' => 'array'];
}
