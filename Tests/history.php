<?php
declare(strict_types=1);

// Standalone test only. No TYPO3 bootstrap, live database or network.
namespace TYPO3\CMS\Core\Database {
    final class ConnectionPool
    {
        public array $rows = [];
        public bool $fail = false;
        public function getConnectionForTable(string $table): self { return $this; }
        public function insert(string $table, array $row): void
        {
            if ($this->fail) {
                throw new \RuntimeException('Simulated database error');
            }
            $this->rows[] = $row;
        }
    }
}
namespace TYPO3\CMS\Core\Log {
    final class LogManager
    {
        public int $errors = 0;
        public function getLogger(string $class): self { return $this; }
        public function error(string $message, array $context): void { ++$this->errors; }
    }
}
namespace TYPO3\CMS\Core\Http {
    final class RequestFactory
    {
        public int $status = 200;
        public int $calls = 0;
        public function request(string $url, string $method, array $options): self
        {
            ++$this->calls;
            if (!$this->status) {
                throw new \RuntimeException('Simulated timeout');
            }
            return $this;
        }
        public function getStatusCode(): int { return $this->status; }
    }
}
namespace TYPO3\CMS\Core\Site\Entity {
    final class Site
    {
        public bool $dry = false;
        public function getIdentifier(): string { return 'demo'; }
        public function getSettings(): self { return $this; }
        public function get(string $name, mixed $fallback): mixed
        {
            return ['indexPulse.enabled' => true, 'indexPulse.dryRun' => $this->dry][$name] ?? $fallback;
        }
        public function getBase(): self { return $this; }
        public function getScheme(): string { return 'https'; }
        public function getAuthority(): string { return 'example.org'; }
        public function getHost(): string { return 'example.org'; }
        public function getUserInfo(): string { return ''; }
        public function getPort(): ?int { return null; }
        public function __toString(): string { return 'https://example.org/'; }
    }
}
namespace {
    use RS\IndexPulse\Service\{IndexNowClient, IndexNowService};
    use RS\IndexPulse\Domain\Repository\SubmissionLog;
    use RS\IndexPulse\SiteKey;

    foreach (['SiteKey', 'Domain/Model/SubmissionResult', 'Domain/Repository/SubmissionLog',
        'Service/IndexNowClient', 'Service/IndexNowService'] as $file) {
        require dirname(__DIR__) . '/Classes/' . $file . '.php';
    }
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'test-only';
    $db = new \TYPO3\CMS\Core\Database\ConnectionPool();
    $http = new \TYPO3\CMS\Core\Http\RequestFactory();
    $logger = new \TYPO3\CMS\Core\Log\LogManager();
    $site = new \TYPO3\CMS\Core\Site\Entity\Site();
    $service = new IndexNowService(new SiteKey(), new IndexNowClient($http), new SubmissionLog($db, $logger));
    $urls = ['https://example.org/news?secret=private', 'https://example.org/'];
    $service->submit($site, $urls, true);
    $site->dry = true;
    $service->submit($site, $urls, false);
    if ($http->calls || $db->rows) {
        throw new RuntimeException('Dry run had side effects');
    }
    $site->dry = false;
    foreach ([200 => 'received', 202 => 'pending_verification', 429 => 'http_error', 0 => 'transport_error'] as $code => $expected) {
        $http->status = $code;
        $count = count($db->rows);
        try {
            $service->submit($site, $urls, false, 'queue');
            if (!$code) {
                throw new LogicException('Transport failure swallowed');
            }
        } catch (RuntimeException $error) {
            if ($code !== 0) {
                throw $error;
            }
        }
        $row = $db->rows[$count] ?? [];
        if (count($db->rows) !== $count + 1 || $row['outcome'] !== $expected || $row['channel'] !== 'queue'
            || $row['url_count'] !== 2 || $row['url_paths'] !== '["/news","/"]' || $row['http_status'] !== $code) {
            throw new RuntimeException('Wrong log record for ' . $code);
        }
    }
    $db->fail = true;
    $http->status = 200;
    if ($service->submit($site, $urls, false)->status !== 200 || $logger->errors !== 1 || $http->calls !== 5) {
        throw new RuntimeException('Logging failure changed submission result');
    }
    echo "OK\n";
}
