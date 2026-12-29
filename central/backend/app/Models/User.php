<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['name', 'email', 'password', 'role', 'company_restricted'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'company_restricted' => 'boolean'];
    }

    public function companies()
    {
        return $this->belongsToMany(Company::class);
    }

    /** @return int[]|null null = toutes les sociétés, et les ventes sans société */
    public function allowedCompanyIds(): ?array
    {
        if ($this->role === 'admin' || !$this->company_restricted) {
            return null;
        }

        return $this->companies()->pluck('companies.id')->map(fn ($id) => (int) $id)->all();
    }
}
