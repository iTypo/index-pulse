<?php
declare(strict_types=1);

namespace RS\IndexPulse\Domain\Repository;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use TYPO3\CMS\Core\Database\Connection;

final class SiteScope
{
    public static function predicate(Connection $connection): string
    {
        // A case-insensitive collation must not merge two site identifiers.
        return $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform
            ? 'site_id = CAST(? AS BINARY)'
            : 'site_id = ?';
    }
}
