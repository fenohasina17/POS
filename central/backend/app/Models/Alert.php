<?php

namespace App\Models;

use App\Models\Concerns\LimitedToCompany;
use Illuminate\Database\Eloquent\Model;

class Alert extends Model
{
    use LimitedToCompany;

    protected $fillable = [
        'terminal_id', 'restaurant_id', 'type', 'severity', 'message', 'context', 'resolved_at', 'company_id',
    ];

    protected $casts = [
        'context'     => 'array',
        'resolved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Société du point de vente à l'ouverture de l'alerte, sauf si elle
        // est donnée (écart de caisse : celle de la session).
        static::creating(function (Alert $alert) {
            if (!array_key_exists('company_id', $alert->getAttributes())) {
                $alert->company_id = CompanyRestaurant::whereKey($alert->restaurant_id)->value('company_id');
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->whereNull('resolved_at');
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }
}
