<?php
/**
 * core/busqueda.php — Búsqueda por palabras del título para los listados del panel.
 *
 * Reglas: no distingue mayúsculas ni tildes ("rangos" encuentra "Rángos"; "ano" encuentra "año")
 * y todas las palabras escritas tienen que aparecer en el título, en cualquier orden.
 */

/** Minúsculas y sin tildes, para comparar */
function normalizar_busqueda(string $s): string
{
    return strtr(mb_strtolower($s, 'UTF-8'), [
        'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
        'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
        'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
        'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
        'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
        'ñ' => 'n', 'ç' => 'c',
    ]);
}

/** Texto del buscador (recortado a 100 caracteres) tal como lo escribió la persona */
function texto_busqueda(): string
{
    return trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 100));
}

/** El texto del buscador separado en palabras normalizadas (máx. 8) */
function palabras_busqueda(string $q): array
{
    $palabras = preg_split('/\s+/u', normalizar_busqueda($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return array_slice($palabras, 0, 8);
}

/** ¿Contiene el título TODAS las palabras? Sin palabras, todo coincide. */
function titulo_coincide(string $titulo, array $palabras): bool
{
    $t = normalizar_busqueda($titulo);
    foreach ($palabras as $p) {
        if (mb_strpos($t, $p) === false) return false;
    }
    return true;
}
