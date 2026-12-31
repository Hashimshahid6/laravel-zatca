<?php

declare(strict_types=1);

namespace Hashim\Zatca\Onboarding;

use Hashim\Zatca\InvoiceSigner;
use Hashim\Zatca\Support\VatNumber;
use InvalidArgumentException;
use RuntimeException;

/**
 * Creates the secp256k1 key and PKCS#10 CSR used to onboard an invoicing solution (EGS) with ZATCA.
 *
 * Keep the private key secret: store it encrypted and never commit it.
 */
final class CsrGenerator
{
    public const SANDBOX = 'TSTZATCA-Code-Signing';
    public const SIMULATION = 'PREZATCA-Code-Signing';
    public const PRODUCTION = 'ZATCA-Code-Signing';

    public function __construct(
        private readonly string $commonName,
        private readonly string $organizationName,
        private readonly string $branchName,
        private readonly string $vatNumber,
        private readonly string $solutionProvider,
        private readonly string $model,
        private readonly string $serialNumber,
        private readonly string $location,
        private readonly string $industry,
        private readonly string $invoiceTypes = '1100',
        private readonly string $environment = self::SANDBOX,
        private readonly ?string $opensslConfig = null,
    ) {
        if (!VatNumber::isValid($vatNumber)) {
            throw new InvalidArgumentException('VAT number must be 15 digits, starting and ending with 3.');
        }
        if (preg_match('/^[01]{4}$/', $invoiceTypes) !== 1) {
            throw new InvalidArgumentException('Invoice types must be 4 digits of 0/1 (TSCZ), e.g. 1100.');
        }
        if (!in_array($environment, [self::SANDBOX, self::SIMULATION, self::PRODUCTION], true)) {
            throw new InvalidArgumentException('Unknown environment.');
        }
        foreach (
            [$commonName, $organizationName, $branchName, $solutionProvider, $model, $serialNumber, $location, $industry] as $value
        ) {
            // these values are written into an OpenSSL config file
            if (trim($value) === '' || preg_match('/[\x00-\x1F$\\\\#"|]/', $value) === 1) {
                throw new InvalidArgumentException("CSR values must be non-empty and free of control characters, \$, \\, #, quotes and |: '{$value}'");
            }
        }
    }

    public function config(): string
    {
        return implode("\n", [
            'oid_section = zatca_oids',
            '[zatca_oids]',
            'certificateTemplateName = 1.3.6.1.4.1.311.20.2',
            '[req]',
            'prompt = no',
            'utf8 = yes',
            'string_mask = utf8only',
            'distinguished_name = dn',
            'req_extensions = v3_req',
            '[v3_req]',
            'certificateTemplateName = ASN1:UTF8String:' . $this->environment,
            'subjectAltName = dirName:alt',
            '[alt]',
            "SN = 1-{$this->solutionProvider}|2-{$this->model}|3-{$this->serialNumber}",
            "UID = {$this->vatNumber}",
            "title = {$this->invoiceTypes}",
            "registeredAddress = {$this->location}",
            "businessCategory = {$this->industry}",
            '[dn]',
            'C = SA',
            "OU = {$this->branchName}",
            "O = {$this->organizationName}",
            "CN = {$this->commonName}",
        ]) . "\n";
    }

    /** @return array{csr: string, privateKey: string} PEM strings */
    public function generate(): array
    {
        $file = tempnam(sys_get_temp_dir(), 'zatca');
        if ($file === false) {
            throw new RuntimeException('Could not create a temporary file.');
        }
        try {
            file_put_contents($file, $this->config());
            $options = ['config' => $file, 'private_key_bits' => 2048, 'curve_name' => InvoiceSigner::CURVE, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'digest_alg' => 'sha256'];
            $key = openssl_pkey_new($options);
            if ($key === false) {
                throw new RuntimeException('Key generation failed: ' . (string) openssl_error_string());
            }
            $request = openssl_csr_new(
                ['countryName' => 'SA', 'organizationalUnitName' => $this->branchName, 'organizationName' => $this->organizationName, 'commonName' => $this->commonName],
                $key,
                $options + ['req_extensions' => 'v3_req']
            );
            if (!$request instanceof \OpenSSLCertificateSigningRequest
                || !openssl_csr_export($request, $csr)
                || !openssl_pkey_export($key, $pem, null, $options)) {
                throw new RuntimeException('CSR generation failed: ' . (string) openssl_error_string());
            }

            return ['csr' => (string) $csr, 'privateKey' => (string) $pem];
        } finally {
            @unlink($file);
        }
    }
}
