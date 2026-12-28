<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/** Laboratorio cliente al que BIOLAB le maquila estudios. */
class Laboratorio extends Model
{
    protected $fillable = ['nombre', 'contacto', 'telefono', 'email', 'usuario', 'password', 'activo'];

    // El logo (base64) no debe viajar en listados
    protected $hidden = ['password', 'logo'];

    protected $casts = ['activo' => 'boolean'];

    public function setPasswordAttribute(?string $value): void
    {
        $this->attributes['password'] = $value === null || $value === '' ? null : Hash::make($value);
    }

    public function reportes()
    {
        return $this->hasMany(Reporte::class);
    }

    public function precios()
    {
        return $this->hasMany(LaboratorioPrecio::class);
    }

    /** Precio de cada estudio para este laboratorio; sin precio propio, el de BIOLAB. */
    public function preciosPara(iterable $estudioIds): array
    {
        $ids = collect($estudioIds)->all();

        return Estudio::whereIn('id', $ids)->pluck('precio', 'id')
            ->replace($this->precios()->whereIn('estudio_id', $ids)->pluck('precio', 'estudio_id'))
            ->map(fn ($precio) => (float) $precio)
            ->all();
    }
}
