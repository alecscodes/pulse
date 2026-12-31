<?php

namespace App\Services;

use App\Enums\SslStatus;
use App\Models\Monitor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use OpenSSLCertificate;

class SslCheckService
{
    private const int TIMEOUT = 10;

    /**
     * Read and verify the certificate served for an HTTPS URL.
     */
    public function check(string $url): SslCheckResult
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
            return new SslCheckResult(SslStatus::Unreachable, error: 'URL is not HTTPS');
        }

        $port = parse_url($url, PHP_URL_PORT) ?: 443;

        [$certificate, $error, $isRejected] = $this->fetchCertificate($host, $port, verify: true);

        if ($certificate !== null) {
            return $this->describe($certificate, null);
        }

        if (! $isRejected) {
            return new SslCheckResult(SslStatus::Unreachable, error: $error);
        }

        // Connect again without verification, only to learn what is wrong with the certificate.
        [$certificate, $connectionError] = $this->fetchCertificate($host, $port, verify: false);

        return $certificate !== null
            ? $this->describe($certificate, $error)
            : new SslCheckResult(SslStatus::Unreachable, error: $connectionError);
    }

    /**
     * Check the monitor's certificate and store what was learned. An unreachable server keeps the
     * certificate details that are already known.
     */
    public function refresh(Monitor $monitor, ?SslCheckResult $result = null): SslCheckResult
    {
        $result ??= $this->check($monitor->url);

        $monitor->fill([
            'ssl_status' => $result->status,
            'ssl_error_message' => $result->error,
            'ssl_last_checked_at' => now(),
        ]);

        if ($result->status !== SslStatus::Unreachable) {
            $monitor->fill([
                'ssl_issuer' => $result->issuer,
                'ssl_valid_from' => $result->validFrom,
                'ssl_expires_at' => $result->expiresAt,
            ]);

            if ($monitor->isDirty('ssl_expires_at')) {
                $monitor->ssl_notified_threshold = null;
            }
        }

        $monitor->save();

        if ($result->status !== SslStatus::Valid) {
            Log::channel('database')->warning('SSL certificate problem', [
                'category' => 'ssl',
                'monitor_id' => $monitor->id,
                'monitor_name' => $monitor->name,
                'status' => $result->status->value,
                'error' => $result->error,
            ]);
        }

        return $result;
    }

    /**
     * Get the certificate the server presents.
     *
     * @return array{OpenSSLCertificate|null, string|null, bool} the certificate, why there is none, and whether verification rejected it
     */
    private function fetchCertificate(string $host, int $port, bool $verify): array
    {
        $warnings = [];
        set_error_handler(function (int $level, string $message) use (&$warnings) {
            $warnings[] = $message;

            return true;
        });

        try {
            $socket = stream_socket_client(
                "ssl://{$host}:{$port}",
                $errorCode,
                $errorMessage,
                self::TIMEOUT,
                STREAM_CLIENT_CONNECT,
                stream_context_create(['ssl' => $this->tlsOptions($host, $verify)]),
            );
        } finally {
            restore_error_handler();
        }

        if ($socket === false) {
            $warning = implode(' ', $warnings);

            return match (true) {
                str_contains($warning, 'did not match expected') => [null, 'Certificate was issued for another host', true],
                str_contains($warning, 'certificate verify failed') => [null, 'Certificate is not trusted (self-signed or incomplete chain)', true],
                default => [null, $errorMessage ?: 'Connection failed', false],
            };
        }

        $certificate = stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? null;
        fclose($socket);

        return $certificate instanceof OpenSSLCertificate
            ? [$certificate, null, false]
            : [null, 'Could not retrieve certificate', false];
    }

    /**
     * Get the stream options for the TLS connection.
     *
     * @return array<string, mixed>
     */
    protected function tlsOptions(string $host, bool $verify): array
    {
        return [
            'capture_peer_cert' => true,
            'peer_name' => trim($host, '[]'),
            'verify_peer' => $verify,
            'verify_peer_name' => $verify,
        ];
    }

    /**
     * Turn a certificate into a result.
     */
    private function describe(OpenSSLCertificate $certificate, ?string $verificationError): SslCheckResult
    {
        $details = openssl_x509_parse($certificate);

        if ($details === false) {
            return new SslCheckResult(SslStatus::Invalid, error: 'Could not parse certificate');
        }

        $validFrom = Carbon::createFromTimestampUTC($details['validFrom_time_t']);
        $expiresAt = Carbon::createFromTimestampUTC($details['validTo_time_t']);
        $issuer = $details['issuer']['O'] ?? $details['issuer']['CN'] ?? null;

        [$status, $error] = match (true) {
            $expiresAt->isPast() => [SslStatus::Expired, 'Certificate has expired'],
            $validFrom->isFuture() => [SslStatus::Invalid, 'Certificate is not valid yet'],
            $verificationError !== null => [SslStatus::Invalid, $verificationError],
            default => [SslStatus::Valid, null],
        };

        return new SslCheckResult($status, is_array($issuer) ? implode(', ', $issuer) : $issuer, $validFrom, $expiresAt, $error);
    }
}
