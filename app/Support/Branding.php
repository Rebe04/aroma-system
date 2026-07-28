<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Los datos del negocio que van en los documentos que salen del sistema.
 *
 * No se congelan en cada pago, a diferencia del desglose: si cambia el NIT
 * o el logo, reimprimir un desprendible viejo con los datos nuevos es lo
 * correcto. Sigue siendo el mismo negocio, y lo que tiene que quedar fijo
 * es la plata, no el membrete.
 */
class Branding
{
    /** @return array{name: string, nit: ?string, logo: ?string} */
    public static function current(): array
    {
        return [
            'name' => Setting::get('business_name') ?: 'Aroma',
            'nit' => Setting::get('business_nit') ?: null,
            'logo' => self::logoDataUri(),
        ];
    }

    /**
     * El logo incrustado en base64, leido del disco.
     *
     * dompdf no descarga imagenes remotas a menos que se le habilite
     * isRemoteEnabled, y habilitarlo convertiria cualquier <img> de una
     * plantilla en una peticion saliente del servidor. Leer el archivo
     * evita esa superficie por completo y ademas funciona sin red.
     */
    private static function logoDataUri(): ?string
    {
        $path = Setting::get('business_logo_path');

        if ($path === null || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('public')->get($path));
    }
}
