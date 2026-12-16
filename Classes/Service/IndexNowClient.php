<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use TYPO3\CMS\Core\Http\RequestFactory;

final readonly class IndexNowClient
{
    public function __construct(private RequestFactory $http) {}

    public function submit(array $payload, int $timeout): int
    {
        return $this->http->request('https://api.indexnow.org/indexnow', 'POST', [
            'json' => $payload,
            'timeout' => $timeout,
            'allow_redirects' => false,
            'http_errors' => false,
        ])->getStatusCode();
    }
}
