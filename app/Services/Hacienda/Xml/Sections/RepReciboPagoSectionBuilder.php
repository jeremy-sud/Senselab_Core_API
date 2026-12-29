<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Models\ComprobanteElectronicoFe;
use App\Models\FeLineaDetalle;
use DOMElement;

/**
 * Constructor especializado para Recibo Electrónico de Pago (tipo '10' — ReciboElectronicoPago_V4.4.xsd).
 */
class RepReciboPagoSectionBuilder
{
    public function __construct(
        private readonly ImpuestoLineaSectionBuilder $impuestoBuilder = new ImpuestoLineaSectionBuilder(),
    ) {
    }

    /**
     * Construir LineaDetalle específica para Recibo Electrónico de Pago (tipo '10').
     *
     * Secuencia exacta en ReciboElectronicoPago_V4.4.xsd:
     * NumeroLinea, Detalle, MontoTotal, SubTotal, Impuesto [0..1000], ImpuestoNeto, MontoTotalLinea.
     */
    public function construirLineaDetalle(XmlNodeFactory $nodes, FeLineaDetalle $linea): DOMElement
    {
        $lineaDetalle = $nodes->createElement('LineaDetalle');
        $lineaDetalle->appendChild($nodes->createTextElement('NumeroLinea', (string) (int) $linea->numero_linea));
        $lineaDetalle->appendChild($nodes->createTextElement('Detalle', mb_substr((string) $linea->detalle, 0, 200)));
        $lineaDetalle->appendChild($nodes->createTextElement('MontoTotal', $nodes->formatearDecimal($linea->monto_total)));
        $lineaDetalle->appendChild($nodes->createTextElement('SubTotal', $nodes->formatearDecimal($linea->subtotal)));

        // Impuesto es [0..1000] en REP
        $this->impuestoBuilder->agregarImpuestosLinea($nodes, $lineaDetalle, $linea, false);

        $impuestoNetoTotal = $this->impuestoBuilder->calcularImpuestoNetoLineaBc($nodes, $linea);
        $lineaDetalle->appendChild($nodes->createTextElement('ImpuestoNeto', $nodes->formatearDecimal($impuestoNetoTotal)));
        $lineaDetalle->appendChild($nodes->createTextElement('MontoTotalLinea', $nodes->formatearDecimal($linea->monto_total_linea)));

        return $lineaDetalle;
    }

    /**
     * Completar ResumenFactura específico para REP ('10').
     */
    public function appendResumenBody(
        XmlNodeFactory $nodes,
        DOMElement $resumen,
        ComprobanteElectronicoFe $comprobante,
        ResumenFacturaSectionBuilder $resumenBuilder,
    ): void {
        $resumen->appendChild($nodes->createTextElement('TotalVenta', $nodes->formatearDecimal($comprobante->total_venta)));
        $resumen->appendChild($nodes->createTextElement('TotalVentaNeta', $nodes->formatearDecimal($comprobante->total_venta_neta)));
        $resumenBuilder->agregarTotalDesgloseImpuesto($nodes, $resumen, $comprobante);
        $resumen->appendChild($nodes->createTextElement('TotalImpuesto', $nodes->formatearDecimal($comprobante->total_impuesto)));
        $resumenBuilder->agregarMedioPagoEnResumen($nodes, $resumen, $comprobante);
        $resumen->appendChild($nodes->createTextElement('TotalComprobante', $nodes->formatearDecimal($comprobante->total_comprobante)));
    }
}
