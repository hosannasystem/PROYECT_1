<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial del kardex de EPP: qué se corrigió o borró, quién y cuándo. */
class EppCambio extends Model
{
    public const UPDATED_AT = null;

    public const ACCIONES = [
        'folio' => 'Cambió el número de folio',
        'folio_borrado' => 'Borró el folio',
        'item' => 'Corrigió el EPP',
        'item_borrado' => 'Borró el EPP',
        'entrega' => 'Corrigió la entrega',
        'entrega_borrada' => 'Borró la entrega',
    ];

    protected $table = 'epp_cambios';

    protected $fillable = [];

    protected function casts(): array
    {
        return ['folio' => 'integer', 'entrega' => 'integer', 'created_at' => 'datetime'];
    }
}
