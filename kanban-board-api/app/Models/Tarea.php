<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tarea extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'titulo', 'clase_servicio', 'fecha_limite'];

    protected $attributes = [
        'estado' => 'creado',
        'version' => 1,
        'clase_servicio' => 'estandar',
        'archivada' => false,
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'fecha_limite' => 'date',
            'comprometida_en' => 'datetime',
            'finalizada_en' => 'datetime',
            'archivada' => 'boolean',
        ];
    }

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function movidaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'movida_por');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(Movimiento::class);
    }

    public function datosTablero(): array
    {
        $leadTimeMinutos = null;
        if ($this->comprometida_en !== null && $this->finalizada_en !== null) {
            $segundos = max(0, $this->comprometida_en->diffInSeconds($this->finalizada_en, false));
            $leadTimeMinutos = round($segundos / 60, 2);
        }

        return [
            'id' => $this->id,
            'titulo' => $this->titulo,
            'estado' => $this->estado,
            'version' => $this->version,
            'claseServicio' => $this->clase_servicio ?? 'estandar',
            'fechaLimite' => $this->fecha_limite?->toDateString(),
            'motivoBloqueo' => $this->motivo_bloqueo,
            'creadorId' => $this->user_id,
            'creador' => $this->creador->name,
            'movidaPor' => $this->movidaPor?->name,
            'creadaEn' => $this->created_at->toISOString(),
            'comprometidaEn' => $this->comprometida_en?->toISOString(),
            'finalizadaEn' => $this->finalizada_en?->toISOString(),
            'actualizadaEn' => $this->updated_at->toISOString(),
            'leadTimeMinutos' => $leadTimeMinutos,
        ];
    }
}
