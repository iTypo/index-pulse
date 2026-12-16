<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

use RS\IndexPulse\SiteKey;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\Entity\Site;

final readonly class Diagnostics
{
    private const NS = 'tx_indexpulse';

    public function __construct(private Registry $registry, private SiteKey $keys) {}

    public function keyUrl(Site $site): string
    {
        $base = $site->getBase();
        if ($site->getSettings()->get('indexPulse.enabled', false) !== true
            || !in_array($base->getScheme(), ['http', 'https'], true)
            || !$base->getHost() || $base->getUserInfo() !== '' || $base->getPort() !== null
            || !in_array($base->getPath(), ['', '/'], true) || $base->getQuery() || $base->getFragment()) {
            return '';
        }
        try {
            return (string)$base->withPath('/' . $this->keys->forSite($site->getIdentifier()) . '.txt');
        } catch (\InvalidArgumentException) {
            return '';
        }
    }

    public static function classify(int $status, string $body, string $key): string
    {
        return match (true) {
            $status === 200 => hash_equals($key, rtrim($body, "\r\n")) ? 'validKey' : 'mismatch',
            $status === 401, $status === 403 => 'protectedKey',
            $status === 404 => 'missingFile',
            $status >= 300 && $status < 400 => 'redirected',
            $status === 0 => 'unreachable',
            default => 'requestFailed',
        };
    }

    private function fetch(string $url, string $key): array
    {
        if (!function_exists('curl_init') || !function_exists('dns_get_record')) {
            return ['noClient', 0];
        }
        $host = (string)parse_url($url, PHP_URL_HOST);
        if (!filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !preg_match('/\.[a-z]{2,63}$/iD', $host)) {
            return ['unsupportedHost', 0];
        }
        $port = str_starts_with($url, 'https://') ? 443 : 80;
        // Pin a public address and never follow redirects or pass credentials.
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $address = '';
        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? '';
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                $address = str_contains($ip, ':') ? '[' . $ip . ']' : $ip;
                if (isset($record['ip'])) {
                    break;
                }
            }
        }
        if ($address === '') {
            return ['noAddress', 0];
        }
        $body = '';
        $curl = curl_init($url);
        if (!$curl || !curl_setopt_array($curl, [
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . $address],
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_USERAGENT => 'IndexPulse-KeyCheck/1',
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                $body .= substr($chunk, 0, max(0, 256 - strlen($body)));
                return strlen($body) >= 256 ? 0 : strlen($chunk);
            },
        ])) {
            return ['unreachable', 0];
        }
        $ok = curl_exec($curl);
        $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if (!$ok && strlen($body) < 256) {
            return ['unreachable', 0];
        }
        return [self::classify($status, $body, $key), $status];
    }

    public function check(Site $site): void
    {
        $url = $this->keyUrl($site);
        if ($url === '') {
            throw new \InvalidArgumentException();
        }
        try {
            [$state, $status] = $this->fetch($url, $this->keys->forSite($site->getIdentifier()));
        } catch (\Throwable) {
            [$state, $status] = ['unreachable', 0];
        }
        $this->registry->set(self::NS, 'check.' . hash('sha256', $site->getIdentifier()), [
            'urlHash' => hash('sha256', $url), 'state' => $state, 'status' => $status, 'time' => time(),
        ]);
    }

    public function noteRun(Site $site, bool $dry, bool $success): void
    {
        try {
            $this->registry->set(self::NS, ($dry ? 'preview.' : 'live.') . hash('sha256', $site->getIdentifier()),
                ['time' => time(), 'success' => $success]);
        } catch (\Throwable) {
            error_log('IndexPulse: failed to update queue diagnostic timestamp');
        }
    }

    public static function overdue(?int $due, int $lastLive, int $minutes, int $now): bool
    {
        return $minutes > 0 && $due !== null && max($due, $lastLive) <= $now - $minutes * 60;
    }

    public function lastLive(string $site): int
    {
        $run = $this->registry->get(self::NS, 'live.' . hash('sha256', $site), []);
        return (int)($run['time'] ?? 0);
    }

    public function report(Site $site, string $url, array $labels, \DateTimeZone $zone): array
    {
        $id = hash('sha256', $site->getIdentifier());
        $check = $this->registry->get(self::NS, 'check.' . $id, []);
        if ($url === '' || ($check['urlHash'] ?? '') !== hash('sha256', $url)) {
            $check = [];
        }
        $state = $check['state'] ?? 'notChecked';
        $rows = [
            ['title' => $labels['keyGenerated'], 'value' => $labels[$url ? 'keyReady' : 'notAvailable'],
                'color' => $url ? 'green' : 'gray'],
            ['title' => $labels['anonymous'], 'value' => (!empty($check['status']) ? 'HTTP ' . $check['status'] . ' · ' : '') . $labels[$state],
                'color' => !$check ? 'gray' : ($state === 'validKey' ? 'green' : 'red'),
                'date' => $check ? (new \DateTimeImmutable('@' . $check['time']))->setTimezone($zone)->format($labels['dateFormat']) : ''],
        ];
        foreach (['preview', 'live'] as $mode) {
            $run = $this->registry->get(self::NS, $mode . '.' . $id, []);
            $rows[] = ['title' => $labels[$mode . 'Run'],
                'value' => !$run ? $labels['noRun'] : $labels[$run['success'] ? 'completed' : 'runFailed'],
                'color' => !$run ? 'gray' : ($run['success'] ? 'green' : 'red'),
                'date' => $run ? (new \DateTimeImmutable('@' . $run['time']))->setTimezone($zone)->format($labels['dateFormat']) : ''];
        }
        return $rows;
    }
}
