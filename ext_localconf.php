<?php
declare(strict_types=1);

use RS\IndexPulse\Hook\ChangeHook;

defined('TYPO3') or die();

foreach (['processDatamapClass', 'processCmdmapClass'] as $hookName) {
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php'][$hookName]['index_pulse'] = ChangeHook::class;
}
