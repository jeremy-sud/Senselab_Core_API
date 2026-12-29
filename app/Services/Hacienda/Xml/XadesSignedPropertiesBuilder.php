<?php

declare(strict_types=1);

namespace App\Services\Hacienda\Xml;

use DOMDocument;
use DOMElement;

/**
 * Constructor de nodos XMLDSig/XAdES (`ds:KeyInfo`, `ds:Object`, `xades:SignedProperties` — FASE 61.4).
 */
class XadesSignedPropertiesBuilder
{
    public function __construct(
        private readonly XadesCertificateHelper $certHelper = new XadesCertificateHelper(),
    ) {
    }

    public function createKeyInfo(DOMDocument $doc, string $keyInfoId, string $certificate): DOMElement
    {
        $keyInfo = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:KeyInfo');
        $keyInfo->setAttribute('Id', $keyInfoId);

        $x509Data = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:X509Data');
        $certClean = $this->certHelper->cleanCertificate($certificate);

        $x509Cert = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:X509Certificate');
        $x509Cert->appendChild($doc->createTextNode($certClean));
        $x509Data->appendChild($x509Cert);

        $keyInfo->appendChild($x509Data);

        return $keyInfo;
    }

    public function createXadesObject(DOMDocument $doc, string $signatureId, DOMElement $signedProperties): DOMElement
    {
        $object = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:Object');

        $qualifyingProps = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:QualifyingProperties');
        $qualifyingProps->setAttribute('Target', '#' . $signatureId);
        $qualifyingProps->appendChild($signedProperties);

        $object->appendChild($qualifyingProps);

        return $object;
    }

    /**
     * @param array<string, mixed> $certInfo
     * @param callable(string): string $digestFn
     */
    public function createSignedProperties(
        DOMDocument $doc,
        string $signatureId,
        string $signingTime,
        string $certificate,
        array $certInfo,
        XadesSignatureProfile $profile,
        string $policyUrl,
        string $policyHash,
        callable $digestFn,
    ): DOMElement {
        $signedProps = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SignedProperties');
        $signedProps->setAttribute('Id', 'xades-' . $signatureId);

        $signedProps->appendChild($this->createSignedSignatureProperties(
            $doc,
            $signingTime,
            $certificate,
            $certInfo,
            $profile,
            $policyUrl,
            $policyHash,
            $digestFn
        ));

        $signedProps->appendChild($this->createSignedDataObjectProperties($doc));

        return $signedProps;
    }

    /**
     * @param array<string, mixed> $certInfo
     * @param callable(string): string $digestFn
     */
    private function createSignedSignatureProperties(
        DOMDocument $doc,
        string $signingTimeValue,
        string $certificate,
        array $certInfo,
        XadesSignatureProfile $profile,
        string $policyUrl,
        string $policyHash,
        callable $digestFn,
    ): DOMElement {
        $props = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SignedSignatureProperties');

        $signingTime = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SigningTime');
        $signingTime->appendChild($doc->createTextNode($signingTimeValue));
        $props->appendChild($signingTime);

        $props->appendChild($this->createSigningCertificate($doc, $certificate, $certInfo, $profile, $digestFn));
        $props->appendChild($this->createSignaturePolicyIdentifier($doc, $profile, $policyUrl, $policyHash));

        return $props;
    }

    /**
     * @param array<string, mixed> $certInfo
     * @param callable(string): string $digestFn
     */
    private function createSigningCertificate(
        DOMDocument $doc,
        string $certificate,
        array $certInfo,
        XadesSignatureProfile $profile,
        callable $digestFn,
    ): DOMElement {
        $signingCert = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SigningCertificate');
        $cert = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:Cert');

        $certDigest = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:CertDigest');
        $digestMethod = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $profile->digestMethodUri);
        $certDigest->appendChild($digestMethod);

        $certDer = $this->certHelper->getCertificateDer($certificate);
        $digest = $digestFn($certDer);
        $digestValue = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:DigestValue');
        $digestValue->appendChild($doc->createTextNode($digest));
        $certDigest->appendChild($digestValue);

        $cert->appendChild($certDigest);

        $issuerSerial = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:IssuerSerial');

        $x509IssuerName = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:X509IssuerName');
        $x509IssuerName->appendChild($doc->createTextNode($this->certHelper->buildIssuerDN($certInfo)));
        $issuerSerial->appendChild($x509IssuerName);

        $x509Serial = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:X509SerialNumber');
        $x509Serial->appendChild($doc->createTextNode($this->certHelper->extractSerialNumberDecimal($certInfo)));
        $issuerSerial->appendChild($x509Serial);

        $cert->appendChild($issuerSerial);
        $signingCert->appendChild($cert);

        return $signingCert;
    }

    private function createSignaturePolicyIdentifier(
        DOMDocument $doc,
        XadesSignatureProfile $profile,
        string $policyUrl,
        string $policyHash,
    ): DOMElement {
        $policyId = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SignaturePolicyIdentifier');
        $sigPolicyId = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SignaturePolicyId');

        $sigPolicyIdInner = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SigPolicyId');
        $identifier = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:Identifier');
        $identifier->appendChild($doc->createTextNode($policyUrl));
        $sigPolicyIdInner->appendChild($identifier);
        $sigPolicyId->appendChild($sigPolicyIdInner);

        $sigPolicyHash = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SigPolicyHash');

        $digestMethod = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:DigestMethod');
        $digestMethod->setAttribute('Algorithm', $profile->policyDigestMethodUri);
        $sigPolicyHash->appendChild($digestMethod);

        $digestValue = $doc->createElementNS(XadesSignatureProfile::NS_DS, 'ds:DigestValue');
        $digestValue->appendChild($doc->createTextNode($policyHash));
        $sigPolicyHash->appendChild($digestValue);

        $sigPolicyId->appendChild($sigPolicyHash);
        $policyId->appendChild($sigPolicyId);

        return $policyId;
    }

    private function createSignedDataObjectProperties(DOMDocument $doc): DOMElement
    {
        $props = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:SignedDataObjectProperties');

        $dataFormat = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:DataObjectFormat');
        $dataFormat->setAttribute('ObjectReference', '#r-id-1');

        $mimeType = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:MimeType');
        $mimeType->appendChild($doc->createTextNode('text/xml'));
        $dataFormat->appendChild($mimeType);

        $encoding = $doc->createElementNS(XadesSignatureProfile::NS_XADES, 'xades:Encoding');
        $encoding->appendChild($doc->createTextNode('UTF-8'));
        $dataFormat->appendChild($encoding);

        $props->appendChild($dataFormat);

        return $props;
    }
}
