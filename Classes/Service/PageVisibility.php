<?php
declare(strict_types=1);

namespace RS\IndexPulse\Service;

final class PageVisibility
{
    public static function visible(array $row, int $now): bool
    {
        return empty($row['deleted']) && empty($row['hidden'])
            && empty($row['t3ver_wsid']) && empty($row['t3ver_state'])
            && in_array((string)($row['fe_group'] ?? ''), ['', '0'], true)
            && (int)($row['starttime'] ?? 0) <= $now
            && (empty($row['endtime']) || (int)$row['endtime'] > $now);
    }

    public static function indexable(array $row, int $now): bool
    {
        return self::visible($row, $now) && (int)($row['doktype'] ?? 0) === 1
            && empty($row['no_index']) && empty($row['canonical_link']);
    }
}
