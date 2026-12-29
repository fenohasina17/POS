<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $fillable = ['ref', 'name', 'category_id', 'price', 'size', 'image', 'image_hash', 'all_companies'];

    protected $hidden = ['image'];

    protected $appends = ['has_image'];

    protected $casts = [
        'price' => 'decimal:2',
        'all_companies' => 'boolean',
    ];

    public function getHasImageAttribute(): bool
    {
        return $this->image !== null;
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /** Sociétés réglées sur ce produit, avec leur prix (vide = prix commun). */
    public function companies()
    {
        return $this->belongsToMany(Company::class)->withPivot('price');
    }

    /** Société vide (point de vente sans société) : produits vendus partout. */
    public function isSoldBy(?int $companyId): bool
    {
        return $this->all_companies
            || ($companyId !== null && $this->companies->contains('id', $companyId));
    }

    public function priceFor(?int $companyId): string
    {
        $price = $companyId === null ? null : $this->companies->firstWhere('id', $companyId)?->pivot->price;

        return $price === null ? $this->price : number_format((float) $price, 2, '.', '');
    }
}
