<?php
declare(strict_types=1);

namespace RS\IndexPulse;

final class SiteKey
{
    public function generate(string $identifier, string $secret): string
    {
        if ($identifier === '' || $secret === '') {
            throw new \InvalidArgumentException('Missing site identifier or TYPO3 encryption key.');
        }
        return hash_hmac('sha256', 'itypo/index-pulse/v1/' . $identifier, $secret);
    }

    public function forSite(string $identifier): string
    {
        return $this->generate($identifier, $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] ?? '');
    }
}
