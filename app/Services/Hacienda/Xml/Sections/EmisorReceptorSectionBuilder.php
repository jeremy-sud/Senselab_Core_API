<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml\Sections;

use App\Exceptions\HaciendaException;
use App\Models\ComprobanteElectronicoFe;
use App\Services\Hacienda\Xml\XmlComprobanteBuilder;
use DOMElement;

/**
 * Constructor de encabezado, Emisor, Receptor y Condición de Venta para XML Hacienda v4.4.
 */
class EmisorReceptorSectionBuilder
{
    public function appendHeader(XmlNodeFactory $nodes, DOMElement $root, ComprobanteElectronicoFe $comprobante): void
    {
        $tipo = $nodes->tipoComprobante();

        $root->appendChild($nodes->createTextElement('Clave', (string) $comprobante->clave));
        $this->agregarProveedorSistemas($nodes, $root, $comprobante);

        if ($tipo !== '10') {
            $this->agregarCodigoActividadEmisor($nodes, $root, $comprobante);
        }

        if (in_array($tipo, ['01', '02', '03', '08'], true)) {
            $this->agregarCodigoActividadReceptor($nodes, $root, $comprobante);
        }

        $root->appendChild($nodes->createTextElement('NumeroConsecutivo', (string) $comprobante->consecutivo));
        $root->appendChild($nodes->createTextElement('FechaEmision', $nodes->formatearFechaIso8601($comprobante->fecha_emision)));
    }

    public function appendPartiesAndSaleTerms(XmlNodeFactory $nodes, DOMElement $root, ComprobanteElectronicoFe $comprobante): void
    {
        $this->agregarEmisor($nodes, $root, $comprobante);
        $this->agregarReceptor($nodes, $root, $comprobante);
        $this->agregarCondicionVenta($nodes, $root, $comprobante);

        if ($nodes->tipoComprobante() !== '10') {
            $this->agregarCondicionVentaOtros($nodes, $root, $comprobante);
            $this->agregarPlazoCredito($nodes, $root, $comprobante);
        }
    }

    protected function agregarProveedorSistemas(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        $proveedorSistemas = (string) (
            ($empresa !== null ? $empresa->proveedor_sistemas : null)
            ?? ($comprobante->metadata['proveedor_sistemas'] ?? null)
            ?? config('hacienda.proveedor_sistemas_cedula', config('hacienda.proveedor_sistemas', XmlComprobanteBuilder::DEFAULT_PROVEEDOR_SISTEMAS))
        );

        $proveedorSistemas = mb_substr(trim($proveedorSistemas), 0, 20);
        if ($proveedorSistemas === '') {
            $proveedorSistemas = XmlComprobanteBuilder::DEFAULT_PROVEEDOR_SISTEMAS;
        }

        $parent->appendChild($nodes->createTextElement('ProveedorSistemas', $proveedorSistemas));
    }

    protected function agregarCodigoActividadEmisor(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        $codigoActividad = (string) (
            ($comprobante->metadata['codigo_actividad'] ?? null)
            ?? ($empresa !== null ? $empresa->actividad_economica_principal : null)
            ?? ($empresa !== null ? ($empresa->metadata['codigo_actividad'] ?? null) : null)
            ?? '000000'
        );

        $codigoActividad = str_pad(mb_substr(preg_replace('/\D/', '', $codigoActividad) ?? '', 0, 6), 6, '0', STR_PAD_LEFT);
        $parent->appendChild($nodes->createTextElement('CodigoActividadEmisor', $codigoActividad));
    }

    protected function agregarCodigoActividadReceptor(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $codigo = $comprobante->codigo_actividad_receptor;

        if (!$codigo && $nodes->tipoComprobante() === '08') {
            $empresa = $comprobante->empresa;
            $codigo = ($empresa !== null ? $empresa->actividad_economica_principal : null) ?? '000000';
        }

        if ($codigo) {
            $normalizado = str_pad(mb_substr(preg_replace('/\D/', '', (string) $codigo) ?? '', 0, 6), 6, '0', STR_PAD_LEFT);
            $parent->appendChild($nodes->createTextElement('CodigoActividadReceptor', $normalizado));
        }
    }

    protected function agregarEmisor(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $empresa = $comprobante->empresa;
        if ($empresa === null) {
            throw HaciendaException::parametroInvalido('El comprobante no tiene empresa emisora asociada.');
        }

        $tipo = $nodes->tipoComprobante();
        $emisor = $nodes->createElement('Emisor');
        $emisor->appendChild($nodes->createTextElement('Nombre', mb_substr((string) $empresa->razon_social, 0, 100)));

        $identificacion = $nodes->createElement('Identificacion');
        $identificacion->appendChild($nodes->createTextElement('Tipo', (string) ($empresa->tipo_identificacion ?? '02')));
        $numeroId = preg_replace('/\D/', '', (string) $empresa->num_identificacion_dgt) ?? (string) $empresa->num_identificacion_dgt;
        $identificacion->appendChild($nodes->createTextElement('Numero', mb_substr($numeroId, 0, 20)));
        $emisor->appendChild($identificacion);

        if ($tipo === '10') {
            $this->agregarCorreosEmisor($nodes, $emisor, (string) ($empresa->email ?? ''));
            $parent->appendChild($emisor);

            return;
        }

        if ($empresa->registro_fiscal_8707) {
            $emisor->appendChild($nodes->createTextElement('Registrofiscal8707', mb_substr((string) $empresa->registro_fiscal_8707, 0, 12)));
        }

        if ($empresa->nombre_comercial) {
            $emisor->appendChild($nodes->createTextElement('NombreComercial', mb_substr((string) $empresa->nombre_comercial, 0, 80)));
        }

        $ubicacion = $nodes->createElement('Ubicacion');
        $ubicacion->appendChild($nodes->createTextElement('Provincia', $nodes->normalizarProvincia($empresa->provincia)));
        $ubicacion->appendChild($nodes->createTextElement('Canton', $nodes->normalizarDosDigitos($empresa->canton)));
        $ubicacion->appendChild($nodes->createTextElement('Distrito', $nodes->normalizarDosDigitos($empresa->distrito)));

        if ($empresa->barrio && mb_strlen(trim((string) $empresa->barrio)) >= 5) {
            $ubicacion->appendChild($nodes->createTextElement('Barrio', mb_substr(trim((string) $empresa->barrio), 0, 50)));
        }

        $ubicacion->appendChild($nodes->createTextElement('OtrasSenas', mb_substr((string) ($empresa->direccion ?: 'San José, Costa Rica'), 0, 250)));
        $emisor->appendChild($ubicacion);

        if ($tipo === '08' && $comprobante->emisor_otras_senas_extranjero) {
            $emisor->appendChild($nodes->createTextElement('OtrasSenasExtranjero', mb_substr((string) $comprobante->emisor_otras_senas_extranjero, 0, 300)));
        }

        if ($empresa->telefono) {
            $digitosTel = preg_replace('/\D/', '', (string) $empresa->telefono) ?? '';
            if (strlen($digitosTel) >= 3) {
                $telefono = $nodes->createElement('Telefono');
                $telefono->appendChild($nodes->createTextElement('CodigoPais', '506'));
                $telefono->appendChild($nodes->createTextElement('NumTelefono', mb_substr($digitosTel, 0, 20)));
                $emisor->appendChild($telefono);
            }
        }

        $this->agregarCorreosEmisor($nodes, $emisor, (string) ($empresa->email ?? ''));
        $parent->appendChild($emisor);
    }

    protected function agregarCorreosEmisor(XmlNodeFactory $nodes, DOMElement $emisor, string $rawEmail): void
    {
        $emails = array_values(array_filter(array_map(
            static fn (string $e): string => trim($e),
            preg_split('/[;,]\s*/', $rawEmail) ?: []
        )));

        $emails = array_slice($emails, 0, 4);

        if ($emails === [] && $nodes->tipoComprobante() !== '08') {
            $emails = ['facturacion@senselab.cr'];
        }

        foreach ($emails as $email) {
            $emisor->appendChild($nodes->createTextElement('CorreoElectronico', mb_substr($email, 0, 160)));
        }
    }

    protected function agregarReceptor(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $tipo = $nodes->tipoComprobante();

        if (!$comprobante->receptor_numero_identificacion && !$comprobante->receptor_nombre) {
            return;
        }

        $receptor = $nodes->createElement('Receptor');
        $nombreReceptor = (string) ($comprobante->receptor_nombre ?: 'Cliente');
        $receptor->appendChild($nodes->createTextElement('Nombre', mb_substr($nombreReceptor, 0, 100)));

        if ($comprobante->receptor_numero_identificacion) {
            $identificacion = $nodes->createElement('Identificacion');
            $identificacion->appendChild($nodes->createTextElement('Tipo', (string) ($comprobante->receptor_tipo_identificacion ?? '01')));
            $identificacion->appendChild($nodes->createTextElement('Numero', mb_substr((string) $comprobante->receptor_numero_identificacion, 0, 20)));
            $receptor->appendChild($identificacion);
        }

        if ($tipo === '10') {
            if ($comprobante->receptor_email) {
                $receptor->appendChild($nodes->createTextElement('CorreoElectronico', mb_substr((string) $comprobante->receptor_email, 0, 160)));
            }
            $parent->appendChild($receptor);

            return;
        }

        if ($comprobante->receptor_nombre_comercial) {
            $receptor->appendChild($nodes->createTextElement('NombreComercial', mb_substr((string) $comprobante->receptor_nombre_comercial, 0, 80)));
        }

        if ($tipo !== '09' && $comprobante->receptor_provincia) {
            $ubicacion = $nodes->createElement('Ubicacion');
            $ubicacion->appendChild($nodes->createTextElement('Provincia', $nodes->normalizarProvincia($comprobante->receptor_provincia)));
            $ubicacion->appendChild($nodes->createTextElement('Canton', $nodes->normalizarDosDigitos($comprobante->receptor_canton)));
            $ubicacion->appendChild($nodes->createTextElement('Distrito', $nodes->normalizarDosDigitos($comprobante->receptor_distrito)));

            if ($comprobante->receptor_barrio && mb_strlen(trim((string) $comprobante->receptor_barrio)) >= 5) {
                $ubicacion->appendChild($nodes->createTextElement('Barrio', mb_substr(trim((string) $comprobante->receptor_barrio), 0, 50)));
            }

            $ubicacion->appendChild($nodes->createTextElement('OtrasSenas', mb_substr((string) ($comprobante->receptor_otras_senas ?: 'No indicado'), 0, 250)));
            $receptor->appendChild($ubicacion);
        }

        if ($tipo !== '08' && $comprobante->receptor_otras_senas_extranjero) {
            $receptor->appendChild($nodes->createTextElement('OtrasSenasExtranjero', mb_substr((string) $comprobante->receptor_otras_senas_extranjero, 0, 300)));
        }

        if ($comprobante->receptor_telefono_numero) {
            $digitosTel = preg_replace('/\D/', '', (string) $comprobante->receptor_telefono_numero) ?? '';
            if (strlen($digitosTel) >= 3) {
                $telefono = $nodes->createElement('Telefono');
                $telefono->appendChild($nodes->createTextElement('CodigoPais', (string) ($comprobante->receptor_telefono_codigo_pais ?? '506')));
                $telefono->appendChild($nodes->createTextElement('NumTelefono', mb_substr($digitosTel, 0, 20)));
                $receptor->appendChild($telefono);
            }
        }

        if ($comprobante->receptor_email) {
            $receptor->appendChild($nodes->createTextElement('CorreoElectronico', mb_substr((string) $comprobante->receptor_email, 0, 160)));
        }

        $parent->appendChild($receptor);
    }

    protected function agregarCondicionVenta(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        $condicion = (string) ($comprobante->condicion_venta ?: '01');

        if ($nodes->tipoComprobante() === '10' && !in_array($condicion, ['09', '11'], true)) {
            $condicion = '11';
        }

        $parent->appendChild($nodes->createTextElement('CondicionVenta', $condicion));
    }

    protected function agregarCondicionVentaOtros(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if ($comprobante->condicion_venta === '99' && $comprobante->condicion_venta_otros) {
            $parent->appendChild($nodes->createTextElement('CondicionVentaOtros', mb_substr((string) $comprobante->condicion_venta_otros, 0, 100)));
        }
    }

    protected function agregarPlazoCredito(XmlNodeFactory $nodes, DOMElement $parent, ComprobanteElectronicoFe $comprobante): void
    {
        if (in_array($comprobante->condicion_venta, ['02', '08', '10'], true) && $comprobante->plazo_credito) {
            $parent->appendChild($nodes->createTextElement('PlazoCredito', (string) (int) $comprobante->plazo_credito));
        }
    }
}
