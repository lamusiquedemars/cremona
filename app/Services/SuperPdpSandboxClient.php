<?php

namespace App\Services;

use Illuminate\Support\Str;
use LogicException;

class SuperPdpSandboxClient
{
    /** @return array{company_id: ?string, verification_status: string, checked_at: string} */
    public function checkConnection(): array
    {
        $credentials = $this->verifiedCredentials();
        $state = app(SuperPdpClient::class)->checkConnection($credentials['client_id'], $credentials['client_secret']);
        $state['company_id'] = (string) $credentials['company_id'];

        return $state;
    }

    public function isConfigured(): bool
    {
        return filled(config('services.super_pdp.sandbox_client_id'))
            && filled(config('services.super_pdp.sandbox_client_secret'));
    }

    public function generateTestInvoice(bool $b2c = false): string
    {
        $credentials = $this->verifiedCredentials();

        return app(SuperPdpClient::class)->generateSandboxInvoice($credentials['client_id'], $credentials['client_secret'], $b2c);
    }

    /** @return array<string, mixed> */
    public function validateAndSubmitTestInvoice(bool $b2c = false): array
    {
        $credentials = $this->verifiedCredentials();
        $clientId = $credentials['client_id'];
        $clientSecret = $credentials['client_secret'];
        $content = app(SuperPdpClient::class)->generateSandboxInvoice($clientId, $clientSecret, $b2c);
        $report = app(SuperPdpClient::class)->validateCii($clientId, $clientSecret, $content, 'sandbox-test.xml');
        if (data_get($report, 'data.0.is_valid') !== true) {
            throw new LogicException('Le CII sandbox généré n’a pas été validé par Super PDP.');
        }

        return app(SuperPdpClient::class)->submitCii($clientId, $clientSecret, $content, 'sandbox-'.Str::uuid(), $b2c ? 'B2C' : 'B2B');
    }

    public function setMonthlyVatRegime(): void
    {
        $credentials = $this->verifiedCredentials();
        $clientId = $credentials['client_id'];
        $clientSecret = $credentials['client_secret'];

        app(SuperPdpClient::class)->updateVatRegime($clientId, $clientSecret, 'monthly');
    }

    /** @return array<string, mixed> */
    public function ereportingPreview(string $date, string $kind): array
    {
        $credentials = $this->verifiedCredentials();

        return app(SuperPdpClient::class)->ereportingPreview($credentials['client_id'], $credentials['client_secret'], $date, $kind);
    }

    /** @return array{client_id: string, client_secret: string, company_id: int} */
    private function verifiedCredentials(): array
    {
        $clientId = config('services.super_pdp.sandbox_client_id');
        $clientSecret = config('services.super_pdp.sandbox_client_secret');
        if (! is_string($clientId) || $clientId === '' || ! is_string($clientSecret) || $clientSecret === '') {
            throw new LogicException('Les identifiants serveur Super PDP sandbox ne sont pas configurés.');
        }

        $company = app(SuperPdpClient::class)->currentCompany($clientId, $clientSecret);
        if (($company['env'] ?? null) !== 'sandbox' || ! is_int($company['id'] ?? null) || $company['id'] <= 0) {
            throw new LogicException('Le compte Super PDP n’est pas confirmé comme sandbox ; aucune opération de test n’a été lancée.');
        }

        return ['client_id' => $clientId, 'client_secret' => $clientSecret, 'company_id' => $company['id']];
    }
}
