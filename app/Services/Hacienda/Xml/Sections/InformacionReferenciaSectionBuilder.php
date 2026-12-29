<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Models\ComprobanteElectronicoFe;
use DOMElement;

/**
 * Constructor de <InformacionReferencia>, <OtrosCargos> y <Otros> v4.4.
 */
class InformacionReferenciaSectionBuilder
{
    public function appendInformacionReferencia(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->informacionReferencia->isNotEmpty()) {
            foreach ($comprobante->informacionReferencia->take(10) as $ref) {
                $infoRefElement = $nodes->createElement('InformacionReferencia');
                $infoRefElement->appendChild($nodes->createTextElement('TipoDocIR', (string) $ref->tipo_doc));

                if ($ref->tipo_doc === '99' && $ref->tipo_doc_otro) {
                    $infoRefElement->appendChild($nodes->createTextElement('TipoDocRefOTRO', mb_substr((string) $ref->tipo_doc_otro, 0, 100)));
                }

                $infoRefElement->appendChild($nodes->createTextElement('Numero', mb_substr((string) $ref->numero, 0, 50)));
                $infoRefElement->appendChild($nodes->createTextElement('FechaEmisionIR', $nodes->formatearFechaIso8601($ref->fecha_emision)));
                $infoRefElement->appendChild($nodes->createTextElement('Codigo', (string) $ref->codigo));

                if ($ref->codigo === '99' && $ref->codigo_referencia_otro) {
                    $infoRefElement->appendChild($nodes->createTextElement('CodigoReferenciaOTRO', mb_substr((string) $ref->codigo_referencia_otro, 0, 100)));
                }

                if ($ref->razon) {
                    $infoRefElement->appendChild($nodes->createTextElement('Razon', mb_substr((string) $ref->razon, 0, 180)));
                }

                $parent->appendChild($infoRefElement);
            }

            return;
        }

        if (!isset($comprobante->metadata['documento_referencia']) || !is_array($comprobante->metadata['documento_referencia'])) {
            return;
        }

        $infoRef = $comprobante->metadata['documento_referencia'];
        $informacionReferencia = $nodes->createElement('InformacionReferencia');

        $tipoDocValue = (string) ($infoRef['tipo_documento'] ?? $infoRef['tipo_doc'] ?? '01');
        $informacionReferencia->appendChild($nodes->createTextElement('TipoDocIR', $tipoDocValue));

        if ($tipoDocValue === '99' && !empty($infoRef['tipo_documento_otro'])) {
            $informacionReferencia->appendChild($nodes->createTextElement('TipoDocRefOTRO', mb_substr((string) $infoRef['tipo_documento_otro'], 0, 100)));
        }

        $informacionReferencia->appendChild($nodes->createTextElement('Numero', mb_substr((string) ($infoRef['numero'] ?? ''), 0, 50)));
        $informacionReferencia->appendChild($nodes->createTextElement('FechaEmisionIR', $nodes->formatearFechaIso8601($infoRef['fecha_emision'] ?? now())));

        $codigoValue = (string) ($infoRef['codigo'] ?? '01');
        $informacionReferencia->appendChild($nodes->createTextElement('Codigo', $codigoValue));

        if ($codigoValue === '99' && !empty($infoRef['codigo_referencia_otro'])) {
            $informacionReferencia->appendChild($nodes->createTextElement('CodigoReferenciaOTRO', mb_substr((string) $infoRef['codigo_referencia_otro'], 0, 100)));
        }

        if (!empty($infoRef['razon'])) {
            $informacionReferencia->appendChild($nodes->createTextElement('Razon', mb_substr((string) $infoRef['razon'], 0, 180)));
        }

        $parent->appendChild($informacionReferencia);
    }

    public function appendOtrosCargos(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->otrosCargos->isEmpty()) {
            return;
        }

        foreach ($comprobante->otrosCargos->take(15) as $cargo) {
            $otrosCargos = $nodes->createElement('OtrosCargos');
            $otrosCargos->appendChild($nodes->createTextElement('TipoDocumentoOC', (string) $cargo->tipo_documento_oc));

            if ($cargo->tipo_documento_oc === '99' && $cargo->tipo_documento_otros) {
                $otrosCargos->appendChild($nodes->createTextElement('TipoDocumentoOTROS', mb_substr((string) $cargo->tipo_documento_otros, 0, 100)));
            }

            if ($cargo->tercero_numero_identificacion) {
                $identificacionTercero = $nodes->createElement('IdentificacionTercero');
                $identificacionTercero->appendChild($nodes->createTextElement('Tipo', (string) ($cargo->tercero_tipo_identificacion ?? '01')));
                $identificacionTercero->appendChild($nodes->createTextElement('Numero', mb_substr((string) $cargo->tercero_numero_identificacion, 0, 20)));
                $otrosCargos->appendChild($identificacionTercero);

                if ($cargo->nombre_tercero) {
                    $otrosCargos->appendChild($nodes->createTextElement('NombreTercero', mb_substr((string) $cargo->nombre_tercero, 0, 100)));
                }
            }

            $otrosCargos->appendChild($nodes->createTextElement('Detalle', mb_substr((string) $cargo->detalle, 0, 160)));

            if ($cargo->porcentaje_oc !== null && bccomp($nodes->aDecimalBc($cargo->porcentaje_oc), '0', 5) > 0) {
                $otrosCargos->appendChild($nodes->createTextElement('PorcentajeOC', $nodes->formatearDecimal($cargo->porcentaje_oc)));
            }

            $otrosCargos->appendChild($nodes->createTextElement('MontoCargo', $nodes->formatearDecimal($cargo->monto_cargo)));
            $parent->appendChild($otrosCargos);
        }
    }

    public function appendOtros(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $metadata = $comprobante->metadata ?? [];
        $tieneOtroTexto = !empty($metadata['otros']) && is_array($metadata['otros']);
        $tieneOtroContenido = !empty($metadata['otros_contenido']) && is_array($metadata['otros_contenido']);

        if (!$tieneOtroTexto && !$tieneOtroContenido) {
            return;
        }

        $otros = $nodes->createElement('Otros');

        if ($tieneOtroTexto) {
            foreach ($metadata['otros'] as $otro) {
                $otros->appendChild($nodes->createTextElement('OtroTexto', mb_substr((string) $otro, 0, 500)));
            }
        }

        if ($tieneOtroContenido) {
            foreach ($metadata['otros_contenido'] as $contenido) {
                $otros->appendChild($nodes->createTextElement('OtroContenido', mb_substr((string) $contenido, 0, 500)));
            }
        }

        $parent->appendChild($otros);
    }
}
