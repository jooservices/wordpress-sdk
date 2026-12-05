<?php

declare(strict_types=1);

namespace JOOservices\WordPressSdk\Resource;

use JOOservices\WordPressSdk\Dto\SiteHealthDiagnostic;
use JOOservices\WordPressSdk\Dto\SiteHealthDirectorySizes;
use JOOservices\WordPressSdk\Exception\WordPressSdkException;
use JOOservices\WordPressSdk\SiteClient;

/** Read the seven diagnostics supplied by the stock Site Health REST API. */
final readonly class SiteHealthClient
{
    private const BASE = 'wp-site-health/v1/';

    public function __construct(private SiteClient $site)
    {
    }

    public function directorySizes(): SiteHealthDirectorySizes
    {
        return SiteHealthDirectorySizes::fromWordPress($this->record('directory-sizes'));
    }

    public function authorizationHeader(): SiteHealthDiagnostic
    {
        return $this->diagnostic('authorization-header');
    }

    public function backgroundUpdates(): SiteHealthDiagnostic
    {
        return $this->diagnostic('background-updates');
    }

    public function dotOrgCommunication(): SiteHealthDiagnostic
    {
        return $this->diagnostic('dotorg-communication');
    }

    public function httpsStatus(): SiteHealthDiagnostic
    {
        return $this->diagnostic('https-status');
    }

    public function loopbackRequests(): SiteHealthDiagnostic
    {
        return $this->diagnostic('loopback-requests');
    }

    public function pageCache(): SiteHealthDiagnostic
    {
        return $this->diagnostic('page-cache');
    }

    private function diagnostic(string $name): SiteHealthDiagnostic
    {
        return SiteHealthDiagnostic::fromWordPress($this->record('tests/' . $name));
    }

    /** @return array<string, mixed> */
    private function record(string $path): array
    {
        $data = $this->site->read(self::BASE . $path)->data;
        if (! is_array($data) || $data === [] || array_is_list($data)) {
            throw new WordPressSdkException(
                'WordPress returned an invalid Site Health response.',
                sdkCode: 'wordpresssdk.response.invalid',
            );
        }
        $record = [];
        foreach ($data as $key => $value) {
            if (! is_string($key)) {
                throw new WordPressSdkException(
                    'WordPress returned an invalid Site Health response.',
                    sdkCode: 'wordpresssdk.response.invalid',
                );
            }
            $record[$key] = $value;
        }
        return $record;
    }
}
