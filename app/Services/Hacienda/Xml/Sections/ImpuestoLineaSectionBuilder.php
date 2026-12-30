<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Models\FeLineaDetalle;
use App\Models\FeLineaImpuesto;
use App\Models\FeSurtidoImpuesto;
use DOMElement;

/**
 * Constructor de nodos <Impuesto>, <Exoneracion>, <ImpuestoSurtido> y cálculos bcmath de base/impuesto neto.
 */
class ImpuestoLineaSectionBuilder
{
    /**
     * Códigos oficiales de NombreInstitucion en ExoneracionType v4.4.
     *
     * @var array<int, string>
     */
    private const array INSTITUCIONES_EXONERACION_VALIDAS = [
        '01', '02', '03', '04', '05', '06', '07', '08', '09', '10', '11', '12', '99',
    ];

    /**
     * Mapeo de nombres legados de instituciones de exoneración al código oficial v4.4.
     *
     * @var array<string, string>
     */
    private const array MAPA_INSTITUCIONES_EXONERACION = [
        'ministerio de hacienda' => '01',
        'ministerio de relaciones exteriores y culto' => '02',
        'ministerio de agricultura y ganaderia' => '03',
        'ministerio de agricultura y ganadería' => '03',
        'ministerio de economia, industria y comercio' => '04',
        'ministerio de economía, industria y comercio' => '04',
        'cruz roja costarricense' => '05',
        'benemerito cuerpo de bomberos de costa rica' => '06',
        'benemérito cuerpo de bomberos de costa rica' => '06',
        'asociacion obras del espiritu santo' => '07',
        'federacion cruzada nacional de proteccion al anciano' => '08',
        'escuela de agricultura de la region tropical humeda' => '09',
        'instituto centroamericano de administracion de empresas' => '10',
        'junta de proteccion social' => '11',
        'autoridad reguladora de los servicios publicos' => '12',
    ];

    public function agregarImpuestosLinea(XmlNodeFactory $nodes, DOMElement $lineaDetalle, FeLineaDetalle $linea, bool $obligatorio): void
    {
        if ($linea->impuestos->isNotEmpty()) {
            foreach ($linea->impuestos as $impuesto) {
                $this->agregarImpuestoElement($nodes, $lineaDetalle, $impuesto);
            }

            return;
        }

        if (bccomp($nodes->aDecimalBc($linea->impuesto_monto), '0', 5) > 0 || $linea->impuesto_codigo !== null) {
            $tipo = $nodes->tipoComprobante();
            $impuestoElement = $nodes->createElement('Impuesto');
            $codigo = (string) ($linea->impuesto_codigo ?: '01');
            $impuestoElement->appendChild($nodes->createTextElement('Codigo', $codigo));

            if ($linea->impuesto_codigo_tarifa) {
                $impuestoElement->appendChild($nodes->createTextElement('CodigoTarifaIVA', (string) $linea->impuesto_codigo_tarifa));
            }

            $rawTarifa = $linea->getRawOriginal('impuesto_tarifa');
            if ($rawTarifa !== null && $rawTarifa !== '') {
                $impuestoElement->appendChild($nodes->createTextElement('Tarifa', $nodes->formatearTarifa($rawTarifa)));
            }

            if ($linea->factor_calculo_iva !== null && bccomp($nodes->aDecimalBc($linea->factor_calculo_iva), '0', 4) > 0) {
                $impuestoElement->appendChild($nodes->createTextElement('FactorCalculoIVA', $nodes->formatearDecimalConEscala($linea->factor_calculo_iva, 4)));
            }

            $impuestoElement->appendChild($nodes->createTextElement('Monto', $nodes->formatearDecimal($linea->impuesto_monto ?? '0')));

            if (in_array($tipo, ['02', '03', '09'], true) && bccomp($nodes->aDecimalBc($linea->monto_exportacion), '0', 5) > 0) {
                $impuestoElement->appendChild($nodes->createTextElement('MontoExportacion', $nodes->formatearDecimal($linea->monto_exportacion)));
            }

            if ($tipo !== '09' && $tipo !== '10' && bccomp($nodes->aDecimalBc($linea->exoneracion_monto), '0', 5) > 0) {
                $this->agregarExoneracionLegacy($nodes, $impuestoElement, $linea);
            }

            $lineaDetalle->appendChild($impuestoElement);

            return;
        }

        if ($obligatorio) {
            $impuestoExento = $nodes->createElement('Impuesto');
            $impuestoExento->appendChild($nodes->createTextElement('Codigo', '01'));
            $impuestoExento->appendChild($nodes->createTextElement('CodigoTarifaIVA', '01'));
            $impuestoExento->appendChild($nodes->createTextElement('Tarifa', '0.00'));
            $impuestoExento->appendChild($nodes->createTextElement('Monto', '0.00000'));
            $lineaDetalle->appendChild($impuestoExento);
        }
    }

    public function agregarImpuestoSurtidoElement(XmlNodeFactory $nodes, DOMElement $parent, FeSurtidoImpuesto $impuesto): void
    {
        $impuestoElement = $nodes->createElement('ImpuestoSurtido');
        $impuestoElement->appendChild($nodes->createTextElement('CodigoImpuestoSurtido', (string) $impuesto->codigo));

        if ($impuesto->codigo_tarifa_iva) {
            $impuestoElement->appendChild($nodes->createTextElement('CodigoTarifaIVASurtido', (string) $impuesto->codigo_tarifa_iva));
        }

        if ($impuesto->tarifa !== null) {
            $impuestoElement->appendChild($nodes->createTextElement('TarifaSurtido', $nodes->formatearTarifa($impuesto->tarifa)));
        }

        $impuestoElement->appendChild($nodes->createTextElement('MontoImpuestoSurtido', $nodes->formatearDecimal($impuesto->monto)));
        $parent->appendChild($impuestoElement);
    }

    /**
     * Calcular ImpuestoNeto de una línea en aritmética exacta bcmath escala 5.
     *
     * @return numeric-string
     */
    public function calcularImpuestoNetoLineaBc(XmlNodeFactory $nodes, FeLineaDetalle $linea): string
    {
        if ($linea->impuestos->isNotEmpty()) {
            $neto = '0.00000';
            foreach ($linea->impuestos as $impuesto) {
                $monto = $nodes->aDecimalBc($impuesto->monto);
                $exoneracion = $nodes->aDecimalBc($impuesto->exoneracion_monto);
                $impNeto = bcsub($monto, $exoneracion, 5);
                if (bccomp($impNeto, '0', 5) < 0) {
                    $impNeto = '0.00000';
                }
                $neto = bcadd($neto, $impNeto, 5);
            }

            return $neto;
        }

        $rawImpuestoNeto = $linea->getRawOriginal('impuesto_neto');
        if ($rawImpuestoNeto !== null && $rawImpuestoNeto !== '') {
            return $nodes->aDecimalBc($rawImpuestoNeto);
        }

        $monto = $nodes->aDecimalBc($linea->impuesto_monto);
        $exoneracion = $nodes->aDecimalBc($linea->exoneracion_monto);
        $neto = bcsub($monto, $exoneracion, 5);

        return bccomp($neto, '0', 5) < 0 ? '0.00000' : $neto;
    }

    /**
     * Calcular BaseImponible = Subtotal + ImpSelectivoConsumo(02) + ImpCemento(12) en bcmath escala 5.
     *
     * @return numeric-string
     */
    public function calcularBaseImponibleBc(XmlNodeFactory $nodes, FeLineaDetalle $linea): string
    {
        $base = $nodes->aDecimalBc($linea->subtotal);

        if ($linea->impuestos->isNotEmpty()) {
            foreach ($linea->impuestos as $impuesto) {
                if (in_array($impuesto->codigo, ['02', '12'], true)) {
                    $base = bcadd($base, $nodes->aDecimalBc($impuesto->monto), 5);
                }
            }
        }

        return $base;
    }

    protected function agregarImpuestoElement(XmlNodeFactory $nodes, DOMElement $parent, FeLineaImpuesto $impuesto): void
    {
        $tipo = $nodes->tipoComprobante();
        $impuestoElement = $nodes->createElement('Impuesto');
        $impuestoElement->appendChild($nodes->createTextElement('Codigo', (string) $impuesto->codigo));

        if ($impuesto->codigo === '99' && $impuesto->codigo_impuesto_otro) {
            $impuestoElement->appendChild($nodes->createTextElement('CodigoImpuestoOTRO', mb_substr((string) $impuesto->codigo_impuesto_otro, 0, 100)));
        }

        if ($impuesto->codigo_tarifa_iva) {
            $impuestoElement->appendChild($nodes->createTextElement('CodigoTarifaIVA', (string) $impuesto->codigo_tarifa_iva));
        }

        if ($impuesto->tarifa !== null) {
            $impuestoElement->appendChild($nodes->createTextElement('Tarifa', $nodes->formatearTarifa($impuesto->tarifa)));
        }

        if ($impuesto->factor_calculo_iva !== null && bccomp($nodes->aDecimalBc($impuesto->factor_calculo_iva), '0', 4) > 0) {
            $impuestoElement->appendChild($nodes->createTextElement('FactorCalculoIVA', $nodes->formatearDecimalConEscala($impuesto->factor_calculo_iva, 4)));
        }

        if ($tipo !== '10' && $impuesto->tiene_impuesto_especifico) {
            $datosEspecifico = $nodes->createElement('DatosImpuestoEspecifico');

            if ($impuesto->cantidad_unidad_medida !== null) {
                $datosEspecifico->appendChild($nodes->createTextElement('CantidadUnidadMedida', $nodes->formatearDecimalConEscala($impuesto->cantidad_unidad_medida, 2)));
            }
            if ($impuesto->porcentaje !== null) {
                $datosEspecifico->appendChild($nodes->createTextElement('Porcentaje', $nodes->formatearDecimalConEscala($impuesto->porcentaje, 2)));
            }
            if ($impuesto->proporcion !== null) {
                $datosEspecifico->appendChild($nodes->createTextElement('Proporcion', $nodes->formatearDecimal($impuesto->proporcion)));
            }
            if ($impuesto->volumen_unidad_consumo !== null) {
                $datosEspecifico->appendChild($nodes->createTextElement('VolumenUnidadConsumo', $nodes->formatearDecimalConEscala($impuesto->volumen_unidad_consumo, 2)));
            }
            if ($impuesto->impuesto_unidad !== null) {
                $datosEspecifico->appendChild($nodes->createTextElement('ImpuestoUnidad', $nodes->formatearDecimal($impuesto->impuesto_unidad)));
            }

            $impuestoElement->appendChild($datosEspecifico);
        }

        $impuestoElement->appendChild($nodes->createTextElement('Monto', $nodes->formatearDecimal($impuesto->monto)));

        if (in_array($tipo, ['02', '03', '09'], true) && bccomp($nodes->aDecimalBc($impuesto->monto_exportacion), '0', 5) > 0) {
            $impuestoElement->appendChild($nodes->createTextElement('MontoExportacion', $nodes->formatearDecimal($impuesto->monto_exportacion)));
        }

        if (!in_array($tipo, ['09', '10'], true) && $impuesto->tiene_exoneracion) {
            $this->agregarExoneracionElement(
                $nodes,
                $impuestoElement,
                (string) ($impuesto->exoneracion_tipo_documento ?? '01'),
                $impuesto->exoneracion_tipo_documento_otro,
                (string) ($impuesto->exoneracion_numero_documento ?? ''),
                $impuesto->exoneracion_articulo,
                $impuesto->exoneracion_inciso,
                (string) ($impuesto->exoneracion_nombre_institucion ?? '01'),
                $impuesto->exoneracion_nombre_institucion_otros,
                $impuesto->exoneracion_fecha_emision,
                $impuesto->exoneracion_tarifa_exonerada ?? $impuesto->exoneracion_porcentaje ?? $impuesto->tarifa ?? 0,
                $impuesto->exoneracion_monto ?? 0
            );
        }

        $parent->appendChild($impuestoElement);
    }

    protected function agregarExoneracionLegacy(XmlNodeFactory $nodes, DOMElement $impuestoElement, FeLineaDetalle $linea): void
    {
        $this->agregarExoneracionElement(
            $nodes,
            $impuestoElement,
            (string) ($linea->exoneracion_tipo_documento ?? '01'),
            $linea->exoneracion_tipo_documento_otro,
            (string) ($linea->exoneracion_numero_documento ?? ''),
            $linea->exoneracion_articulo,
            $linea->exoneracion_inciso,
            (string) ($linea->exoneracion_nombre_institucion ?? '01'),
            $linea->exoneracion_nombre_institucion_otros,
            $linea->exoneracion_fecha_emision,
            $linea->exoneracion_tarifa_exonerada ?? $linea->exoneracion_porcentaje ?? $linea->impuesto_tarifa ?? 0,
            $linea->exoneracion_monto ?? 0
        );
    }

    protected function agregarExoneracionElement(
        XmlNodeFactory $nodes,
        DOMElement $impuestoElement,
        string $tipoDoc,
        ?string $tipoDocOtro,
        string $numeroDoc,
        mixed $articulo,
        mixed $inciso,
        string $nombreInstitucionRaw,
        ?string $nombreInstitucionOtrosRaw,
        mixed $fechaEmision,
        mixed $tarifaExonerada,
        mixed $montoExoneracion
    ): void {
        $exoneracion = $nodes->createElement('Exoneracion');
        $exoneracion->appendChild($nodes->createTextElement('TipoDocumentoEX1', $tipoDoc));

        if ($tipoDoc === '99' && $tipoDocOtro) {
            $exoneracion->appendChild($nodes->createTextElement('TipoDocumentoOTRO', mb_substr($tipoDocOtro, 0, 100)));
        }

        $exoneracion->appendChild($nodes->createTextElement('NumeroDocumento', mb_substr($numeroDoc, 0, 40)));

        if ($articulo !== null && (string) $articulo !== '') {
            $exoneracion->appendChild($nodes->createTextElement('Articulo', (string) $articulo));
        }

        if ($inciso !== null && (string) $inciso !== '') {
            $exoneracion->appendChild($nodes->createTextElement('Inciso', (string) $inciso));
        }

        [$codigoInstitucion, $institucionOtros] = $this->normalizarInstitucionExoneracion(
            $nombreInstitucionRaw,
            $nombreInstitucionOtrosRaw
        );
        $exoneracion->appendChild($nodes->createTextElement('NombreInstitucion', $codigoInstitucion));

        if ($codigoInstitucion === '99' && $institucionOtros !== null && $institucionOtros !== '') {
            $exoneracion->appendChild($nodes->createTextElement('NombreInstitucionOtros', mb_substr($institucionOtros, 0, 160)));
        }

        $exoneracion->appendChild($nodes->createTextElement('FechaEmisionEX', $nodes->formatearFechaIso8601($fechaEmision)));
        $exoneracion->appendChild($nodes->createTextElement('TarifaExonerada', $nodes->formatearTarifa($tarifaExonerada)));
        $exoneracion->appendChild($nodes->createTextElement('MontoExoneracion', $nodes->formatearDecimal($montoExoneracion)));

        $impuestoElement->appendChild($exoneracion);
    }

    /**
     * Normalizar NombreInstitucion al enum oficial de 2 dígitos v4.4 ('01'..'12','99').
     *
     * @return array{0: string, 1: ?string}
     */
    protected function normalizarInstitucionExoneracion(string $raw, ?string $otros): array
    {
        $trimmed = trim($raw);
        if (in_array($trimmed, self::INSTITUCIONES_EXONERACION_VALIDAS, true)) {
            return [$trimmed, $otros];
        }

        $lower = mb_strtolower($trimmed);
        if (isset(self::MAPA_INSTITUCIONES_EXONERACION[$lower])) {
            return [self::MAPA_INSTITUCIONES_EXONERACION[$lower], $otros];
        }

        return ['99', $otros ?: ($trimmed !== '' ? $trimmed : 'Otra institución')];
    }
}
