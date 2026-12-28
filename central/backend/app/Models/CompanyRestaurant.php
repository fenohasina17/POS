<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyRestaurant extends Model
{
    public $timestamps = false;
    public $incrementing = false;

    protected $primaryKey = 'restaurant_id';
    protected $keyType = 'string';
    protected $fillable = ['restaurant_id', 'company_id'];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
