<?php

declare(strict_types=1);

namespace App\Support\WebAuthn;

use InvalidArgumentException;

/**
 * Decodificador CBOR (RFC 8949) compacto y determinista para objetos WebAuthn
 * (`attestationObject` y llaves públicas COSE en `authenticatorData`).
 */
final class CborDecoder
{
    private const MAX_DEPTH = 16;

    /**
     * Decodificar un buffer CBOR completo.
     */
    public static function decode(string $data): mixed
    {
        $offset = 0;
        $value = self::decodeItem($data, $offset, 0);

        return $value;
    }

    /**
     * Decodificar un único ítem CBOR comenzando en `$offset` (actualizado por referencia).
     */
    public static function decodeAt(string $data, int &$offset): mixed
    {
        return self::decodeItem($data, $offset, 0);
    }

    private static function decodeItem(string $data, int &$offset, int $depth): mixed
    {
        if ($depth > self::MAX_DEPTH) {
            throw new InvalidArgumentException('CBOR excede la profundidad máxima permitida.');
        }

        $length = strlen($data);
        if ($offset >= $length) {
            throw new InvalidArgumentException('Fin inesperado del buffer CBOR.');
        }

        $initial = ord($data[$offset]);
        $offset++;

        $majorType = $initial >> 5;
        $additionalInfo = $initial & 0x1F;

        return match ($majorType) {
            0 => self::readUint($data, $offset, $additionalInfo),
            1 => -1 - self::readUint($data, $offset, $additionalInfo),
            2 => self::readBytes($data, $offset, self::readUint($data, $offset, $additionalInfo)),
            3 => self::readBytes($data, $offset, self::readUint($data, $offset, $additionalInfo)),
            4 => self::readArray($data, $offset, self::readUint($data, $offset, $additionalInfo), $depth + 1),
            5 => self::readMap($data, $offset, self::readUint($data, $offset, $additionalInfo), $depth + 1),
            6 => self::decodeTag($data, $offset, $additionalInfo, $depth + 1),
            default => self::readSimple($data, $offset, $additionalInfo),
        };
    }

    private static function readUint(string $data, int &$offset, int $additionalInfo): int
    {
        if ($additionalInfo < 24) {
            return $additionalInfo;
        }

        $bytesNeeded = match ($additionalInfo) {
            24 => 1,
            25 => 2,
            26 => 4,
            27 => 8,
            default => throw new InvalidArgumentException("Información adicional CBOR inválida: {$additionalInfo}"),
        };

        $raw = self::readBytes($data, $offset, $bytesNeeded);

        $unpacked = match ($bytesNeeded) {
            1 => unpack('Cval', $raw),
            2 => unpack('nval', $raw),
            4 => unpack('Nval', $raw),
            8 => unpack('Jval', $raw),
        };

        if (! is_array($unpacked) || ! isset($unpacked['val'])) {
            throw new InvalidArgumentException('No se pudo desempaquetar entero CBOR.');
        }

        return (int) $unpacked['val'];
    }

    private static function readBytes(string $data, int &$offset, int $count): string
    {
        if ($count < 0 || $offset + $count > strlen($data)) {
            throw new InvalidArgumentException('Longitud CBOR fuera de límites del buffer.');
        }

        $slice = substr($data, $offset, $count);
        $offset += $count;

        return $slice;
    }

    /**
     * @return list<mixed>
     */
    private static function readArray(string $data, int &$offset, int $count, int $depth): array
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = self::decodeItem($data, $offset, $depth);
        }

        return $items;
    }

    /**
     * @return array<int|string, mixed>
     */
    private static function readMap(string $data, int &$offset, int $count, int $depth): array
    {
        $map = [];
        for ($i = 0; $i < $count; $i++) {
            $key = self::decodeItem($data, $offset, $depth);
            if (! is_int($key) && ! is_string($key)) {
                throw new InvalidArgumentException('Clave de mapa CBOR debe ser entero o cadena.');
            }
            $map[$key] = self::decodeItem($data, $offset, $depth);
        }

        return $map;
    }

    private static function decodeTag(string $data, int &$offset, int $additionalInfo, int $depth): mixed
    {
        // Consumir número de etiqueta y decodificar el valor subyacente
        self::readUint($data, $offset, $additionalInfo);

        return self::decodeItem($data, $offset, $depth);
    }

    private static function readSimple(string $data, int &$offset, int $additionalInfo): mixed
    {
        return match ($additionalInfo) {
            20 => false,
            21 => true,
            22, 23 => null,
            24 => ord(self::readBytes($data, $offset, 1)),
            25 => self::readBytes($data, $offset, 2),
            26 => unpack('Gval', self::readBytes($data, $offset, 4))['val'] ?? 0.0,
            27 => unpack('Eval', self::readBytes($data, $offset, 8))['val'] ?? 0.0,
            default => throw new InvalidArgumentException("Valor simple CBOR no soportado: {$additionalInfo}"),
        };
    }
}
