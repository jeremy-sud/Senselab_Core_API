<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Models\ComprobanteElectronicoFe;
use App\Models\FeLineaDetalle;
use DOMElement;

/**
 * Constructor de la sección <DetalleServicio>, <CodigoComercial>, <Descuento> y <DetalleSurtido> v4.4.
 */
class DetalleLineaSectionBuilder
{
    public function __construct(
        private readonly ImpuestoLineaSectionBuilder $impuestoBuilder = new ImpuestoLineaSectionBuilder(),
        private readonly RepReciboPagoSectionBuilder $repBuilder = new RepReciboPagoSectionBuilder(),
    ) {
    }

    public function append(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->lineasDetalle->isEmpty()) {
            return;
        }

        $tipo = $nodes->tipoComprobante();
        $detalleServicio = $nodes->createElement('DetalleServicio');

        foreach ($comprobante->lineasDetalle as $linea) {
            if ($tipo === '10') {
                $detalleServicio->appendChild($this->repBuilder->construirLineaDetalle($nodes, $linea));
                continue;
            }

            $lineaDetalle = $nodes->createElement('LineaDetalle');
            $lineaDetalle->appendChild($nodes->createTextElement('NumeroLinea', (string) (int) $linea->numero_linea));

            if (in_array($tipo, ['02', '03', '09'], true) && $linea->partida_arancelaria) {
                $lineaDetalle->appendChild($nodes->createTextElement('PartidaArancelaria', mb_substr((string) $linea->partida_arancelaria, 0, 12)));
            }

            $lineaDetalle->appendChild($nodes->createTextElement('CodigoCABYS', $this->resolverCodigoCabys($linea)));
            $this->agregarCodigosComerciales($nodes, $lineaDetalle, $linea);

            $lineaDetalle->appendChild($nodes->createTextElement('Cantidad', $nodes->formatearCantidad($linea->cantidad)));
            $lineaDetalle->appendChild($nodes->createTextElement('UnidadMedida', (string) ($linea->unidad_medida ?: 'Unid')));

            if ($tipo !== '04' && $linea->tipo_transaccion) {
                $lineaDetalle->appendChild($nodes->createTextElement('TipoTransaccion', (string) $linea->tipo_transaccion));
            }

            if ($linea->unidad_medida_comercial) {
                $lineaDetalle->appendChild($nodes->createTextElement('UnidadMedidaComercial', mb_substr((string) $linea->unidad_medida_comercial, 0, 20)));
            }

            $lineaDetalle->appendChild($nodes->createTextElement('Detalle', mb_substr((string) $linea->detalle, 0, 200)));

            if ($linea->numero_vin_serie) {
                $lineaDetalle->appendChild($nodes->createTextElement('NumeroVINoSerie', mb_substr((string) $linea->numero_vin_serie, 0, 17)));
            }

            if ($linea->registro_medicamento) {
                $lineaDetalle->appendChild($nodes->createTextElement('RegistroMedicamento', mb_substr((string) $linea->registro_medicamento, 0, 100)));
            }
            if ($linea->forma_farmaceutica) {
                $lineaDetalle->appendChild($nodes->createTextElement('FormaFarmaceutica', (string) $linea->forma_farmaceutica));
            }

            if ($tipo !== '08') {
                $this->agregarDetalleSurtido($nodes, $lineaDetalle, $linea);
            }

            $lineaDetalle->appendChild($nodes->createTextElement('PrecioUnitario', $nodes->formatearDecimal($linea->precio_unitario)));
            $lineaDetalle->appendChild($nodes->createTextElement('MontoTotal', $nodes->formatearDecimal($linea->monto_total)));

            $this->agregarDescuentosLinea($nodes, $lineaDetalle, $linea);

            $lineaDetalle->appendChild($nodes->createTextElement('SubTotal', $nodes->formatearDecimal($linea->subtotal)));

            if (in_array($tipo, ['01', '02', '03', '04'], true) && $linea->iva_cobrado_fabrica) {
                $lineaDetalle->appendChild($nodes->createTextElement('IVACobradoFabrica', (string) $linea->iva_cobrado_fabrica));
            }

            if ($tipo !== '09') {
                $baseExplicita = $nodes->aDecimalBc($linea->base_imponible);
                $baseImponible = bccomp($baseExplicita, '0', 5) > 0
                    ? $baseExplicita
                    : $this->impuestoBuilder->calcularBaseImponibleBc($nodes, $linea);
                $lineaDetalle->appendChild($nodes->createTextElement('BaseImponible', $nodes->formatearDecimal($baseImponible)));
            }

            $this->impuestoBuilder->agregarImpuestosLinea($nodes, $lineaDetalle, $linea, true);

            if (in_array($tipo, ['01', '02', '03', '04'], true)) {
                $impAsumido = $nodes->formatearDecimal($linea->impuesto_asumido_emisor_fabrica ?? '0');
                $lineaDetalle->appendChild($nodes->createTextElement('ImpuestoAsumidoEmisorFabrica', $impAsumido));
            }

            if ($tipo !== '09') {
                $impuestoNetoTotal = $this->impuestoBuilder->calcularImpuestoNetoLineaBc($nodes, $linea);
                $lineaDetalle->appendChild($nodes->createTextElement('ImpuestoNeto', $nodes->formatearDecimal($impuestoNetoTotal)));
            }

            $lineaDetalle->appendChild($nodes->createTextElement('MontoTotalLinea', $nodes->formatearDecimal($linea->monto_total_linea)));

            $detalleServicio->appendChild($lineaDetalle);
        }

        $parent->appendChild($detalleServicio);
    }

    protected function resolverCodigoCabys(FeLineaDetalle $linea): string
    {
        $candidato = trim((string) ($linea->codigo_cabys ?? ''));
        if (strlen($candidato) === 13) {
            return $candidato;
        }

        $legacyCodigo = trim((string) ($linea->codigo ?? ''));
        if (strlen($legacyCodigo) === 13 && ctype_digit($legacyCodigo)) {
            return $legacyCodigo;
        }

        $soloDigitos = preg_replace('/\D/', '', $candidato !== '' ? $candidato : $legacyCodigo) ?? '';
        if ($soloDigitos !== '') {
            return str_pad(substr($soloDigitos, 0, 13), 13, '0', STR_PAD_RIGHT);
        }

        return '0000000000000';
    }

    protected function agregarDescuentosLinea(XmlNodeFactory $nodes, DOMElement $lineaDetalle, FeLineaDetalle $linea): void
    {
        if ($linea->descuentos->isNotEmpty()) {
            foreach ($linea->descuentos->sortBy('orden')->take(5) as $descuento) {
                $descuentoElement = $nodes->createElement('Descuento');
                $descuentoElement->appendChild($nodes->createTextElement('MontoDescuento', $nodes->formatearDecimal($descuento->monto_descuento)));
                $descuentoElement->appendChild($nodes->createTextElement('CodigoDescuento', (string) ($descuento->codigo_descuento ?: '07')));

                if ($descuento->codigo_descuento === '99' && $descuento->codigo_descuento_otro) {
                    $descuentoElement->appendChild($nodes->createTextElement('CodigoDescuentoOTRO', mb_substr((string) $descuento->codigo_descuento_otro, 0, 100)));
                }

                if ($descuento->naturaleza_descuento) {
                    $descuentoElement->appendChild($nodes->createTextElement('NaturalezaDescuento', mb_substr((string) $descuento->naturaleza_descuento, 0, 80)));
                }

                $lineaDetalle->appendChild($descuentoElement);
            }

            return;
        }

        if (bccomp($nodes->aDecimalBc($linea->monto_descuento), '0', 5) > 0) {
            $descuentoElement = $nodes->createElement('Descuento');
            $descuentoElement->appendChild($nodes->createTextElement('MontoDescuento', $nodes->formatearDecimal($linea->monto_descuento)));
            $codigoDesc = (string) ($linea->codigo_descuento ?: '07');
            $descuentoElement->appendChild($nodes->createTextElement('CodigoDescuento', $codigoDesc));

            if ($codigoDesc === '99' && $linea->codigo_descuento_otro) {
                $descuentoElement->appendChild($nodes->createTextElement('CodigoDescuentoOTRO', mb_substr((string) $linea->codigo_descuento_otro, 0, 100)));
            }

            if ($linea->naturaleza_descuento) {
                $descuentoElement->appendChild($nodes->createTextElement('NaturalezaDescuento', mb_substr((string) $linea->naturaleza_descuento, 0, 80)));
            }

            $lineaDetalle->appendChild($descuentoElement);
        }
    }

    protected function agregarCodigosComerciales(XmlNodeFactory $nodes, DOMElement $lineaDetalle, FeLineaDetalle $linea): void
    {
        if ($linea->codigosComerciales->isNotEmpty()) {
            foreach ($linea->codigosComerciales->sortBy('orden')->take(5) as $codigoComercial) {
                $elemento = $nodes->createElement('CodigoComercial');
                $elemento->appendChild($nodes->createTextElement('Tipo', (string) $codigoComercial->tipo));
                $elemento->appendChild($nodes->createTextElement('Codigo', mb_substr((string) $codigoComercial->codigo, 0, 20)));
                $lineaDetalle->appendChild($elemento);
            }

            return;
        }

        if ($linea->codigo) {
            $elemento = $nodes->createElement('CodigoComercial');
            $elemento->appendChild($nodes->createTextElement('Tipo', (string) ($linea->codigo_tipo ?? '04')));
            $elemento->appendChild($nodes->createTextElement('Codigo', mb_substr((string) $linea->codigo, 0, 20)));
            $lineaDetalle->appendChild($elemento);
        }
    }

    protected function agregarDetalleSurtido(XmlNodeFactory $nodes, DOMElement $lineaDetalle, FeLineaDetalle $linea): void
    {
        if ($linea->detalleSurtido->isEmpty()) {
            return;
        }

        $detalleSurtidoElement = $nodes->createElement('DetalleSurtido');

        foreach ($linea->detalleSurtido->sortBy('numero_linea_surtido')->take(20) as $surtido) {
            $lineaSurtido = $nodes->createElement('LineaDetalleSurtido');

            $cabysSurtido = str_pad(
                substr(preg_replace('/\D/', '', (string) $surtido->codigo_cabys_surtido) ?? '', 0, 13),
                13,
                '0',
                STR_PAD_RIGHT
            );
            $lineaSurtido->appendChild($nodes->createTextElement('CodigoCABYSSurtido', $cabysSurtido));
            $lineaSurtido->appendChild($nodes->createTextElement('CantidadSurtido', $nodes->formatearCantidad($surtido->cantidad_surtido)));
            $lineaSurtido->appendChild($nodes->createTextElement('UnidadMedidaSurtido', (string) ($surtido->unidad_medida_surtido ?: 'Unid')));
            $lineaSurtido->appendChild($nodes->createTextElement('DetalleSurtido', mb_substr((string) $surtido->detalle_surtido, 0, 200)));
            $lineaSurtido->appendChild($nodes->createTextElement('PrecioUnitarioSurtido', $nodes->formatearDecimal($surtido->precio_unitario_surtido)));
            $lineaSurtido->appendChild($nodes->createTextElement('MontoTotalSurtido', $nodes->formatearDecimal($surtido->monto_total_surtido)));

            if (bccomp($nodes->aDecimalBc($surtido->monto_descuento_surtido), '0', 5) > 0) {
                $descSurtido = $nodes->createElement('DescuentoSurtido');
                $descSurtido->appendChild($nodes->createTextElement('MontoDescuentoSurtido', $nodes->formatearDecimal($surtido->monto_descuento_surtido)));
                $descSurtido->appendChild($nodes->createTextElement('CodigoDescuentoSurtido', '07'));
                $lineaSurtido->appendChild($descSurtido);
            }

            $lineaSurtido->appendChild($nodes->createTextElement('SubTotalSurtido', $nodes->formatearDecimal($surtido->subtotal_surtido)));

            if ($nodes->tipoComprobante() !== '09') {
                $lineaSurtido->appendChild($nodes->createTextElement('BaseImponibleSurtido', $nodes->formatearDecimal($surtido->subtotal_surtido)));
            }

            if ($surtido->impuestos->isNotEmpty()) {
                foreach ($surtido->impuestos as $impuesto) {
                    $this->impuestoBuilder->agregarImpuestoSurtidoElement($nodes, $lineaSurtido, $impuesto);
                }
            } else {
                $impuestoExento = $nodes->createElement('ImpuestoSurtido');
                $impuestoExento->appendChild($nodes->createTextElement('CodigoImpuestoSurtido', '01'));
                $impuestoExento->appendChild($nodes->createTextElement('CodigoTarifaIVASurtido', '01'));
                $impuestoExento->appendChild($nodes->createTextElement('TarifaSurtido', '0.00'));
                $impuestoExento->appendChild($nodes->createTextElement('MontoImpuestoSurtido', '0.00000'));
                $lineaSurtido->appendChild($impuestoExento);
            }

            $detalleSurtidoElement->appendChild($lineaSurtido);
        }

        $lineaDetalle->appendChild($detalleSurtidoElement);
    }
}
