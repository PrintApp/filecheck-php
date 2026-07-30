<?php

declare(strict_types=1);

namespace Filecheck;

use Filecheck\Exception\AuthenticationException;
use Filecheck\Http\CurlTransport;
use Filecheck\Http\Psr18Transport;
use Filecheck\Http\Requestor;
use Filecheck\Http\TransportInterface;
use Filecheck\Service\JobsService;
use Filecheck\Service\LibraryService;
use Filecheck\Service\OrdersService;
use Filecheck\Service\UploadsService;
use Psr\Http\Client\ClientInterface;

/**
 * Filecheck server SDK entry point.
 *
 *     $fc = new \Filecheck\FilecheckClient('sk_…');
 *     $result = $fc->jobs->verify($jobId, ['workflow_id' => 'wf_…']);
 *     if (!$result->ok) { … }
 *
 * Options: `base_url`, `timeout` (seconds, default 60 — must exceed the
 * API's ~27 s sync-submit wait), `max_retries` (idempotent GETs only,
 * default 2), `http_client` (any PSR-18 client), `transport` (full
 * TransportInterface override).
 */
final class FilecheckClient
{
    public const VERSION = '0.1.0';

    private const DEFAULT_BASE_URL = 'https://api.filecheck.io';
    private const DEFAULT_TIMEOUT_S = 60;
    private const DEFAULT_MAX_RETRIES = 2;

    public readonly JobsService $jobs;
    public readonly UploadsService $uploads;
    public readonly OrdersService $orders;
    public readonly LibraryService $workflows;
    public readonly LibraryService $connectors;
    public readonly LibraryService $rules;
    public readonly LibraryService $profiles;
    public readonly LibraryService $optimizePresets;

    /**
     * @param array{
     *     base_url?: string,
     *     timeout?: int,
     *     max_retries?: int,
     *     http_client?: ClientInterface,
     *     transport?: TransportInterface,
     *     sleeper?: callable(int): void,
     * } $options
     */
    public function __construct(string $secretKey, array $options = [])
    {
        if ($secretKey === '') {
            throw new AuthenticationException(
                'A secret key is required, e.g. new FilecheckClient(getenv("FILECHECK_SECRET_KEY"))',
            );
        }
        if (str_starts_with($secretKey, 'pk_')) {
            throw new AuthenticationException(
                self::maskKey($secretKey) . ' is a publishable key. Publishable keys are browser-only '
                . '(for the Element); the server SDK needs your secret key (sk_…) from the Filecheck dashboard.',
            );
        }
        if (!str_starts_with($secretKey, 'sk_')) {
            throw new AuthenticationException('Invalid API key: secret keys start with "sk_"');
        }

        $baseUrl = rtrim($options['base_url'] ?? self::DEFAULT_BASE_URL, '/');
        $timeout = $options['timeout'] ?? self::DEFAULT_TIMEOUT_S;
        $maxRetries = $options['max_retries'] ?? self::DEFAULT_MAX_RETRIES;

        $transport = $options['transport']
            ?? (isset($options['http_client']) ? Psr18Transport::fromClient($options['http_client']) : null)
            ?? Psr18Transport::discover()
            ?? new CurlTransport($timeout);

        $requestor = new Requestor($transport, $baseUrl, $secretKey, $maxRetries, $options['sleeper'] ?? null);

        $this->jobs = new JobsService($requestor, $options['sleeper'] ?? null);
        $this->uploads = new UploadsService($requestor);
        $this->orders = new OrdersService($requestor);
        $this->workflows = new LibraryService($requestor, '/workflows', 'workflows', 'workflow');
        $this->connectors = new LibraryService($requestor, '/connectors', 'connectors', 'connector');
        $this->rules = new LibraryService($requestor, '/rules', 'rules', 'rule');
        $this->profiles = new LibraryService($requestor, '/profiles', 'profiles', 'profile');
        $this->optimizePresets = new LibraryService($requestor, '/optimize-presets', 'presets', 'preset');
    }

    /** `sk_…abc4` — safe to include in error messages and logs. */
    public static function maskKey(string $key): string
    {
        return \strlen($key) > 8 ? substr($key, 0, 3) . '…' . substr($key, -4) : 'sk_…';
    }
}
