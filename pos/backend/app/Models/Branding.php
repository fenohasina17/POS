<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Identité de la société de ce point de vente, reçue du Central. */
class Branding extends Model
{
    protected $fillable = ['version', 'name', 'palette', 'logo', 'ticket_logo'];

    protected $casts = ['palette' => 'array'];
}
