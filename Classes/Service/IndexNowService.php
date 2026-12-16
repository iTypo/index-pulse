<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use RS\IndexPulse\Domain\Model\SubmissionResult;
use RS\IndexPulse\Domain\Repository\SubmissionLog;
use RS\IndexPulse\SiteKey;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class IndexNowService
{
    public function __construct(
        private SiteKey $keys,
        private IndexNowClient $client,
        private SubmissionLog $history,
    ) {}

    public function submit(Site $site, array $urls, bool $dryRun, string $channel = 'manual'): SubmissionResult
    {
        $settings = $site->getSettings();
        if ($settings->get('indexPulse.enabled', false) !== true) {
            throw new \InvalidArgumentException('IndexPulse is disabled for this site.');
        }
        $origin = self::origin($site);
        $urls = self::validateUrls($origin, $urls);
        if ($dryRun || $settings->get('indexPulse.dryRun', true) !== false) {
            return new SubmissionResult($urls, null);
        }
        $key = $this->keys->forSite($site->getIdentifier());
        $timeout = (int)$settings->get('indexPulse.timeout', 10);
        if ($timeout < 1 || $timeout > 60) {
            throw new \InvalidArgumentException('Timeout must be between 1 and 60 seconds.');
        }
        $payload = [
            'host' => $site->getBase()->getHost(),
            'key' => $key,
            'keyLocation' => $origin . '/' . $key . '.txt',
            'urlList' => $urls,
        ];
        $start = hrtime(true);
        $status = 0;
        try {
            $status = $this->client->submit($payload, $timeout);
        } catch (\Exception $exception) {
            throw new \RuntimeException('IndexNow request failed without an HTTP response.', 0, $exception);
        } finally {
            $result = new SubmissionResult($urls, $status);
            $this->history->record($site->getIdentifier(), $channel, $result, (int)((hrtime(true) - $start) / 1000000));
        }
        return $result;
    }

    public static function origin(Site $site): string
    {
        $base = $site->getBase();
        $origin = $base->getScheme() . '://' . $base->getAuthority();
        if (!$base->getHost() || $base->getUserInfo() !== '' || $base->getPort() !== null
            || !in_array($base->getScheme(), ['http', 'https'], true)
            || !in_array((string)$base, [$origin, $origin . '/'], true)) {
            throw new \InvalidArgumentException('An absolute domain root site base is required.');
        }
        return $origin;
    }

    public static function validateUrls(string $origin, array $urls): array
    {
        $unique = [];
        foreach ($urls as $url) {
            if ($url === $origin) {
                $url .= '/';
            }
            if (!str_starts_with($url, $origin . '/') || !filter_var($url, FILTER_VALIDATE_URL)
                || str_contains($url, '#') || str_contains($url, '\\')
                || preg_match('/[\x00-\x20\x7f]|%(?![0-9a-f]{2})/i', $url)) {
                throw new \InvalidArgumentException('Expected an absolute URL without fragment under ' . $origin . '/');
            }
            $unique[$url] = $url;
        }
        if (!$unique || count($unique) > 10000) {
            throw new \InvalidArgumentException('Provide between 1 and 10000 unique URLs.');
        }
        return array_values($unique);
    }
}
