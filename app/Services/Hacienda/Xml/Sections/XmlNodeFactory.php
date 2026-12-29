<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Support\Money\BcMath;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;

/**
 * Fábrica de nodos DOM y formateadores DGT v4.4 por invocación de build().
 *
 * Inmutable por documento para garantizar aislamiento completo bajo FrankenPHP/Octane.
 */
final readonly class XmlNodeFactory
{
    public function __construct(
        private DOMDocument $doc,
        private string $tipoComprobante,
        private string $namespaceActual,
    ) {
    }

    public function document(): DOMDocument
    {
        return $this->doc;
    }

    public function tipoComprobante(): string
    {
        return $this->tipoComprobante;
    }

    public function namespace(): string
    {
        return $this->namespaceActual;
    }

    /**
     * Crear un DOMElement calificado en el namespace activo del comprobante (elementFormDefault="qualified").
     */
    public function createElement(string $tag): DOMElement
    {
        return $this->doc->createElementNS($this->namespaceActual, $tag);
    }

    /**
     * Crear un DOMElement con nodo de texto seguro (sin riesgo de doble escape).
     */
    public function createTextElement(string $tag, string $valor): DOMElement
    {
        $el = $this->createElement($tag);
        $el->appendChild($this->doc->createTextNode($valor));

        return $el;
    }

    /**
     * Normalizar valor numérico a string decimal bcmath con la escala indicada.
     *
     * @return numeric-string
     */
    public function aDecimalBc(float|string|int|null $valor, int $escala = 5): string
    {
        return BcMath::decimal($valor, $escala);
    }

    /**
     * Formatear decimal monetario para XML (DecimalDineroType: 5 decimales vía bcmath).
     *
     * @return numeric-string
     */
    public function formatearDecimal(float|string|int|null $valor): string
    {
        return $this->formatearDecimalConEscala($valor, 5);
    }

    /**
     * Formatear cantidad para XML (fractionDigits=3).
     *
     * @return numeric-string
     */
    public function formatearCantidad(float|string|int|null $valor): string
    {
        return $this->formatearDecimalConEscala($valor, 3);
    }

    /**
     * Formatear tarifa porcentual para XML (totalDigits=4, fractionDigits=2).
     *
     * @return numeric-string
     */
    public function formatearTarifa(float|string|int|null $valor): string
    {
        return $this->formatearDecimalConEscala($valor, 2);
    }

    /**
     * Formatear decimal con escala exacta usando bcmath (redondeo mitad hacia arriba).
     *
     * @return numeric-string
     */
    public function formatearDecimalConEscala(float|string|int|null $valor, int $escala): string
    {
        $raw = $this->aDecimalBc($valor, $escala + 1);
        if (bccomp($raw, '0', $escala + 1) < 0) {
            return bcadd('0', '0', $escala);
        }

        return BcMath::round($raw, $escala);
    }

    /**
     * Formatear fecha a xs:dateTime ISO 8601 con zona horaria Costa Rica.
     */
    public function formatearFechaIso8601(mixed $fecha): string
    {
        if ($fecha instanceof \DateTimeInterface) {
            return $fecha->format('Y-m-d\TH:i:sP');
        }

        if (is_string($fecha) && trim($fecha) !== '') {
            try {
                return Carbon::parse($fecha, 'America/Costa_Rica')->format('Y-m-d\TH:i:sP');
            } catch (\Throwable) {
                return Carbon::now('America/Costa_Rica')->format('Y-m-d\TH:i:sP');
            }
        }

        return Carbon::now('America/Costa_Rica')->format('Y-m-d\TH:i:sP');
    }

    /**
     * Normalizar Provincia (1 dígito 1..7).
     */
    public function normalizarProvincia(mixed $provincia): string
    {
        $d = preg_replace('/\D/', '', (string) ($provincia ?? '1')) ?? '1';
        $d = ltrim($d, '0');

        return ($d !== '' && strlen($d) === 1) ? $d : '1';
    }

    /**
     * Normalizar Cantón / Distrito (exactamente 2 dígitos).
     */
    public function normalizarDosDigitos(mixed $valor): string
    {
        $d = preg_replace('/\D/', '', (string) ($valor ?? '01')) ?? '01';
        if ($d === '' || (int) $d < 1) {
            return '01';
        }

        return str_pad(substr($d, 0, 2), 2, '0', STR_PAD_LEFT);
    }
}
