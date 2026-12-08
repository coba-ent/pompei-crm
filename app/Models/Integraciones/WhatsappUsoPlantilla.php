<?php

namespace App\Models\Integraciones;

use App\Enums\Whatsapp\UsoPlantilla;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Spec 117 — plantilla asignada a un uso del CRM, con el dato que va en cada variable. */
class WhatsappUsoPlantilla extends Model
{
    protected $table = 'wa_usos_plantilla';

    protected $fillable = ['uso', 'plantilla_id', 'mapa_variables', 'actualizado_por'];

    protected $casts = [
        'uso' => UsoPlantilla::class,
        'mapa_variables' => 'array',
    ];

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(WhatsappPlantilla::class, 'plantilla_id');
    }

    public static function para(UsoPlantilla $uso): self
    {
        return static::query()->firstOrNew(['uso' => $uso->value]);
    }

    /**
     * Motivo por el que el uso todavía no puede usarse para enviar, o null si está listo.
     * Se recalcula siempre contra el estado vigente de la plantilla (que Meta puede pausar).
     */
    public function motivoNoListo(): ?string
    {
        $plantilla = $this->plantilla;

        if (! $plantilla) {
            return 'No hay una plantilla asignada a "'.$this->uso->etiqueta().'".';
        }

        if (! $plantilla->aprobada()) {
            return 'La plantilla "'.$plantilla->nombre.'" está '.mb_strtolower($plantilla->etiquetaEstado()).' en Meta: no se puede enviar hasta que esté aprobada.';
        }

        if ($this->uso->requiereDocumento() && ! $plantilla->conDocumento()) {
            return 'La plantilla "'.$plantilla->nombre.'" no tiene encabezado de documento (PDF).';
        }

        // Spec 118: un uso sin PDF (recordatorio de recambio) no puede completar un encabezado documento.
        if (! $this->uso->requiereDocumento() && $plantilla->conDocumento()) {
            return 'La plantilla "'.$plantilla->nombre.'" lleva un PDF de encabezado y "'.$this->uso->etiqueta().'" no manda documento.';
        }

        $mapa = $this->mapa_variables ?? [];
        foreach ($plantilla->listaVariables() as $variable) {
            $dato = $mapa[$variable] ?? null;
            if (! $dato || ! $this->uso->admiteDato($dato)) {
                return 'Falta elegir qué dato va en la variable {{'.$variable.'}} de la plantilla.';
            }
        }

        return null;
    }

    public function listo(): bool
    {
        return $this->motivoNoListo() === null;
    }
}
