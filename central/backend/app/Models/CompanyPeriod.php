<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Société d'un point de vente à partir d'une date (vide = depuis toujours). */
class CompanyPeriod extends Model
{
    public $timestamps = false;

    protected $fillable = ['restaurant_id', 'company_id', 'starts_at'];

    protected $casts = ['starts_at' => 'datetime'];
}
