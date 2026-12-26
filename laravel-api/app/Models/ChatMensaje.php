<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Mensaje de un chat: solo texto, no se corrige ni se borra. */
class ChatMensaje extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
