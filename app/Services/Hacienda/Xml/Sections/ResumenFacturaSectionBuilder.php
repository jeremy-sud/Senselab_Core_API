<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Models\ComprobanteElectronicoFe;
use DOMElement;

/**
 * Constructor de <ResumenFactura>, <MedioPago> y <TotalDesgloseImpuesto> v4.4.
 */
class ResumenFacturaSectionBuilder
{
    public function __construct(
        private readonly RepReciboPagoSectionBuilder $repBuilder = new RepReciboPagoSectionBuilder(),
    ) {
    }

    public function append(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $tipo = $nodes->tipoComprobante();
        $resumen = $nodes->createElement('ResumenFactura');

        $codigoTipoMoneda = $nodes->createElement('CodigoTipoMoneda');
        $codigoTipoMoneda->appendChild($nodes->createTextElement('CodigoMoneda', (string) ($comprobante->moneda ?: 'CRC')));
        $codigoTipoMoneda->appendChild($nodes->createTextElement('TipoCambio', $nodes->formatearDecimal($comprobante->tipo_cambio ?? '1')));
        $resumen->appendChild($codigoTipoMoneda);

        if ($tipo === '10') {
            $this->repBuilder->appendResumenBody($nodes, $resumen, $comprobante, $this);
            $parent->appendChild($resumen);

            return;
        }

        $esExportacion = $tipo === '09';
        $esCompra = $tipo === '08';

        if (bccomp($nodes->aDecimalBc($comprobante->total_servicios_gravados), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalServGravados', $nodes->formatearDecimal($comprobante->total_servicios_gravados)));
        }

        if (bccomp($nodes->aDecimalBc($comprobante->total_servicios_exentos), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalServExentos', $nodes->formatearDecimal($comprobante->total_servicios_exentos)));
        }

        if (!$esExportacion && bccomp($nodes->aDecimalBc($comprobante->total_servicios_exonerados), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalServExonerado', $nodes->formatearDecimal($comprobante->total_servicios_exonerados)));
        }

        if (!$esExportacion && bccomp($nodes->aDecimalBc($comprobante->total_servicios_no_sujeto), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalServNoSujeto', $nodes->formatearDecimal($comprobante->total_servicios_no_sujeto)));
        }

        if (bccomp($nodes->aDecimalBc($comprobante->total_mercancias_gravadas), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalMercanciasGravadas', $nodes->formatearDecimal($comprobante->total_mercancias_gravadas)));
        }

        if (bccomp($nodes->aDecimalBc($comprobante->total_mercancias_exentas), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalMercanciasExentas', $nodes->formatearDecimal($comprobante->total_mercancias_exentas)));
        }

        if (!$esExportacion && bccomp($nodes->aDecimalBc($comprobante->total_mercancias_exoneradas), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalMercExonerada', $nodes->formatearDecimal($comprobante->total_mercancias_exoneradas)));
        }

        if (!$esExportacion && bccomp($nodes->aDecimalBc($comprobante->total_mercancias_no_sujeta), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalMercNoSujeta', $nodes->formatearDecimal($comprobante->total_mercancias_no_sujeta)));
        }

        $resumen->appendChild($nodes->createTextElement('TotalGravado', $nodes->formatearDecimal($comprobante->total_gravado)));
        $resumen->appendChild($nodes->createTextElement('TotalExento', $nodes->formatearDecimal($comprobante->total_exento)));

        if (!$esExportacion && bccomp($nodes->aDecimalBc($comprobante->total_exonerado), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalExonerado', $nodes->formatearDecimal($comprobante->total_exonerado)));
        }

        if (!$esExportacion && bccomp($nodes->aDecimalBc($comprobante->total_no_sujeto), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalNoSujeto', $nodes->formatearDecimal($comprobante->total_no_sujeto)));
        }

        $resumen->appendChild($nodes->createTextElement('TotalVenta', $nodes->formatearDecimal($comprobante->total_venta)));

        if (bccomp($nodes->aDecimalBc($comprobante->total_descuentos), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalDescuentos', $nodes->formatearDecimal($comprobante->total_descuentos)));
        }

        $resumen->appendChild($nodes->createTextElement('TotalVentaNeta', $nodes->formatearDecimal($comprobante->total_venta_neta)));

        $this->agregarTotalDesgloseImpuesto($nodes, $resumen, $comprobante);

        $resumen->appendChild($nodes->createTextElement('TotalImpuesto', $nodes->formatearDecimal($comprobante->total_impuesto)));

        if (bccomp($nodes->aDecimalBc($comprobante->total_imp_asum_emisor_fabrica), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalImpAsumEmisorFabrica', $nodes->formatearDecimal($comprobante->total_imp_asum_emisor_fabrica)));
        }

        if (!$esExportacion && !$esCompra && bccomp($nodes->aDecimalBc($comprobante->total_iva_devuelto), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalIVADevuelto', $nodes->formatearDecimal($comprobante->total_iva_devuelto)));
        }

        if (bccomp($nodes->aDecimalBc($comprobante->total_otros_cargos), '0', 5) > 0) {
            $resumen->appendChild($nodes->createTextElement('TotalOtrosCargos', $nodes->formatearDecimal($comprobante->total_otros_cargos)));
        }

        $this->agregarMedioPagoEnResumen($nodes, $resumen, $comprobante);

        $resumen->appendChild($nodes->createTextElement('TotalComprobante', $nodes->formatearDecimal($comprobante->total_comprobante)));
        $parent->appendChild($resumen);
    }

    public function agregarMedioPagoEnResumen(XmlNodeFactory $nodes, DOMElement $resumen, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->mediosPago->isNotEmpty()) {
            foreach ($comprobante->mediosPago->take(4) as $medio) {
                $medioPago = $nodes->createElement('MedioPago');
                $medioPago->appendChild($nodes->createTextElement('TipoMedioPago', (string) $medio->tipo_medio_pago));

                if ($medio->tipo_medio_pago === '99' && $medio->medio_pago_otros) {
                    $medioPago->appendChild($nodes->createTextElement('MedioPagoOtros', mb_substr((string) $medio->medio_pago_otros, 0, 100)));
                }

                $medioPago->appendChild($nodes->createTextElement('TotalMedioPago', $nodes->formatearDecimal($medio->total_medio_pago)));
                $resumen->appendChild($medioPago);
            }

            return;
        }

        $medioPago = $nodes->createElement('MedioPago');
        $medioPago->appendChild($nodes->createTextElement('TipoMedioPago', (string) ($comprobante->medio_pago ?: '01')));
        $medioPago->appendChild($nodes->createTextElement('TotalMedioPago', $nodes->formatearDecimal($comprobante->total_comprobante)));
        $resumen->appendChild($medioPago);
    }

    public function agregarTotalDesgloseImpuesto(XmlNodeFactory $nodes, DOMElement $resumen, ComprobanteElectronicoFe $comprobante): void
    {
        /** @var array<string, array{codigo: string, codigo_tarifa: string, monto: numeric-string}> $impuestosAgrupados */
        $impuestosAgrupados = [];

        foreach ($comprobante->lineasDetalle as $linea) {
            if ($linea->impuestos->isNotEmpty()) {
                foreach ($linea->impuestos as $impuesto) {
                    $codigo = (string) ($impuesto->codigo ?: '01');
                    $codigoTarifa = (string) ($impuesto->codigo_tarifa_iva ?? '');
                    $this->acumularDesglose($nodes, $impuestosAgrupados, $codigo, $codigoTarifa, $impuesto->monto, $impuesto->exoneracion_monto);
                }
            } elseif (bccomp($nodes->aDecimalBc($linea->impuesto_monto), '0', 5) > 0) {
                $codigo = (string) ($linea->impuesto_codigo ?: '01');
                $codigoTarifa = (string) ($linea->impuesto_codigo_tarifa ?? '');
                $this->acumularDesglose($nodes, $impuestosAgrupados, $codigo, $codigoTarifa, $linea->impuesto_monto, $linea->exoneracion_monto);
            }
        }

        foreach ($impuestosAgrupados as $grupo) {
            $desglose = $nodes->createElement('TotalDesgloseImpuesto');
            $desglose->appendChild($nodes->createTextElement('Codigo', $grupo['codigo']));

            if ($grupo['codigo_tarifa'] !== '') {
                $desglose->appendChild($nodes->createTextElement('CodigoTarifaIVA', $grupo['codigo_tarifa']));
            }

            $desglose->appendChild($nodes->createTextElement('TotalMontoImpuesto', $nodes->formatearDecimal($grupo['monto'])));
            $resumen->appendChild($desglose);
        }
    }

    /**
     * @param array<string, array{codigo: string, codigo_tarifa: string, monto: numeric-string}> $impuestosAgrupados
     */
    private function acumularDesglose(
        XmlNodeFactory $nodes,
        array &$impuestosAgrupados,
        string $codigo,
        string $codigoTarifa,
        float|string|int|null $montoBrutoRaw,
        float|string|int|null $montoExoRaw,
    ): void {
        $key = $codigo . '|' . $codigoTarifa;
        $montoBruto = $nodes->aDecimalBc($montoBrutoRaw);
        $montoExo = $nodes->aDecimalBc($montoExoRaw);
        $montoNeto = bcsub($montoBruto, $montoExo, 5);
        if (bccomp($montoNeto, '0', 5) < 0) {
            $montoNeto = '0.00000';
        }

        if (!isset($impuestosAgrupados[$key])) {
            $impuestosAgrupados[$key] = [
                'codigo' => $codigo,
                'codigo_tarifa' => $codigoTarifa,
                'monto' => '0.00000',
            ];
        }

        $impuestosAgrupados[$key]['monto'] = bcadd($impuestosAgrupados[$key]['monto'], $montoNeto, 5);
    }
}
