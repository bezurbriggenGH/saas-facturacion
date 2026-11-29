<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'cuit', 'mp_access_token', 'mp_webhook_secret'];

    protected $hidden = ['mp_access_token', 'mp_webhook_secret'];

    protected function casts(): array
    {
        return [
            // Se guardan encriptadas con la APP_KEY: quien lea la base no ve las credenciales.
            'mp_access_token' => 'encrypted',
            'mp_webhook_secret' => 'encrypted',
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function hasPaymentCredentials(): bool
    {
        return filled($this->mp_access_token) && filled($this->mp_webhook_secret);
    }
}
