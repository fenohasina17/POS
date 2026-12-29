<?php

namespace App\Models;

use App\Models\Concerns\LimitedToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RemoteOrderLine extends Model
{
    use LimitedToCompany;
    use SoftDeletes; // ligne supprimée sur la caisse

    public $timestamps = false;

    protected $fillable = [
        'terminal_id', 'restaurant_id', 'remote_id', 'sale_id_remote',
        'product_id_remote', 'product_name', 'category_name', 'quantity',
        'unit_price', 'total', 'service_type', 'remote_created_at', 'received_at',
    ];

    protected $casts = [
        'remote_created_at' => 'datetime',
        'received_at'       => 'datetime',
    ];

    /**
     * Articles réellement vendus : même règle que le chiffre d'affaires, sans
     * les ventes annulées ni les commandes pas encore encaissées.
     */
    public function scopeOfCompletedSales(Builder $query): void
    {
        $query->whereExists(fn ($sale) => $sale->from('remote_sales')
            ->whereColumn('remote_sales.terminal_id', 'remote_order_lines.terminal_id')
            ->whereColumn('remote_sales.remote_id', 'remote_order_lines.sale_id_remote')
            ->where('remote_sales.status', 'completed')
            ->whereNull('remote_sales.deleted_at'));
    }
}
