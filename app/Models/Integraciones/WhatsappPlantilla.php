<?php

namespace App\Models\Integraciones;

use Illuminate\Database\Eloquent\Model;

/** Spec 117 — copia local de una plantilla de la cuenta de WhatsApp Business. */
class WhatsappPlantilla extends Model
{
    public const ESTADO_APROBADA = 'APPROVED';

    public const ESTADO_ELIMINADA = 'ELIMINADA';

    public const ENCABEZADO_DOCUMENTO = 'DOCUMENT';

    protected $table = 'wa_plantillas';

    protected $fillable = [
        'meta_id', 'nombre', 'idioma', 'categoria', 'estado', 'formato_parametros', 'tipo_encabezado',
        'cuerpo', 'variables', 'motivo_rechazo', 'sugerida_para', 'sincronizada_en',
    ];

    protected $casts = [
        'variables' => 'array',
        'sincronizada_en' => 'datetime',
    ];

    public function aprobada(): bool
    {
        return $this->estado === self::ESTADO_APROBADA;
    }

    public function conDocumento(): bool
    {
        return $this->tipo_encabezado === self::ENCABEZADO_DOCUMENTO;
    }

    public function esMarketing(): bool
    {
        return $this->categoria === 'MARKETING';
    }

    public function nombreConIdioma(): string
    {
        return $this->nombre.' ('.$this->idioma.')';
    }

    public function etiquetaEstado(): string
    {
        return match ($this->estado) {
            'APPROVED' => 'Aprobada',
            'PENDING', 'IN_APPEAL' => 'En revisión',
            'REJECTED' => 'Rechazada',
            'PAUSED' => 'Pausada',
            'DISABLED' => 'Deshabilitada',
            self::ESTADO_ELIMINADA => 'Eliminada en Meta',
            default => (string) $this->estado,
        };
    }

    /** @return array<int, string> */
    public function listaVariables(): array
    {
        return array_values(array_map('strval', $this->variables ?? []));
    }

    /** Extrae las variables de un texto de plantilla: `{{1}}`, `{{2}}` o `{{nombre}}`, sin repetir. */
    public static function extraerVariables(?string $texto): array
    {
        if (! $texto) {
            return [];
        }

        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $texto, $m);

        return array_values(array_unique($m[1]));
    }
}
