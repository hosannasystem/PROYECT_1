<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Conversación entre dos áreas o entre Logística y un proveedor. Reglas en Services\Chats. */
class Chat extends Model
{
    use PerteneceAEmpresa;

    protected $guarded = [];

    public function mensajes(): HasMany
    {
        return $this->hasMany(ChatMensaje::class)->orderBy('id');
    }
}
