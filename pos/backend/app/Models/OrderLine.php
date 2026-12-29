<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderLine extends Model
{
    use HasFactory;
    // Les attributs qui peuvent être assignés en masse
    protected $fillable = [
        'sale_id',
        'product_id',
        'quantity',
        'price',
        'total',
        'service_type', // sur_place | a_emporter (Sale::SERVICE_TYPES)
    ];

    /**
     * Le Central doit retirer cette ligne de ses rapports. Supprimer donc les
     * lignes une à une (each->delete()) : une suppression groupée, ou en
     * cascade par la base, ne passe pas ici.
     */
    protected static function booted(): void
    {
        static::deleted(fn (OrderLine $line) => DeletedOrderLine::create(['id' => $line->id, 'sale_id' => $line->sale_id]));
    }

    // Relation avec le modèle Sale
    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }
    public function product()
{
    return $this->belongsTo(Product::class);
}

}
