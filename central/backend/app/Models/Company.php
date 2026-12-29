<?php

namespace App\Models;

use App\Services\BrandingService;
use Illuminate\Database\Eloquent\Model;

/**
 * Société (marque) : nom, logo et couleur appliqués aux caisses des points de
 * vente qui lui sont rattachés.
 */
class Company extends Model
{
    protected $fillable = ['name', 'primary_color', 'logo', 'ticket_logo', 'ticket_logo_custom'];

    protected $casts = ['ticket_logo_custom' => 'boolean', 'archived_at' => 'datetime'];

    public function restaurants()
    {
        return $this->hasMany(CompanyRestaurant::class);
    }

    /** Vrai si des ventes ou sessions lui sont rattachées. */
    public function hasActivity(): bool
    {
        foreach ([RemoteSale::class, RemoteCashRegisterSession::class, RemoteCashTransaction::class, RemoteOrderLine::class, RemoteSalePayment::class] as $model) {
            if ($model::withoutGlobalScope('company')->where('company_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Identité complète, telle que reçue par les caisses. */
    public function branding(): array
    {
        return [
            'name'        => $this->name,
            'palette'     => app(BrandingService::class)->palette($this->primary_color),
            'logo'        => $this->logo,
            'ticket_logo' => $this->ticket_logo,
        ];
    }
}
