<?php

declare(strict_types=1);

namespace Hashim\Zatca\Api;

use Closure;

/**
 * Client for the Fatoora e-invoicing APIs.
 *
 * Credentials are the "binarySecurityToken" and "secret" returned at onboarding.
 */
final class FatooraClient
{
    public const SANDBOX = 'https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal';
    public const SIMULATION = 'https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation';
    public const PRODUCTION = 'https://gw-fatoora.zatca.gov.sa/e-invoicing/core';

    private readonly Closure $transport;

    /**
     * @param (Closure(string, string, array<string,string>, string): array{0: int, 1: string})|null $transport
     *        receives method, URL, headers and body; returns status and body. Defaults to cURL.
     */
    public function __construct(
        private readonly string $baseUrl = self::SANDBOX,
        private readonly ?string $securityToken = null,
        private readonly ?string $secret = null,
        ?Closure $transport = null,
    ) {
        $this->transport = $transport ?? self::curl(...);
    }

    public function withCredentials(string $securityToken, string $secret): self
    {
        return new self($this->baseUrl, $securityToken, $secret, $this->transport);
    }

    /** @return array<mixed> binarySecurityToken, secret, requestID */
    public function requestComplianceCsid(string $csrPem, string $otp): array
    {
        return $this->send('POST', '/compliance', ['csr' => base64_encode($csrPem)], ['OTP' => $otp], false);
    }

    /** @return array<mixed> */
    public function checkCompliance(string $invoiceHash, string $uuid, string $signedXml): array
    {
        return $this->send('POST', '/compliance/invoices', $this->invoiceBody($invoiceHash, $uuid, $signedXml));
    }

    /** @return array<mixed> binarySecurityToken, secret, requestID */
    public function requestProductionCsid(string $complianceRequestId): array
    {
        return $this->send('POST', '/production/csids', ['compliance_request_id' => $complianceRequestId]);
    }

    /**
     * Report a simplified (B2C) invoice.
     *
     * @return array<mixed>
     */
    public function report(string $invoiceHash, string $uuid, string $signedXml): array
    {
        return $this->send('POST', '/invoices/reporting/single', $this->invoiceBody($invoiceHash, $uuid, $signedXml), ['Clearance-Status' => '0']);
    }

    /**
     * Clear a standard (B2B) invoice.
     *
     * @return array<mixed>
     */
    public function clear(string $invoiceHash, string $uuid, string $signedXml): array
    {
        return $this->send('POST', '/invoices/clearance/single', $this->invoiceBody($invoiceHash, $uuid, $signedXml), ['Clearance-Status' => '1']);
    }

    /** @return array<string,string> */
    private function invoiceBody(string $invoiceHash, string $uuid, string $signedXml): array
    {
        return ['invoiceHash' => $invoiceHash, 'uuid' => $uuid, 'invoice' => base64_encode($signedXml)];
    }

    /**
     * @param array<string,string> $payload
     * @param array<string,string> $headers
     * @return array<mixed>
     */
    private function send(string $method, string $path, array $payload, array $headers = [], bool $auth = true): array
    {
        $headers += [
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
            'Accept-Version' => 'V2',
            'Accept-Language' => 'en',
        ];
        if ($auth) {
            if ($this->securityToken === null || $this->secret === null) {
                throw new FatooraException('This call needs a security token and secret.');
            }
            $headers['Authorization'] = 'Basic ' . base64_encode($this->securityToken . ':' . $this->secret);
        }

        [$status, $body] = ($this->transport)($method, rtrim($this->baseUrl, '/') . $path, $headers, (string) json_encode($payload));
        $decoded = json_decode($body, true);
        $decoded = is_array($decoded) ? $decoded : ['raw' => $body];

        if ($status < 200 || $status >= 300) {
            throw new FatooraException("Fatoora API returned HTTP {$status} for {$path}.", $status, $decoded);
        }

        return $decoded;
    }

    /**
     * @param array<string,string> $headers
     * @return array{0: int, 1: string}
     */
    private static function curl(string $method, string $url, array $headers, string $body): array
    {
        if (!function_exists('curl_init')) {
            throw new FatooraException('ext-curl is required, or pass your own transport.');
        }
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }
        $handle = curl_init($url);
        if ($handle === false) {
            throw new FatooraException('Could not start the request.');
        }
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method === '' ? 'POST' : $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);
        $response = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if (!is_string($response)) {
            throw new FatooraException('Request failed: ' . $error);
        }

        return [$status, $response];
    }
}
