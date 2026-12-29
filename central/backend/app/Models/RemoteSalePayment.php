<?php

namespace App\Models;

use App\Models\Concerns\LimitedToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class RemoteSalePayment extends Model
{
    use LimitedToCompany;
    use SoftDeletes; // paiement supprimé sur la caisse

    public $timestamps = false;

    protected $fillable = [
        'terminal_id', 'restaurant_id', 'remote_id', 'sale_id_remote',
        'payment_method_name', 'amount', 'remote_created_at', 'received_at',
    ];

    protected $casts = [
        'remote_created_at' => 'datetime',
        'received_at'       => 'datetime',
    ];
}
