<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Trace d'une ligne supprimée, gardée jusqu'à son envoi au Central et après. */
class DeletedOrderLine extends Model
{
    public $incrementing = false;

    protected $fillable = ['id', 'sale_id'];
}
