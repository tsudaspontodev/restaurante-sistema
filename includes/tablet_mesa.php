<?php
declare(strict_types=1);

/** Resolve a public tablet mesa number to an active mesa row. */
function tabletBuscarMesa(PDO $pdo, mixed $valor, bool $bloquear = false): ?array
{
    if (!is_string($valor) && !is_int($valor)) return null;

    $numero = trim((string)$valor);
    if ($numero === '' || strlen($numero) > 20 || !ctype_digit($numero)) return null;

    $semZeros = ltrim($numero, '0');
    if ($semZeros === '') $semZeros = '0';
    $numeroCanonico = strlen($semZeros) === 1 ? str_pad($semZeros, 2, '0', STR_PAD_LEFT) : $semZeros;

    $sql = 'SELECT id, numero, status FROM mesas WHERE ativa = 1 AND numero IN (?, ?) ORDER BY (numero = ?) DESC LIMIT 1';
    if ($bloquear) $sql .= ' FOR UPDATE';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$numero, $numeroCanonico, $numero]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}
