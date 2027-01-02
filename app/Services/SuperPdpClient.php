<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use LogicException;

class SuperPdpClient
{
    /** @return array<string, mixed> */
    public function currentCompany(string $clientId, string $clientSecret): array
    {
        $company = $this->authenticated($clientId, $clientSecret)
            ->acceptJson()
            ->get($this->endpoint('/v1.beta/companies/me'))
            ->throw()
            ->json();
        if (! is_array($company)) {
            throw new LogicException('Super PDP n’a pas retourné une société exploitable.');
        }

        return $company;
    }

    /** @return array{company_id: ?string, verification_status: string, checked_at: string} */
    public function checkConnection(string $clientId, string $clientSecret): array
    {
        if (blank($clientId) || blank($clientSecret)) {
            throw new LogicException('Les identifiants serveur Super PDP sont incomplets.');
        }

        try {
            $token = Http::asForm()->acceptJson()->timeout(15)->post($this->endpoint('/oauth2/token'), [
                'grant_type' => 'client_credentials',
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
            ])->throw()->json();
            $accessToken = $token['access_token'] ?? null;
            if (! is_string($accessToken) || $accessToken === '') {
                throw new LogicException('Super PDP n’a pas retourné de jeton serveur exploitable.');
            }

            $session = Http::acceptJson()->timeout(15)->withToken($accessToken)
                ->get($this->endpoint('/v1.beta/oauth2_sessions/me'))
                ->throw()->json();
        } catch (ConnectionException) {
            throw new LogicException('Super PDP est temporairement inaccessible. Réessayez plus tard.');
        }

        return [
            'company_id' => is_scalar($session['company_id'] ?? null) ? (string) $session['company_id'] : null,
            'verification_status' => is_scalar($session['company_verification_status'] ?? null) ? (string) $session['company_verification_status'] : 'unknown',
            'checked_at' => now()->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $invoice */
    public function convertEn16931ToCii(string $clientId, string $clientSecret, array $invoice): string
    {
        return $this->authenticated($clientId, $clientSecret)
            ->accept('application/xml')
            ->post($this->endpoint('/v1.beta/invoices/convert?from=en16931&to=cii'), $invoice)
            ->throw()
            ->body();
    }

    /** @return array<string, mixed> */
    public function validateCii(string $clientId, string $clientSecret, string $content, string $filename): array
    {
        return $this->authenticated($clientId, $clientSecret)
            ->attach('file_name', $content, $filename)
            ->post($this->endpoint('/v1.beta/validation_reports'))
            ->throw()
            ->json();
    }

    /** @return array<string, mixed> */
    public function submitCii(string $clientId, string $clientSecret, string $content, string $externalId, string $processingRule): array
    {
        return $this->authenticated($clientId, $clientSecret)
            ->withBody($content, 'application/xml')
            ->post($this->endpoint('/v1.beta/invoices?external_id='.urlencode($externalId).'&processing_rule='.urlencode($processingRule)))
            ->throw()
            ->json();
    }

    /** @return array<string, mixed> */
    public function invoiceEvents(string $clientId, string $clientSecret, string $invoiceId, ?int $startingAfterId = null): array
    {
        $query = array_filter([
            'invoice_id' => $invoiceId,
            'starting_after_id' => $startingAfterId,
            'limit' => 1000,
        ], fn ($value): bool => $value !== null);

        return $this->authenticated($clientId, $clientSecret)
            ->acceptJson()
            ->get($this->endpoint('/v1.beta/invoice_events'), $query)
            ->throw()
            ->json();
    }

    /** @return array<string, mixed> */
    public function outgoingInvoices(string $clientId, string $clientSecret, ?int $endingBeforeId = null): array
    {
        $query = array_filter([
            'direction' => 'out',
            'order' => 'desc',
            'limit' => 1000,
            'ending_before_id' => $endingBeforeId,
        ], fn ($value): bool => $value !== null);

        return $this->authenticated($clientId, $clientSecret)
            ->acceptJson()
            ->get($this->endpoint('/v1.beta/invoices'), $query)
            ->throw()
            ->json();
    }

    /** @return array<string, mixed> */
    public function incomingInvoices(string $clientId, string $clientSecret, ?int $startingAfterId = null): array
    {
        $query = array_filter([
            'direction' => 'in',
            'order' => 'asc',
            'limit' => 1000,
            'starting_after_id' => $startingAfterId,
        ], fn ($value): bool => $value !== null);

        return $this->authenticated($clientId, $clientSecret)
            ->acceptJson()
            ->get($this->endpoint('/v1.beta/invoices'), $query)
            ->throw()
            ->json();
    }

    /** @return array{content: string, mime_type: string} */
    public function originalInvoice(string $clientId, string $clientSecret, string $invoiceId): array
    {
        $response = $this->authenticated($clientId, $clientSecret)
            ->get($this->endpoint('/v1.beta/invoices/'.urlencode($invoiceId)), ['format' => 'original'])
            ->throw();

        return [
            'content' => $response->body(),
            'mime_type' => strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0])),
        ];
    }

    /** @return array{status: 'available'|'empty', mime_type: ?string, content: ?string} */
    public function ereportingPreview(string $clientId, string $clientSecret, string $date, string $kind, string $roleCode = 'SE'): array
    {
        $response = $this->authenticated($clientId, $clientSecret)
            ->accept('application/xml')
            ->get($this->endpoint('/v1.beta/ereportings/preview'), [
                'date' => $date,
                'kind' => $kind,
                'role_code' => $roleCode,
            ])
            ->throw();

        if ($response->status() === 204) {
            return ['status' => 'empty', 'mime_type' => null, 'content' => null];
        }

        $mimeType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if ($response->status() !== 200 || ! in_array($mimeType, ['application/xml', 'text/xml', 'text/plain'], true)
            || ! $this->isSafePreviewXml($response->body())) {
            throw new LogicException('Super PDP a retourné un aperçu dans un format inattendu ; aucun aperçu n’a été enregistré.');
        }

        return ['status' => 'available', 'mime_type' => $mimeType, 'content' => $response->body()];
    }

    private function isSafePreviewXml(string $content): bool
    {
        if (trim($content) === '') {
            return false;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new \DOMDocument;

            return $document->loadXML($content, LIBXML_NONET) && $document->doctype === null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @return array<string, mixed> */
    public function ereportings(string $clientId, string $clientSecret, ?int $startingAfterId = null): array
    {
        return $this->authenticated($clientId, $clientSecret)
            ->acceptJson()
            ->get($this->endpoint('/v1.beta/ereportings'), array_filter([
                'role_code' => 'SE', 'order' => 'asc', 'limit' => 1000, 'starting_after_id' => $startingAfterId,
            ], fn (mixed $value): bool => $value !== null))
            ->throw()
            ->json();
    }

    public function generateSandboxInvoice(string $clientId, string $clientSecret, bool $b2c = false): string
    {
        return $this->authenticated($clientId, $clientSecret)
            ->accept('application/xml')
            ->get($this->endpoint('/v1.beta/invoices/generate_test_invoice'), ['format' => 'cii', 'b2c' => $b2c])
            ->throw()
            ->body();
    }

    public function updateVatRegime(string $clientId, string $clientSecret, string $vatRegime): void
    {
        $this->authenticated($clientId, $clientSecret)
            ->acceptJson()
            ->patch($this->endpoint('/v1.beta/companies'), ['vat_regime' => $vatRegime])
            ->throw();
    }

    private function authenticated(string $clientId, string $clientSecret): PendingRequest
    {
        try {
            $token = Http::asForm()->acceptJson()->timeout(15)->post($this->endpoint('/oauth2/token'), [
                'grant_type' => 'client_credentials', 'client_id' => $clientId, 'client_secret' => $clientSecret,
            ])->throw()->json('access_token');
        } catch (ConnectionException) {
            throw new LogicException('Super PDP est temporairement inaccessible. Réessayez plus tard.');
        }
        if (! is_string($token) || $token === '') {
            throw new LogicException('Super PDP n’a pas retourné de jeton serveur exploitable.');
        }

        return Http::timeout(30)->withToken($token);
    }

    private function endpoint(string $path): string
    {
        return rtrim((string) config('services.super_pdp.api_url'), '/').$path;
    }
}
