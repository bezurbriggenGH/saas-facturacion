<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de cada notificación recibida de la pasarela, para procesarla una sola vez. */
class WebhookEvent extends Model
{
    protected $fillable = ['provider', 'event_id', 'payload', 'result'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
