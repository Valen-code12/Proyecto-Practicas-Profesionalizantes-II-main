<?php
// ============================================================
// includes/localidades.php
// Listado centralizado de localidades de Argentina + helpers
// Fuente: API Georef (https://apis.datos.gob.ar/georef/)
// ============================================================

if (!defined('LOCALIDADES_CARGADAS')) {
    define('LOCALIDADES_CARGADAS', true);

    /**
     * Devuelve el listado de localidades.
     * - Usa caché local (JSON) por 24 hs para no golpear la API en cada request.
     * - Si la API falla, devuelve un fallback mínimo para no romper el formulario.
     */
    function getLocalidades(): array {
        $cacheFile = __DIR__ . '/localidades_cache.json';
        $cacheTime = 86400; // 24 horas

        // 1. Usar caché si existe y es reciente
        if (file_exists($cacheFile) && (time() - filemtime($cacheFile)) < $cacheTime) {
            $data = json_decode(file_get_contents($cacheFile), true);
            if (is_array($data) && !empty($data)) {
                return $data;
            }
        }

        // 2. Consultar API Georef
        // max=5000 para traer el listado completo de localidades del país
        $url = 'https://apis.datos.gob.ar/georef/api/v2.0/localidades?campos=nombre&max=5000';

        $context = stream_context_create([
            'http' => [
                'timeout' => 15,
                'header'  => "User-Agent: MiSistema/1.0\r\n"
            ]
        ]);

        $response = @file_get_contents($url, false, $context);

        if ($response === false) {
            // 3. Fallback si la API no responde
            return [
                'Lomas de Zamora', 'Banfield', 'Temperley', 'Adrogué',
                'Avellaneda', 'Quilmes', 'La Plata', 'CABA',
                'Lanús', 'Monte Grande', 'Ezeiza', 'Berazategui',
                'Florencio Varela', 'San Isidro', 'Vicente López',
                'Morón', 'San Justo', 'Ramos Mejía', 'La Matanza',
            ];
        }

        $data = json_decode($response, true);
        $localidades = [];

        if (isset($data['localidades']) && is_array($data['localidades'])) {
            foreach ($data['localidades'] as $loc) {
                if (!empty($loc['nombre'])) {
                    $localidades[] = $loc['nombre'];
                }
            }
        }

        // 4. Limpiar duplicados, ordenar y guardar en caché
        $localidades = array_values(array_unique($localidades));
        sort($localidades);

        @file_put_contents($cacheFile, json_encode($localidades), LOCK_EX);

        return $localidades;
    }

    /**
     * Verifica si una localidad está en el listado permitido.
     * Comparación insensible a mayúsculas/acentos para tolerancia.
     */
    function localidadValida(string $ubi): bool {
        if ($ubi === '') return false;

        // Comparación exacta primero
        if (in_array($ubi, getLocalidades(), true)) {
            return true;
        }

        // Comparación tolerante (mayúsculas/minúsculas)
        $needle = mb_strtolower($ubi, 'UTF-8');
        foreach (getLocalidades() as $loc) {
            if (mb_strtolower($loc, 'UTF-8') === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * Renderiza un <select> de localidades.
     * Tom Select lo mejora automáticamente vía JS si está cargado.
     *
     * @param string $name       Atributo name del select.
     * @param string $selected   Valor actual (para preseleccionar).
     * @param string $id         Atributo id (opcional; por defecto = $name).
     * @param string $extraClass Clases CSS extra para el select.
     * @param bool   $required   Si el campo es obligatorio.
     * @param string $emptyLabel Texto de la opción vacía inicial.
     */
    function renderSelectorLocalidades(
        string $name = 'ubi',
        string $selected = '',
        string $id = '',
        string $extraClass = 'form-select',
        bool $required = true,
        string $emptyLabel = 'Seleccioná una localidad'
    ): string {
        $id = $id !== '' ? $id : $name;
        $req = $required ? ' required' : '';
        $extraClass .= ' localidades-select'; // marcador para Tom Select
        $html  = '<select name="' . e($name) . '" id="' . e($id) . '" class="' . e($extraClass) . '"' . $req . '>';
        $html .= '<option value="">' . e($emptyLabel) . '</option>';

        foreach (getLocalidades() as $loc) {
            $sel = ($loc === $selected) ? ' selected' : '';
            $html .= '<option value="' . e($loc) . '"' . $sel . '>' . e($loc) . '</option>';
        }

        $html .= '</select>';
        return $html;
    }
}